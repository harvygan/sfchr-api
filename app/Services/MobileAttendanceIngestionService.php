<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\EmployeeModel;
use App\Services\FaceBiometrics\MobileFaceBiometricService;
use App\Services\DTR\DtrEvaluationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MobileAttendanceIngestionService
{
    public function __construct(
        private readonly DtrEvaluationService $evaluation,
        private readonly MobileAttendanceEligibilityService $eligibility,
        private readonly MobileFaceBiometricService $faces,
    ) {}

    /**
     * Store raw attendance evidence only. Evaluation remains the canonical
     * source of schedule, late, undertime, Leave, Salary, and payroll state.
     *
     * @return array<string, mixed>
     */
    public function record(EmployeeModel $employee, Request $request): array
    {
        $action = (string) $request->input('action');
        $deviceId = trim((string) $request->input('device_id'));
        $lat = (float) $request->input('lat');
        $lng = (float) $request->input('lng');
        $accuracy = $request->filled('accuracy') ? (float) $request->input('accuracy') : null;
        $key = trim((string) ($request->input('idempotency_key') ?: $request->input('request_id')));
        $providedKey = $key !== '' ? $key : null;
        if (! in_array($action, ['in', 'out'], true)) {
            throw new MobileAttendanceValidationException('Choose Time In or Time Out.');
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new MobileAttendanceValidationException('Latitude or longitude is outside the valid range.');
        }
        if ($accuracy !== null && ($accuracy < 0 || $accuracy > 10000)) {
            throw new MobileAttendanceValidationException('Location accuracy is invalid.');
        }
        $authenticatedDeviceId = trim((string) $request->attributes->get('mobile_device_id', ''));
        if ($authenticatedDeviceId === '' || $deviceId === '' || ! hash_equals($authenticatedDeviceId, $deviceId)) {
            throw new MobileAttendanceValidationException('Attendance device does not match the authenticated session. Sign in again.');
        }

        $location = $this->validateLocation($employee, $lat, $lng, $accuracy);
        $branch = $location['branch'];
        $distance = $location['distance'];
        $radius = $location['radius'];

        return DB::transaction(function () use ($employee, $request, $action, $deviceId, $lat, $lng, $accuracy, $providedKey, $branch, $distance, $radius): array {
            EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            $transactionNow = now();
            $date = $transactionNow->toDateString();
            $serverTime = $transactionNow->format('H:i:s');

            // Honour a client retry key before the successful punch changes
            // the next schedule action. The key remains employee-scoped.
            if ($providedKey !== null) {
                $existingRequest = DB::table('mobile_attendance_requests')
                    ->where('employee_id', (int) $employee->id)
                    ->where('idempotency_key', $providedKey)
                    ->lockForUpdate()
                    ->first();
                if ($existingRequest) {
                    $existingField = (string) $existingRequest->field;
                    $newPayloadHash = hash('sha256', json_encode([
                        'employee' => (int) $employee->id,
                        'date' => $date,
                        'action' => $action,
                        'field' => $existingField,
                        'device' => $deviceId,
                        'lat' => $lat,
                        'lng' => $lng,
                        'accuracy' => $accuracy,
                    ], JSON_THROW_ON_ERROR));
                    $legacyPayloadHash = hash('sha256', json_encode([
                        'employee' => (int) $employee->id,
                        'date' => $date,
                        'field' => $existingField,
                        'device' => $deviceId,
                        'lat' => $lat,
                        'lng' => $lng,
                        'accuracy' => $accuracy,
                    ], JSON_THROW_ON_ERROR));
                    if (! hash_equals((string) $existingRequest->payload_hash, $newPayloadHash)
                        && ! hash_equals((string) $existingRequest->payload_hash, $legacyPayloadHash)) {
                        throw new MobileAttendanceValidationException('Idempotency key was already used for a different attendance request.');
                    }

                    return array_merge(
                        json_decode((string) $existingRequest->response_json, true, 512, JSON_THROW_ON_ERROR),
                        ['idempotent' => true],
                    );
                }
            }

            $row = DtrRec::query()
                ->where('emid', (string) $employee->dtrid)
                ->whereDate('dtrdate', $date)
                ->lockForUpdate()
                ->first();

            // Resolve the destination field from the server schedule and the
            // locked DTR row. A mobile-supplied period can never choose it.
            $eligibility = $this->eligibility->snapshot($employee, $transactionNow, $row);
            $field = $eligibility['target_field'];
            if ($field === null || $eligibility['next_action'] !== $action) {
                throw new MobileAttendanceValidationException(
                    'This punch is not available for the employee schedule at this time.',
                    'scheduled_action_unavailable',
                );
            }

            $key = $providedKey ?? hash('sha256', implode('|', [$employee->id, $date, $field, $deviceId]));
            $payloadHash = hash('sha256', json_encode([
                'employee' => (int) $employee->id,
                'date' => $date,
                'action' => $action,
                'field' => $field,
                'device' => $deviceId,
                'lat' => $lat,
                'lng' => $lng,
                'accuracy' => $accuracy,
            ], JSON_THROW_ON_ERROR));

            $existingRequest = DB::table('mobile_attendance_requests')
                ->where('employee_id', (int) $employee->id)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existingRequest) {
                if (! hash_equals((string) $existingRequest->payload_hash, $payloadHash)) {
                    throw new MobileAttendanceValidationException('Idempotency key was already used for a different attendance request.');
                }
                return array_merge(
                    json_decode((string) $existingRequest->response_json, true, 512, JSON_THROW_ON_ERROR),
                    ['idempotent' => true],
                );
            }

            $this->faces->consumeAttendanceProof($employee, $request, $action);

            if ($row && MobileAttendancePunchRules::hasRecordedPunch($row->{$field} ?? null)) {
                throw new MobileAttendanceValidationException(
                    'This attendance field is already recorded for the server date.',
                    'duplicate_punch',
                );
            }
            $requiredInField = MobileAttendancePunchRules::requiredInField($field);
            if ($requiredInField !== null
                && ! MobileAttendancePunchRules::hasRecordedPunch($row->{$requiredInField} ?? null)) {
                throw new MobileAttendanceValidationException(
                    'Record the matching time in before recording time out.',
                    'matching_time_in_required',
                );
            }
            $matchingOutField = MobileAttendancePunchRules::matchingOutField($field);
            if ($matchingOutField !== null
                && MobileAttendancePunchRules::hasRecordedPunch($row->{$matchingOutField} ?? null)) {
                throw new MobileAttendanceValidationException(
                    'This time in cannot be recorded after its time out.',
                    'duplicate_punch',
                );
            }

            $earlierOutstanding = MobileAttendancePunchRules::earlierOutstandingPeriod($field, $row);
            if ($earlierOutstanding !== null) {
                throw new MobileAttendanceValidationException(
                    'Complete the outstanding Time Out before continuing.',
                    'earlier_session_incomplete',
                );
            }

            $values = [$field => $serverTime, 'location' => (string) $branch->code, 'onsite' => 1];
            foreach ([
                'device_id' => $deviceId,
                'auth_method' => strtolower((string) ($request->input('auth_method') ?: 'mobile_token')),
                'biometric_type' => strtolower((string) ($request->input('biometric_type') ?: 'unknown')),
            ] as $column => $value) {
                if (Schema::hasColumn('dtrrec', $column)) {
                    $values[$column] = $value;
                }
            }
            if ($row) {
                DB::table('dtrrec')->where('id', (int) $row->id)->update($values);
            } else {
                $id = DB::table('dtrrec')->insertGetId(['emid' => (string) $employee->dtrid, 'dtrdate' => $date, ...$values]);
                $row = DtrRec::query()->findOrFail($id);
            }

            $this->evaluation->reevaluateStoredDay((string) $employee->dtrid, $date);
            $this->syncEmployeeDtrDisplayRow(
                (string) $employee->dtrid,
                $date,
                $field,
                $serverTime,
            );
            $response = [
                'row' => DB::table('dtrrec')->where('id', (int) $row->id)->first(),
                'action' => $action,
                'field' => $field,
                'server_time' => $serverTime,
                'server_date' => $date,
                'distance_meters' => (int) round($distance),
                'allowed_radius_meters' => $radius,
                'idempotent' => false,
            ];
            DB::table('mobile_attendance_requests')->insert([
                'user_id' => (int) optional($request->attributes->get('mobile_user'))->id,
                'employee_id' => (int) $employee->id,
                'idempotency_key' => $key,
                'dtr_record_id' => (int) $row->id,
                'attendance_date' => $date,
                'field' => $field,
                'payload_hash' => $payloadHash,
                'response_status' => 200,
                'response_json' => json_encode($response, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $response;
        });
    }

    /**
     * The employee MyDTR page reads dtrrecprint, while mobile punches are
     * accepted into dtrrec. Mirror only the newly recorded punch after the
     * authoritative evaluation has run, preserving any other displayed data.
     */
    private function syncEmployeeDtrDisplayRow(
        string $dtrid,
        string $date,
        string $field,
        string $time,
    ): void {
        if (! Schema::hasTable('dtrrecprint')) {
            throw new \RuntimeException('The employee DTR display table is unavailable.');
        }

        $print = DtrRecPrint::query()
            ->where('emid', $dtrid)
            ->whereDate('dtrdate', $date)
            ->lockForUpdate()
            ->first();

        if (! $print) {
            $print = new DtrRecPrint([
                'emid' => $dtrid,
                'dtrdate' => $date,
                'amin' => '0',
                'amout' => '0',
                'pmin' => '0',
                'pmout' => '0',
                'otin' => '0',
                'otout' => '0',
                'olev' => 0,
                'cntprob' => 1,
            ]);
        }

        $print->{$field} = $time;
        $print->save();
    }

    /**
     * Apply the same branch boundary and accuracy rules used by attendance
     * recording before the mobile app opens its face camera.
     *
     * @return array{branch: object, distance: float, radius: float}
     */
    public function validateLocation(EmployeeModel $employee, float $latitude, float $longitude, ?float $accuracy): array
    {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new MobileAttendanceValidationException('Latitude or longitude is outside the valid range.');
        }
        if ($accuracy !== null && ($accuracy < 0 || $accuracy > 10000)) {
            throw new MobileAttendanceValidationException('Location accuracy is invalid.');
        }

        $branch = DB::table('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->where('e.id', (int) $employee->id)
            ->first([
                'b.id', 'b.code', 'b.emplat', 'b.emplng',
                ...array_map(fn (string $field) => Schema::hasColumn('combranch', $field) ? "b.{$field}" : DB::raw("NULL as {$field}"), ['geofence_radius', 'geofence_unit', 'geofence_shape', 'geofence_polygon']),
            ]);
        if (! $branch || $branch->emplat === null || $branch->emplng === null) {
            throw new MobileAttendanceValidationException('The assigned branch has no configured location. Contact HR to configure it.', 'branch_location_unavailable');
        }
        $distance = $this->distance($latitude, $longitude, (float) $branch->emplat, (float) $branch->emplng);
        $range = is_numeric($branch->geofence_radius) ? (float) $branch->geofence_radius : null;
        $unit = strtolower(trim((string) ($branch->geofence_unit ?? '')));
        $radius = $range === null ? null : $range * ($unit === 'kilometers' ? 1000 : ($unit === 'meters' ? 1 : 0));
        $shape = strtolower(trim((string) ($branch->geofence_shape ?? '')));
        $polygon = is_array($branch->geofence_polygon) ? $branch->geofence_polygon : json_decode((string) $branch->geofence_polygon, true);
        if ($radius === null || $radius <= 0 || ! in_array($unit, ['meters', 'kilometers'], true)
            || ! in_array($shape, ['circle', 'polygon', 'square', 'rectangle'], true)) {
            throw new MobileAttendanceValidationException('The assigned branch geofence is not fully configured. Contact HR.', 'branch_geofence_unavailable');
        }
        if ($accuracy !== null && $accuracy > $radius) {
            throw new MobileAttendanceValidationException('GPS accuracy is too low for the assigned branch attendance range. Wait for a more accurate location and retry.', 'location_accuracy_insufficient');
        }
        if ($shape === 'circle') {
            $inside = $distance <= $radius;
        } else {
            if (! is_array($polygon) || count($polygon) < 3 || (($shape === 'square' || $shape === 'rectangle') && count($polygon) !== 4)) {
                throw new MobileAttendanceValidationException('The assigned branch boundary is not configured correctly. Contact HR.', 'branch_geofence_unavailable');
            }
            $inside = $this->pointInPolygon($latitude, $longitude, $polygon);
        }
        if (! $inside) {
            throw new MobileAttendanceValidationException('You are outside the assigned branch attendance area.', 'outside_branch_geofence');
        }

        return ['branch' => $branch, 'distance' => $distance, 'radius' => $radius];
    }

    private function pointInPolygon(float $latitude, float $longitude, array $polygon): bool
    {
        $inside = false;
        $count = count($polygon);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            if (! is_array($polygon[$i] ?? null) || ! is_array($polygon[$j] ?? null) || count($polygon[$i]) < 2 || count($polygon[$j]) < 2) return false;
            $yi = (float) $polygon[$i][0]; $xi = (float) $polygon[$i][1];
            $yj = (float) $polygon[$j][0]; $xj = (float) $polygon[$j][1];
            if ($yi < -90 || $yi > 90 || $yj < -90 || $yj > 90 || $xi < -180 || $xi > 180 || $xj < -180 || $xj > 180) return false;
            $intersects = (($yi > $latitude) !== ($yj > $latitude))
                && ($longitude < ($xj - $xi) * ($latitude - $yi) / (($yj - $yi) ?: 1.0) + $xi);
            if ($intersects) $inside = ! $inside;
        }
        return $inside;
    }

    private function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $radius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $radius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
