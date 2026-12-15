<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers;

use App\Http\Mobile\Services\MobileApiService;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use App\Services\DeviceBiometrics\DeviceBiometricService;
use App\Services\MobileAttendanceIngestionService;
use App\Services\MobileAttendanceEligibilityService;
use App\Services\MobileAttendanceValidationException;
use App\Services\System\ActivityLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class MobileApiController
{
    public function __construct(
        private readonly MobileApiService $mobile,
        private readonly MobileAttendanceIngestionService $attendance,
        private readonly MobileAttendanceEligibilityService $attendanceEligibility,
        private readonly AccountContextService $accountContext,
        private readonly ActivityLogger $activityLogger,
        private readonly DeviceBiometricService $deviceBiometrics,
    ) {}

    private function ok(array $data = [], int $status = 200): JsonResponse { return response()->json(['ok' => true, ...$data], $status); }
    private function fail(string $message, int $status = 400, array $extra = []): JsonResponse { return response()->json(['ok' => false, 'message' => $message, ...$extra], $status); }
    private function input(Request $request, array $required = []): ?JsonResponse
    {
        foreach ($required as $key) if (!$request->filled($key)) return $this->fail("{$key} is required");
        return null;
    }

    public function health(): JsonResponse
    {
        try {
            DB::select('select 1');

            return response()->json([
                'ok' => true,
                'status' => 'ok',
                'service' => 'sfchr',
                'backend' => 'sfchr',
                'version' => (string) config('app.version', '1.0.0'),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'ok' => false,
                'status' => 'unavailable',
                'service' => 'sfchr',
                'backend' => 'sfchr',
                'version' => (string) config('app.version', '1.0.0'),
            ], 503);
        }
    }
    public function time(): JsonResponse { return $this->ok(['epochMs' => (int) round(microtime(true) * 1000), 'iso' => now()->toISOString()]); }

    public function login(Request $request): JsonResponse
    {
        if (! Schema::hasTable('mobile_api_tokens')) {
            return $this->fail('Mobile authentication is not configured.', 503);
        }
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:191'],
            'pin' => ['required', 'string', 'max:255'],
            'device_id' => ['nullable', 'string', 'max:191'],
        ]);
        $user = UserModel::query()->where('username', trim((string) $validated['username']))->first();
        if (! $user || ! Hash::check((string) $validated['pin'], (string) $user->spassword)) {
            return $this->fail('Invalid credentials', 401);
        }

        try {
            $context = $this->accountContext->validate($user);
        } catch (Throwable) {
            return $this->fail('Mobile account is not authorized.', 403);
        }
        $employee = $user->employee;
        if (! $employee && $context !== AccountContextService::BACK_OFFICE) {
            return $this->fail('Mobile access requires an employee-linked account.', 403);
        }

        $plainToken = Str::random(80);
        DB::table('mobile_api_tokens')->insert([
            'user_id' => (int) $user->id,
            'employee_id' => $employee?->id === null ? null : (int) $employee->id,
            'token_hash' => hash('sha256', $plainToken),
            'device_id' => $validated['device_id'] ?? null,
            'expires_at' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $this->activityLogger->write(
                'mobile_auth',
                'login',
                'Mobile user logged in.',
                $employee?->id === null ? null : (int) $employee->id,
                (int) $user->id
            );
        } catch (Throwable $exception) {
            report($exception);
        }

        return $this->ok([
            'token' => $plainToken,
            'expires_at' => now()->addDays(30)->toISOString(),
            'user' => ['id' => (int) $user->id, 'username' => $user->username],
            'employee' => $employee === null
                ? null
                : [
                    'id' => (int) $employee->id,
                    'ecode' => $employee->ecode,
                    'fname' => $employee->fname,
                    'mname' => $employee->mname,
                    'lname' => $employee->lname,
                ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $tokenId = (int) $request->attributes->get('mobile_token_id', 0);
        if ($tokenId > 0) {
            DB::table('mobile_api_tokens')->where('id', $tokenId)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        }

        return $this->ok(['revoked' => $tokenId > 0]);
    }

    public function profile(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['emid'])) return $error;
        $e = $request->attributes->get('mobile_employee');
        if (!$e instanceof EmployeeModel) return $this->fail('Employee not found', 404);

        $e->loadMissing(['eminfo.sexDetail', 'eminfo.civilStatus', 'department', 'branchDetail', 'position']);
        $info = $e->eminfo;
        $legacyAddress = collect([
            $info?->street,
            $info?->barangay,
            $info?->municipality,
            $info?->province,
            $info?->zipcode,
        ])->map(fn ($part) => trim((string) $part))->filter()->implode(', ');

        return $this->ok(['row' => [
            'emid' => (int) $e->id,
            'ecode' => $e->ecode,
            'fullName' => $this->mobile->name($e),
            'fname' => $e->fname,
            'mname' => $e->mname,
            'lname' => $e->lname,
            'department' => $e->department?->name,
            'position' => EmployeeModel::displayPositionValue($e->position?->title, $e->designation),
            'branch' => $e->branchDetail?->name,
            'date_hired' => $e->entrydate,
            'birth_date' => $info?->bdate ?: $e->bday,
            'age' => $info?->age,
            'sex' => $info?->sexDetail?->name,
            'civil_status' => $info?->civilStatus?->name,
            'citizenship' => $info?->citizenship,
            'place_of_birth' => $info?->place_of_birth,
            'religion' => $info?->religion,
            'contact_number' => $info?->contactno,
            'personal_email' => $info?->emailadd,
            'company_email' => $info?->company_email,
            'current_address' => $info?->current_address ?: $legacyAddress,
            'permanent_address' => $info?->permanent_address,
            'spouse_name' => $info?->spousename,
            'emergency_contact_name' => $info?->contactpemer,
            'emergency_contact_number' => $info?->contactnoemer,
            'emergency_contact_relationship' => $info?->emergency_contact_relationship,
            'emergency_contact_address' => $info?->emergency_contact_address,
        ]]);
    }

    public function location(Request $request): JsonResponse
    {
        $employee = $request->attributes->get('mobile_employee');
        if (! $employee instanceof EmployeeModel) return $this->fail('Mobile employee context is unavailable.', 401);
        $b = $this->mobile->branchForEmployee((int) $employee->getKey());
        if (!$b?->id) return $this->fail('Assigned branch not found', 404);
        $range = $b->geofence_radius !== null ? (float) $b->geofence_radius : null;
        $unit = strtolower((string) ($b->geofence_unit ?? ''));
        $radiusMeters = $range === null ? null : $range * ($unit === 'kilometers' ? 1000 : ($unit === 'meters' ? 1 : 0));
        return $this->ok(['row' => ['emid' => (int) $employee->getKey(), 'headid' => $b->headid, 'branch_id' => $b->id, 'code' => trim((string) $b->code), 'name' => trim((string) $b->name), 'address' => $this->mobile->cleanLocation($b->address), 'lat' => $b->emplat !== null ? (float) $b->emplat : null, 'lng' => $b->emplng !== null ? (float) $b->emplng : null, 'radius' => $range, 'radius_meters' => $radiusMeters, 'radius_unit' => $unit, 'geofence_shape' => $b->geofence_shape, 'geofence_polygon' => is_string($b->geofence_polygon) ? json_decode($b->geofence_polygon, true) : $b->geofence_polygon]]);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['ecode', 'device_id'])) return $error;
        $e = $this->mobile->employee(null, (string) $request->ecode);
        if (!$e) return $this->fail('Employee code not found', 404);
        $device = trim((string) $request->device_id);
        // Device metadata is scoped to an employee/device pair. A physical
        // device may be shared by family or staff accounts, and each employee
        // may also use several devices.
        DB::table('empdev')->updateOrInsert(['emid' => $e->id, 'device_id' => $device], ['platform' => (string) ($request->platform ?? 'unknown'), 'device_name' => $request->device_name, 'biometric_enabled' => 0, 'biometric_type' => 'unknown', 'registered_at' => now(), 'last_seen_at' => now()]);
        return $this->ok(['emid' => (int) $e->id, 'fname' => $e->fname, 'mname' => $e->mname, 'lname' => $e->lname, 'ecode' => $e->ecode]);
    }

    public function checkDevice(Request $request): JsonResponse
    {
        // The bearer token already authenticates and scopes this request to
        // its employee. Device registration is optional metadata, never an
        // authentication/session requirement.
        $employee = $request->attributes->get('mobile_employee');
        if (!$employee instanceof EmployeeModel) return $this->fail('An employee-linked mobile account is required.', 403);

        $deviceId = trim((string) $request->input('device_id', ''));
        $row = $deviceId === '' ? null : DB::table('empdev')
            ->where('emid', (int) $employee->getKey())
            ->where('device_id', $deviceId)
            ->first();
        if ($row) DB::table('empdev')->where('id', $row->id)->update(['last_seen_at' => now()]);

        // The legacy empdev biometric flags are client supplied metadata and
        // must never be treated as proof of the native biometric setup.
        $nativeBiometricRegistered = $deviceId !== ''
            && Schema::hasTable('mobile_device_biometrics')
            && DB::table('mobile_device_biometrics')
                ->where('employee_id', (int) $employee->getKey())
                ->where('device_id', $deviceId)
                ->exists();
        return $this->ok([
            'registered' => true,
            'emid' => (int) $employee->getKey(),
            'ecode' => (string) $employee->ecode,
            'device_id' => $deviceId !== '' ? $deviceId : null,
            'fname' => $employee->fname,
            'mname' => $employee->mname,
            'lname' => $employee->lname,
            'biometric_enabled' => $nativeBiometricRegistered ? 1 : 0,
            'biometric_type' => $nativeBiometricRegistered ? 'android_keystore' : 'unknown',
            'security_registered' => $nativeBiometricRegistered,
            'location_registered' => true,
        ]);
    }

    public function deviceBiometrics(Request $request): JsonResponse
    {
        // Keep the legacy route for compatibility, but never accept a client
        // boolean as evidence of biometric activation. Native activation is
        // proven through a signed registration challenge instead.
        $employee = $request->attributes->get('mobile_employee');
        if (!$employee instanceof EmployeeModel) return $this->fail('An employee-linked mobile account is required.', 403);
        $deviceId = trim((string) $request->input('device_id', ''));
        $authenticatedDeviceId = trim((string) $request->attributes->get('mobile_device_id', ''));
        if ($deviceId === '' || $authenticatedDeviceId === '' || !hash_equals($authenticatedDeviceId, $deviceId)) {
            return $this->fail('This device does not match the signed-in session.', 403);
        }
        if (!Schema::hasTable('mobile_device_biometrics')) {
            return $this->fail('Phone biometric setup is not available yet.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }
        $registered = DB::table('mobile_device_biometrics')
            ->where('employee_id', (int) $employee->getKey())
            ->where('device_id', $deviceId)
            ->exists();
        return $this->ok(['registered' => $registered]);
    }

    public function fcm(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['device_id', 'fcm_token'])) return $error;
        $employee = $request->attributes->get('mobile_employee');
        if (!$employee instanceof EmployeeModel) return $this->fail('An employee-linked mobile account is required.', 403);
        $identity = ['emid' => (int) $employee->getKey(), 'device_id' => trim((string) $request->device_id)];
        $device = DB::table('empdev')->where($identity);
        $values = [
            'fcm_token' => trim((string) $request->fcm_token),
            'fcm_token_updated_at' => now(),
            'fcm_updated_at' => now(),
            'last_seen_at' => now(),
        ];
        if ($device->exists()) {
            $device->update($values);
        } else {
            DB::table('empdev')->insert($identity + $values + [
                'platform' => in_array((string) $request->platform, ['android', 'ios'], true) ? $request->platform : 'android',
                'device_name' => $request->device_name,
                'biometric_enabled' => 0,
                'biometric_type' => 'unknown',
                'registered_at' => now(),
            ]);
        }
        return $this->ok(['emid' => (int) $employee->getKey(), 'device_id' => $request->device_id]);
    }

    public function removeFcmToken(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['device_id', 'fcm_token'])) return $error;
        $r = $this->mobile->resolve($request->all()); if (!$r['emid']) return $this->fail('emid or ecode is required');
        $updated = DB::table('empdev')
            ->where('emid', $r['emid'])
            ->where('device_id', trim((string) $request->device_id))
            ->where('fcm_token', trim((string) $request->fcm_token))
            ->update(['fcm_token' => null, 'fcm_token_updated_at' => now(), 'fcm_updated_at' => now(), 'last_seen_at' => now()]);
        return $updated ? $this->ok(['removed' => true]) : $this->ok(['removed' => false]);
    }

    public function unregisterDevice(Request $request): JsonResponse { if ($error = $this->input($request, ['device_id'])) return $error; return $this->ok(['deleted' => DB::table('empdev')->where('emid', (int) $request->emid)->where('device_id', trim((string) $request->device_id))->delete()]); }
    public function registerLocation(): JsonResponse { return $this->ok(['registered' => true, 'message' => 'Location registration is no longer required.']); }

    private function resolvedDtr(Request $request): array { return $this->mobile->resolve($request->all()); }
    public function attendanceToday(Request $request): JsonResponse { if ($error = $this->input($request, ['dtrdate'])) return $error; $r = $this->resolvedDtr($request); if (!$r['dtrid']) return $this->fail('Employee not found', 404); return $this->ok(['row' => $this->mobile->dtrRow($r['dtrid'], substr((string) $request->dtrdate, 0, 10)), 'resolved_identity' => ['employee_id' => $r['emid'], 'dtr_emid' => $r['dtrid'], 'ecode' => $r['ecode']]]); }
    public function attendanceLatest(Request $request): JsonResponse { $r = $this->resolvedDtr($request); if (!$r['dtrid']) return $this->fail('Employee not found', 404); return $this->ok(['row' => $this->mobile->dtrRow($r['dtrid']), 'resolved_identity' => ['employee_id' => $r['emid'], 'dtr_emid' => $r['dtrid'], 'ecode' => $r['ecode']]]); }

    public function attendanceEligibility(Request $request): JsonResponse
    {
        $employee = $request->attributes->get('mobile_employee');
        if (! $employee instanceof EmployeeModel) {
            return $this->fail('Mobile employee context is unavailable.', 401);
        }

        return $this->ok($this->attendanceEligibility->snapshot($employee));
    }

    public function attendanceRecord(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            // New clients send a generic action. The legacy field is accepted
            // during rollout, but the server ignores its period and resolves
            // the actual DTR field from the employee schedule.
            'action' => ['nullable', 'string', 'in:in,out', 'required_without:field'],
            'field' => ['nullable', 'string', 'in:amin,amout,pmin,pmout', 'required_without:action'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
            'biometric_challenge_id' => ['required', 'uuid'],
            'biometric_signature' => ['required', 'string', 'max:1024'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'request_id' => ['nullable', 'string', 'max:128'],
        ]);
        $employee = $request->attributes->get('mobile_employee');
        if (! $employee instanceof \App\Models\EmployeeModel) {
            return $this->fail('Mobile employee context is unavailable.', 401);
        }
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric attendance is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }
        $validated['action'] ??= in_array($validated['field'] ?? null, ['amin', 'pmin'], true)
            ? 'in'
            : 'out';
        $request->merge($validated);

        try {
            $result = $this->attendance->record($employee, $request);
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, [
                'error_code' => $exception->errorCode,
            ]);
        } catch (QueryException $exception) {
            report($exception);
            return $this->fail('Unable to record attendance at this time.', 500);
        } catch (Throwable $exception) {
            report($exception);
            return $this->fail('Unable to record attendance at this time.', 500);
        }

        return $this->ok($result);
    }

    public function history(Request $request, bool $mine = true): JsonResponse
    {
        $validated = $request->validate([
            'fromDate' => ['required', 'date_format:Y-m-d'],
            'toDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:fromDate'],
            'limit' => ['nullable', 'integer', 'between:1,1000'],
            'page' => ['nullable', 'integer', 'between:1,100000'],
        ]);

        // The token middleware validates and injects the employee identity.
        // Client-supplied identity values are only accepted when they match it.
        $identity = $mine ? $this->resolvedDtr($request) : ['dtrid' => null];
        if ($mine && ! $identity['dtrid']) {
            return $this->fail('Employee not found', 404);
        }

        $query = DB::table('dtrrec as d')
            ->join('employee as e', 'e.dtrid', '=', 'd.emid')
            ->leftJoin('combranch as b', 'b.code', '=', 'd.location')
            ->whereBetween('d.dtrdate', [$validated['fromDate'], $validated['toDate']]);

        if ($mine) {
            $query->where('d.emid', (int) $identity['dtrid']);
        }

        $limit = (int) ($validated['limit'] ?? 200);
        $page = (int) ($validated['page'] ?? 1);
        $totalRecords = (clone $query)->count('d.id');
        $rows = $query
            ->orderByDesc('d.dtrdate')
            ->orderBy('d.id')
            ->forPage($page, $limit)
            ->get([
                'd.id as dtr_record_id', 'd.emid', 'd.dtrdate', 'd.amin', 'd.amout',
                'd.pmin', 'd.pmout', 'd.otin', 'd.otout', 'd.location',
                'e.fname', 'e.mname', 'e.lname', 'b.code', 'b.name', 'b.address',
            ]);

        $out = [];
        foreach ($rows as $row) {
            foreach (['amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'] as $field) {
                if (! empty($row->{$field}) && $row->{$field} !== '00:00:00' && $row->{$field} !== '0') {
                    $out[] = [
                        'dtr_record_id' => (int) $row->dtr_record_id,
                        'emid' => (int) $row->emid,
                        'employeeName' => $this->mobile->name($row),
                        'dtrdate' => substr((string) $row->dtrdate, 0, 10),
                        'field' => $field,
                        'time' => $row->{$field},
                        'location' => $row->location,
                        'branch_code' => $row->code ?? null,
                        'branch_name' => $row->name ?? null,
                        'branch_address' => $this->mobile->cleanLocation($row->address ?? null),
                    ];
                }
            }
        }

        $response = [
            'rows' => $out,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total_records' => $totalRecords,
                'has_more' => ($page * $limit) < $totalRecords,
            ],
        ];
        if ($mine) {
            $branchId = isset($identity['employee']->branch)
                ? (int) $identity['employee']->branch
                : null;
            $response['evaluation'] = app(\App\Http\Mobile\Services\EmployeeAttendanceHistoryReadService::class)
                ->summary((int) $identity['dtrid'], $branchId, $validated['fromDate'], $validated['toDate']);
        }

        return $this->ok($response);
    }

    public function statusToday(Request $request): JsonResponse
    {
        $date = $this->validatedStatusDate($request);
        $leaveIds = $this->mobile->employeesOnLeave($date);
        $rows = DB::table('employee as e')
            ->leftJoin('dtrrec as d', function ($join) use ($date) {
                $join->on('d.emid', '=', 'e.dtrid')->whereDate('d.dtrdate', $date);
            })
            ->selectRaw("e.id as emid, TRIM(CONCAT_WS(' ', e.fname, e.mname, e.lname)) as name, MAX(d.amin) as amin, MAX(d.amout) as amout, MAX(d.pmin) as pmin, MAX(d.pmout) as pmout")
            ->groupBy('e.id', 'e.fname', 'e.mname', 'e.lname')
            ->get()
            ->map(fn ($row) => [
                'emid' => (int) $row->emid,
                'name' => trim((string) $row->name),
                'status' => in_array((int) $row->emid, $leaveIds, true)
                    ? 'On Leave'
                    : (collect(['amin', 'amout', 'pmin', 'pmout'])->contains(fn ($field) => !empty($row->{$field})) ? 'Present' : 'Absent'),
            ])
            ->values()
            ->all();

        return $this->ok(['rows' => $rows]);
    }

    public function countsToday(Request $request): JsonResponse
    {
        $rows = $this->statusToday($request)->getData(true)['rows'];

        return $this->ok(['data' => [
            'present' => collect($rows)->where('status', 'Present')->count(),
            'absent' => collect($rows)->where('status', 'Absent')->count(),
            'onLeave' => collect($rows)->where('status', 'On Leave')->count(),
        ]]);
    }

    private function validatedStatusDate(Request $request): string
    {
        return $request->validate([
            'dtrdate' => ['required', 'date_format:Y-m-d'],
        ])['dtrdate'];
    }
    public function monthStatus(Request $request): JsonResponse { $request->validate(['emid' => ['required','integer'], 'year' => ['required','integer'], 'month' => ['required','integer','between:1,12']]); $r = $this->mobile->resolve($request->all()); if (!$r['dtrid']) return $this->fail('Employee not found', 404); $start = sprintf('%04d-%02d-01', $request->year, $request->month); $monthStart = \Carbon\Carbon::parse($start); $monthEnd = $monthStart->copy()->endOfMonth(); $leaveDetails = collect($this->mobile->approvedLeaveDetails((int) $r['emid'], $monthStart->toDateString(), $monthEnd->toDateString()))->keyBy('date'); $days = []; $date = $monthStart->copy(); while ($date->month == (int) $request->month) { $row = $this->mobile->dtrRow($r['dtrid'], $date->toDateString()); $dateKey = $date->toDateString(); $leave = $leaveDetails->get($dateKey); $days[] = ['date' => $dateKey, 'weekday' => $date->format('D'), 'day' => $date->day, 'status' => $leave ? 'On Leave' : ($row && collect(['amin','amout','pmin','pmout'])->contains(fn ($f) => !empty($row->{$f})) ? 'Present' : 'Absent'), 'duration_type' => $leave['duration_type'] ?? null, 'duration_label' => $leave['duration_label'] ?? null]; $date->addDay(); } return $this->ok(['rows' => $days]); }

    public function events(Request $request): JsonResponse
    {
        $employee = $request->attributes->get('mobile_employee');
        if (! $employee instanceof EmployeeModel) {
            return $this->fail('An employee-linked mobile account is required.', 403);
        }

        $employeeId = (int) $employee->getKey();
        $employeeCode = trim((string) $employee->ecode);

        // Only explicitly assigned events are visible to the authenticated employee.
        $rows = DB::table('events as e')
            ->join('event_assignments as a', 'a.event_id', '=', 'e.id')
            ->where('a.employee_id', $employeeId)
            ->orderBy('e.event_date')->orderBy('e.event_time')
            ->get($this->mobileEventColumns());

        return $this->ok(['rows' => $rows, 'resolved_identity' => ['emid' => $employeeId, 'ecode' => $employeeCode]]);
    }

    public function eventDetails(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['event_id'])) return $error;
        $r = $this->mobile->resolve($request->all());
        if (!$r['emid'] && !$r['ecode']) return $this->fail('emid or ecode required');
        $row = $this->eventQuery($r, (int) $request->event_id)->first($this->mobileEventColumns());
        return $row ? $this->ok(['row' => $row]) : $this->fail('Event not found', 404);
    }

    public function eventBiometricChallenge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_id' => ['required', 'integer', 'min:1'],
            'device_id' => ['required', 'string', 'max:191'],
            'field' => ['required', 'string', 'in:time_in,time_out'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
        ]);
        $employee = $request->attributes->get('mobile_employee');
        if (! $employee instanceof EmployeeModel) return $this->fail('Mobile employee context is unavailable.', 401);
        $authenticatedDeviceId = trim((string) $request->attributes->get('mobile_device_id', ''));
        if ($authenticatedDeviceId === '' || ! hash_equals($authenticatedDeviceId, trim($validated['device_id']))) {
            return $this->fail('This device does not match the signed-in session. Sign in again.', 403, ['error_code' => 'biometric_device_mismatch']);
        }
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric setup is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }
        if (($this->deviceBiometrics->status($employee, (int) $request->attributes->get('mobile_token_id', 0), $authenticatedDeviceId)['registered'] ?? false) !== true) {
            return $this->fail('Activate biometrics on this phone before recording event attendance.', 403, ['error_code' => 'device_biometric_enrollment_required']);
        }

        $event = DB::table('events as e')
            ->join('event_assignments as a', function ($join) use ($employee): void {
                $join->on('a.event_id', '=', 'e.id')->where('a.employee_id', (int) $employee->id);
            })
            ->where('e.id', (int) $validated['event_id'])
            ->first([
                'a.time_in', 'a.time_out', 'e.event_date', 'e.event_time',
                'e.latitude', 'e.longitude', ...$this->mobileEventGeofenceColumns(),
            ]);
        if (! $event) return $this->fail('Event not found.', 404);
        [$today, $serverTime] = $this->mobile->now();
        if ((string) $event->event_date !== $today) return $this->fail('This event is not available today.', 403);

        // Reject an event punch before showing the native biometric prompt if
        // the event's own time, punch order, or geofence already makes it
        // ineligible. eventRecord repeats these checks when saving the punch.
        if ($validated['field'] === 'time_in' && $event->time_in) {
            return $this->fail('Time in already recorded.', 409, ['error_code' => 'event_time_in_recorded']);
        }
        if ($validated['field'] === 'time_out' && ! $event->time_in) {
            return $this->fail('Record time in first.', 409, ['error_code' => 'event_time_in_required']);
        }
        if ($validated['field'] === 'time_out' && $event->time_out) {
            return $this->fail('Time out already recorded.', 409, ['error_code' => 'event_time_out_recorded']);
        }

        try {
            ['start' => $start, 'limit' => $limit] = $this->eventPunchWindow($event, $validated['field']);
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        }
        if ($serverTime < $start || $serverTime > $limit) {
            return $this->fail(
                $validated['field'] === 'time_in' ? 'Time in is not available yet.' : 'Time out is not available yet.',
                403,
                ['error_code' => 'event_punch_outside_time_window', 'allowed_start' => $start, 'allowed_until' => $limit, 'server_time' => $serverTime],
            );
        }

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        try {
            $geofence = $this->eventGeofence($event, $lat, $lng, isset($validated['accuracy']) ? (float) $validated['accuracy'] : null);
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        }
        if (! $geofence['inside']) {
            return $this->fail(
                'You are outside the event location.',
                403,
                ['error_code' => 'outside_event_geofence', 'distance_meters' => (int) round($geofence['distance_meters']), 'allowed_radius_meters' => $geofence['radius_meters'], 'geofence_shape' => $geofence['shape']],
            );
        }

        try {
            return $this->ok($this->deviceBiometrics->createChallenge(
                $employee,
                (int) $request->attributes->get('mobile_token_id', 0),
                $authenticatedDeviceId,
                'event_attendance',
                $validated['field'],
                $validated['idempotency_key'],
                (float) $validated['lat'],
                (float) $validated['lng'],
                isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
                (string) $validated['event_id'],
            ));
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        } catch (Throwable $exception) {
            report($exception);
            return $this->fail('Unable to start event attendance verification.', 500);
        }
    }

    public function eventRecord(Request $request): JsonResponse
    {
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric attendance is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }
        if ($error = $this->input($request, ['event_id', 'device_id', 'field'])) return $error;
        if (!in_array((string) $request->field, ['time_in', 'time_out'], true)) return $this->fail('field must be time_in or time_out');
        $r = $this->mobile->resolve($request->all());
        if (!$r['emid']) return $this->fail('emid or ecode is required');
        $authenticatedEmployee = $request->attributes->get('mobile_employee');
        if (! $authenticatedEmployee instanceof EmployeeModel || (int) $authenticatedEmployee->id !== (int) $r['emid']) {
            return $this->fail('Mobile employee context is unavailable.', 401, ['error_code' => 'mobile_employee_context_invalid']);
        }

        // An existing assignment is required; mobile cannot self-assign.
        $event = DB::table('events as e')
            ->join('event_assignments as a', function ($join) use ($r) {
                $join->on('a.event_id', '=', 'e.id')
                    ->where('a.employee_id', (int) $r['emid']);
            })
            ->where('e.id', (int) $request->event_id)
            ->first([
                'a.id as assignment_id', 'a.time_in', 'a.time_out', 'e.title', 'e.description',
                'e.address', 'e.latitude', 'e.longitude', 'e.event_date', 'e.event_time',
                ...$this->mobileEventGeofenceColumns(),
            ]);

        if (!$event) return $this->fail('Event not found', 404);
        $authenticatedDeviceId = trim((string) $request->attributes->get('mobile_device_id', ''));
        if ($request->filled('device_id') && ($authenticatedDeviceId === '' || !hash_equals($authenticatedDeviceId, trim((string) $request->device_id)))) return $this->fail('Attendance device does not match the authenticated session. Sign in again.', 403);
        [$today, $serverTime] = $this->mobile->now();
        if ((string) $event->event_date !== $today) return $this->fail('This event is not available today.', 403, ['event_date' => $event->event_date, 'server_date' => $today]);
        $lat = is_numeric($request->lat) ? (float) $request->lat : null; $lng = is_numeric($request->lng) ? (float) $request->lng : null;
        if ($lat === null || $lng === null) return $this->fail('Latitude and longitude are required');
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) return $this->fail('Latitude or longitude is outside the valid range.', 422);
        $accuracy = is_numeric($request->accuracy) ? (float) $request->accuracy : null;
        if ($accuracy !== null && ($accuracy < 0 || $accuracy > 10000)) return $this->fail('Location accuracy is invalid.', 422, ['error_code' => 'location_accuracy_invalid']);
        try {
            $geofence = $this->eventGeofence($event, $lat, $lng, $accuracy);
            ['start' => $start, 'limit' => $limit] = $this->eventPunchWindow($event, (string) $request->field);
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        }
        if (! $geofence['inside']) return $this->fail('You are outside the event location.', 403, ['error_code' => 'outside_event_geofence', 'distance_meters' => (int) round($geofence['distance_meters']), 'allowed_radius_meters' => $geofence['radius_meters'], 'geofence_shape' => $geofence['shape']]);
        if ($serverTime < $start || $serverTime > $limit) return $this->fail($request->field === 'time_in' ? 'Time in is not available yet.' : 'Time out is not available yet.', 403, ['allowed_start' => $start, 'allowed_until' => $limit, 'server_time' => $serverTime]);
        if ($request->field === 'time_in' && $event->time_in) return $this->fail('Time in already recorded.');
        if ($request->field === 'time_out' && !$event->time_in) return $this->fail('Record time in first.');
        if ($request->field === 'time_out' && $event->time_out) return $this->fail('Time out already recorded.');
        $prefix = $request->field === 'time_in' ? 'time_in' : 'time_out';

        try {
            DB::transaction(function () use ($event, $request, $serverTime, $lat, $lng, $geofence, $prefix, $r): void {
                $employee = $request->attributes->get('mobile_employee');
                if (! $employee instanceof EmployeeModel || (int) $employee->id !== (int) $r['emid']) {
                    throw new MobileAttendanceValidationException('Mobile employee context is unavailable.', 'mobile_employee_context_invalid');
                }
                $this->deviceBiometrics->consumeAttendanceProof(
                    $employee,
                    $request,
                    (string) $request->field,
                    'event_attendance',
                    (string) $request->event_id,
                );
                $assignment = DB::table('event_assignments')->where('id', (int) $event->assignment_id)->lockForUpdate()->first(['time_in', 'time_out']);
                if (! $assignment) {
                    throw new \RuntimeException('Event assignment no longer exists.');
                }
                if ($request->field === 'time_in' && $assignment->time_in) {
                    throw new \RuntimeException('Time in already recorded.');
                }
                if ($request->field === 'time_out' && (! $assignment->time_in || $assignment->time_out)) {
                    throw new \RuntimeException($assignment->time_out ? 'Time out already recorded.' : 'Record time in first.');
                }
                DB::table('event_assignments')->where('id', (int) $event->assignment_id)->update([
                    $request->field => $serverTime,
                    "{$prefix}_latitude" => $lat,
                    "{$prefix}_longitude" => $lng,
                    "distance_at_{$prefix}" => (int) round($geofence['distance_meters']),
                    'updated_at' => now(),
                ]);
            });
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        } catch (\RuntimeException $exception) {
            return $this->fail($exception->getMessage(), 409);
        }
        return $this->eventDetails($request);
    }

    private function eventQuery(array $identity, int $eventId)
    {
        return DB::table('events as e')
            ->join('event_assignments as a', function ($join) use ($identity) {
                $join->on('a.event_id', '=', 'e.id')
                    ->where('a.employee_id', (int) $identity['emid']);
            })
            ->where('e.id', $eventId);
    }

    private function mobileEventColumns(): array
    {
        return [
            'e.id as event_id',
            DB::raw('a.id as event_emp_id'),
            DB::raw('a.employee_id as emid'),
            DB::raw('a.employee_code as ecode'),
            DB::raw('a.employee_name'),
            DB::raw('a.time_in'),
            DB::raw('a.time_out'),
            'e.title as event_name', 'e.description', 'e.address as event_location', 'e.address',
            'e.latitude', 'e.longitude', ...$this->mobileEventGeofenceColumns(), 'e.event_date', 'e.event_time as time_start',
            DB::raw("'23:59:59' as time_end"),
            DB::raw("TIME(DATE_ADD(CONCAT(e.event_date, ' ', e.event_time), INTERVAL 10 MINUTE)) as timein_limit"),
            DB::raw("'23:59:59' as timeout_limit"),
            DB::raw('1 as is_open'),
        ];
    }

    /**
     * Geofence fields were added after the original events schema. Keep the
     * mobile event endpoints readable while a 142-schema database is awaiting
     * that additive migration; the actual geofence rules remain active once
     * the columns exist.
     */
    private function mobileEventGeofenceColumns(): array
    {
        return array_map(
            fn (string $column) => Schema::hasColumn('events', $column)
                ? "e.{$column}"
                : DB::raw("NULL as {$column}"),
            ['geofence_radius', 'geofence_unit', 'geofence_shape', 'geofence_polygon'],
        );
    }

    /**
     * Return the event's server-authoritative punch window. Event time must be
     * well formed before it is used to build the ten-minute check-in window.
     *
     * @return array{start: string, limit: string}
     */
    private function eventPunchWindow(object $event, string $field): array
    {
        $start = trim((string) ($event->event_time ?? ''));
        if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $start)) {
            throw new MobileAttendanceValidationException('This event does not have a valid attendance time configured.', 'event_schedule_unavailable');
        }
        if (strlen($start) === 5) $start .= ':00';

        return [
            'start' => $start,
            'limit' => $field === 'time_in' ? date('H:i:s', strtotime($start) + 600) : '23:59:59',
        ];
    }

    /**
     * Validate the configured event boundary and the reported GPS accuracy,
     * then evaluate the same circle/polygon shapes supported by web setup.
     * Old event schemas without any boundary fields retain the legacy circle
     * radius fallback; partially configured or malformed boundaries fail shut.
     *
     * @return array{inside: bool, distance_meters: float, radius_meters: float, shape: string}
     */
    private function eventGeofence(object $event, float $latitude, float $longitude, ?float $accuracy): array
    {
        if (! is_numeric($event->latitude ?? null) || ! is_numeric($event->longitude ?? null)
            || (float) $event->latitude < -90 || (float) $event->latitude > 90
            || (float) $event->longitude < -180 || (float) $event->longitude > 180) {
            throw new MobileAttendanceValidationException('This event has no valid location configured.', 'event_location_unavailable');
        }

        $hasAnyBoundarySetting = $event->geofence_radius !== null
            || $event->geofence_unit !== null
            || $event->geofence_shape !== null
            || $event->geofence_polygon !== null;
        if ($hasAnyBoundarySetting) {
            if (! is_numeric($event->geofence_radius)) {
                throw new MobileAttendanceValidationException('This event geofence is not fully configured.', 'event_geofence_unavailable');
            }
            $configuredRadius = (float) $event->geofence_radius;
            $unit = strtolower(trim((string) $event->geofence_unit));
            $shape = strtolower(trim((string) $event->geofence_shape));
        } else {
            // Compatibility for events created before geofence columns existed.
            $configuredRadius = (float) env('EVENT_LOCATION_RADIUS_METERS', 100);
            $unit = 'meters';
            $shape = 'circle';
        }

        if (! is_finite($configuredRadius) || $configuredRadius <= 0 || $configuredRadius > 200000
            || ! in_array($unit, ['meters', 'kilometers'], true)
            || ! in_array($shape, ['circle', 'polygon', 'square', 'rectangle'], true)) {
            throw new MobileAttendanceValidationException('This event geofence is not fully configured.', 'event_geofence_unavailable');
        }
        $radiusMeters = $configuredRadius * ($unit === 'kilometers' ? 1000 : 1);
        if ($accuracy !== null && (! is_finite($accuracy) || $accuracy < 0 || $accuracy > 10000)) {
            throw new MobileAttendanceValidationException('Location accuracy is invalid.', 'location_accuracy_invalid');
        }
        if ($accuracy !== null && $accuracy > $radiusMeters) {
            throw new MobileAttendanceValidationException('GPS accuracy is too low for the event attendance range. Wait for a more accurate location and retry.', 'location_accuracy_insufficient');
        }

        $distance = $this->mobile->distance($latitude, $longitude, (float) $event->latitude, (float) $event->longitude);
        if ($shape === 'circle') {
            $inside = $distance <= $radiusMeters;
        } else {
            $polygon = is_array($event->geofence_polygon)
                ? $event->geofence_polygon
                : json_decode((string) $event->geofence_polygon, true);
            if (! is_array($polygon) || count($polygon) < 3
                || (in_array($shape, ['square', 'rectangle'], true) && count($polygon) !== 4)
                || ! $this->isValidEventPolygon($polygon)) {
                throw new MobileAttendanceValidationException('This event boundary is not configured correctly.', 'event_geofence_unavailable');
            }
            $inside = $this->pointInPolygon($latitude, $longitude, $polygon);
        }

        return ['inside' => $inside, 'distance_meters' => $distance, 'radius_meters' => $radiusMeters, 'shape' => $shape];
    }

    private function isValidEventPolygon(array $polygon): bool
    {
        $points = [];
        foreach ($polygon as $point) {
            if (! is_array($point) || count($point) !== 2 || ! is_numeric($point[0]) || ! is_numeric($point[1])) return false;
            $latitude = (float) $point[0];
            $longitude = (float) $point[1];
            if (! is_finite($latitude) || ! is_finite($longitude) || $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) return false;
            $points[] = [$latitude, $longitude];
        }

        $uniquePoints = [];
        foreach ($points as [$latitude, $longitude]) {
            $uniquePoints[sprintf('%.7F:%.7F', $latitude, $longitude)] = true;
        }
        if (count($uniquePoints) < 3) return false;

        $area = 0.0;
        $count = count($points);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $area += ($points[$j][1] * $points[$i][0]) - ($points[$i][1] * $points[$j][0]);
        }

        return abs($area) > 1e-12;
    }

    /**
     * Test a latitude/longitude point against a saved polygon using the
     * standard ray-casting algorithm. Polygon points are stored as [lat, lng].
     */
    private function pointInPolygon(float $latitude, float $longitude, array $polygon): bool
    {
        $inside = false;
        $pointCount = count($polygon);

        for ($i = 0, $j = $pointCount - 1; $i < $pointCount; $j = $i++) {
            if (! is_array($polygon[$i] ?? null) || ! is_array($polygon[$j] ?? null)
                || count($polygon[$i]) !== 2 || count($polygon[$j]) !== 2
                || ! is_numeric($polygon[$i][0] ?? null) || ! is_numeric($polygon[$i][1] ?? null)
                || ! is_numeric($polygon[$j][0] ?? null) || ! is_numeric($polygon[$j][1] ?? null)) return false;

            $yi = (float) $polygon[$i][0];
            $xi = (float) $polygon[$i][1];
            $yj = (float) $polygon[$j][0];
            $xj = (float) $polygon[$j][1];
            if (! is_finite($yi) || ! is_finite($xi) || ! is_finite($yj) || ! is_finite($xj)
                || $yi < -90 || $yi > 90 || $yj < -90 || $yj > 90
                || $xi < -180 || $xi > 180 || $xj < -180 || $xj > 180) return false;
            $intersects = (($yi > $latitude) !== ($yj > $latitude))
                && ($longitude < (($xj - $xi) * ($latitude - $yi) / (($yj - $yi) ?: PHP_FLOAT_EPSILON)) + $xi);

            if ($intersects) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
    public function notifications(Request $request): JsonResponse { $r = $this->mobile->resolve($request->all()); if (!$r['emid']) return $this->fail('emid or ecode is required'); $q = DB::table('emp_notification as n')->leftJoin('events as e','e.id','=','n.event_id')->where('n.emid',$r['emid']); if ($request->boolean('unreadOnly')) $q->where('n.is_read',0); return $this->ok(['rows' => $q->orderByDesc('n.created_at')->limit(min((int) ($request->limit ?? 20),100))->get(['n.*','e.title as event_name','e.address as event_location','e.event_date','e.event_time as time_start']), 'resolved_identity' => ['emid' => $r['emid'], 'ecode' => $r['ecode']]]); }
    public function notificationRead(Request $request): JsonResponse { $r=$this->mobile->resolve($request->all()); if (!$r['emid']) return $this->fail('emid or ecode is required'); if ($request->boolean('mark_all')) { $updated=DB::table('emp_notification')->where('emid',$r['emid'])->where('is_read',0)->update(['is_read'=>1,'read_at'=>now()]); } else { if ($error=$this->input($request,['id'])) return $error; $updated=DB::table('emp_notification')->where('id',(int)$request->id)->where('emid',(int)$request->emid)->update(['is_read'=>1,'read_at'=>now()]); } return $this->ok(['updated'=>$updated]); }
}
