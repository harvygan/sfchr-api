<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DtrRec;
use App\Models\EmployeeModel;
use App\Services\DTR\DtrEvaluationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class MobileAttendanceIngestionService
{
    public function __construct(private readonly DtrEvaluationService $evaluation) {}

    /**
     * Store raw attendance evidence only. Evaluation remains the canonical
     * source of schedule, late, undertime, Leave, Salary, and payroll state.
     *
     * @return array<string, mixed>
     */
    public function record(EmployeeModel $employee, Request $request): array
    {
        $field = (string) $request->input('field');
        $deviceId = trim((string) $request->input('device_id'));
        $lat = (float) $request->input('lat');
        $lng = (float) $request->input('lng');
        $accuracy = $request->filled('accuracy') ? (float) $request->input('accuracy') : null;
        $key = trim((string) ($request->input('idempotency_key') ?: $request->input('request_id')));
        [$date, $serverTime] = $this->serverNow();
        $key = $key !== '' ? $key : hash('sha256', implode('|', [$employee->id, $date, $field, $deviceId]));

        if (! in_array($field, ['amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'], true)) {
            throw new MobileAttendanceValidationException('Invalid attendance field.');
        }
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new MobileAttendanceValidationException('Latitude or longitude is outside the valid range.');
        }
        if ($accuracy !== null && ($accuracy < 0 || $accuracy > 10000)) {
            throw new MobileAttendanceValidationException('Location accuracy is invalid.');
        }
        if (! DB::table('empdev')->where('emid', (int) $employee->id)->where('device_id', $deviceId)->exists()) {
            throw new MobileAttendanceValidationException('Device is not registered for this employee.');
        }

        $branch = DB::table('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->where('e.id', (int) $employee->id)
            ->first(['b.code', 'b.emplat', 'b.emplng']);
        if (! $branch || $branch->emplat === null || $branch->emplng === null) {
            throw new MobileAttendanceValidationException('The employee has no authoritative branch location.');
        }
        $distance = $this->distance($lat, $lng, (float) $branch->emplat, (float) $branch->emplng);
        $radius = (float) env('MOBILE_LOCATION_RADIUS_METERS', 100);
        if ($distance > $radius) {
            throw new MobileAttendanceValidationException('The device is outside the employee branch location.');
        }

        return DB::transaction(function () use ($employee, $request, $field, $deviceId, $lat, $lng, $accuracy, $key, $date, $serverTime, $branch, $distance, $radius): array {
            EmployeeModel::query()->whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            $payloadHash = hash('sha256', json_encode([
                'employee' => (int) $employee->id,
                'date' => $date,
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

            $row = DtrRec::query()
                ->where('emid', (string) $employee->dtrid)
                ->whereDate('dtrdate', $date)
                ->lockForUpdate()
                ->first();
            if ($row && trim((string) ($row->{$field} ?? '')) !== '' && (string) $row->{$field} !== '00:00:00') {
                throw new MobileAttendanceValidationException('This attendance field is already recorded for the server date.');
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
            $response = [
                'row' => DB::table('dtrrec')->where('id', (int) $row->id)->first(),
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

    private function serverNow(): array
    {
        return [now()->toDateString(), now()->format('H:i:s')];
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
