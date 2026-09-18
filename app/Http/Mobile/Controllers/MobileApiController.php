<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers;

use App\Http\Mobile\Services\MobileApiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

final class MobileApiController
{
    public function __construct(private readonly MobileApiService $mobile) {}

    private function ok(array $data = [], int $status = 200): JsonResponse { return response()->json(['ok' => true, ...$data], $status); }
    private function fail(string $message, int $status = 400, array $extra = []): JsonResponse { return response()->json(['ok' => false, 'message' => $message, ...$extra], $status); }
    private function input(Request $request, array $required = []): ?JsonResponse
    {
        foreach ($required as $key) if (!$request->filled($key)) return $this->fail("{$key} is required");
        return null;
    }

    public function health(): JsonResponse { try { DB::select('select 1'); return $this->ok(['message' => 'API + DB OK']); } catch (Throwable $e) { report($e); return $this->fail('DB not reachable', 500); } }
    public function time(): JsonResponse { return $this->ok(['epochMs' => (int) round(microtime(true) * 1000), 'iso' => now()->toISOString()]); }

    public function login(Request $request): JsonResponse
    {
        $request->validate(['username' => ['required', 'string'], 'pin' => ['required', 'string']]);
        $user = DB::table('muser')->where('username', trim((string) $request->username))->first();
        $valid = $user && ((Hash::check((string) $request->pin, (string) $user->spassword)) || (strlen((string) $user->spassword) === 32 && hash_equals((string) $user->spassword, md5((string) $request->pin))));
        if (!$valid) return $this->fail('Invalid credentials', 401);
        return $this->ok(['token' => Str::random(60), 'user' => ['id' => $user->id, 'username' => $user->username]], 200);
    }

    public function profile(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['emid'])) return $error;
        $e = $this->mobile->employee((int) $request->emid);
        if (!$e) return $this->fail('Employee not found', 404);
        return $this->ok(['row' => ['emid' => (int) $e->id, 'ecode' => $e->ecode, 'fullName' => $this->mobile->name($e), 'fname' => $e->fname, 'mname' => $e->mname, 'lname' => $e->lname]]);
    }

    public function location(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['emid'])) return $error;
        $b = $this->mobile->branchForEmployee((int) $request->emid);
        if (!$b?->id) return $this->fail('Assigned branch not found', 404);
        return $this->ok(['row' => ['emid' => (int) $request->emid, 'headid' => $b->headid, 'branch_id' => $b->id, 'code' => trim((string) $b->code), 'name' => trim((string) $b->name), 'address' => $this->mobile->cleanLocation($b->address), 'lat' => $b->emplat !== null ? (float) $b->emplat : null, 'lng' => $b->emplng !== null ? (float) $b->emplng : null]]);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['ecode', 'device_id'])) return $error;
        $e = $this->mobile->employee(null, (string) $request->ecode);
        if (!$e) return $this->fail('Employee code not found', 404);
        $device = trim((string) $request->device_id);
        $owner = DB::table('empdev')->where('device_id', $device)->first();
        if ($owner && (int) $owner->emid !== (int) $e->id) return $this->fail('This device is already registered to another employee.', 409);
        DB::table('empdev')->updateOrInsert(['emid' => $e->id, 'device_id' => $device], ['platform' => (string) ($request->platform ?? 'unknown'), 'device_name' => $request->device_name, 'biometric_enabled' => 0, 'biometric_type' => 'unknown', 'registered_at' => now(), 'last_seen_at' => now()]);
        return $this->ok(['emid' => (int) $e->id, 'fname' => $e->fname, 'mname' => $e->mname, 'lname' => $e->lname, 'ecode' => $e->ecode]);
    }

    public function checkDevice(Request $request): JsonResponse
    {
        if (!$request->filled('device_id') && !$request->filled('emid')) return $this->fail('device_id or emid required');
        $q = DB::table('empdev as d')->join('employee as e', 'e.id', '=', 'd.emid');
        $row = $request->filled('device_id') ? $q->where('d.device_id', trim((string) $request->device_id))->first(['d.*', 'e.fname', 'e.mname', 'e.lname']) : $q->where('d.emid', (int) $request->emid)->orderBy('d.id')->first(['d.*', 'e.fname', 'e.mname', 'e.lname']);
        if (!$row) return $this->ok(['registered' => false]);
        DB::table('empdev')->where('emid', $row->emid)->where('device_id', $row->device_id)->update(['last_seen_at' => now()]);
        $type = strtolower((string) ($row->biometric_type ?? 'unknown'));
        return $this->ok(['registered' => true, 'emid' => (int) $row->emid, 'device_id' => $row->device_id, 'fname' => $row->fname, 'mname' => $row->mname, 'lname' => $row->lname, 'biometric_enabled' => (int) ($row->biometric_enabled ?? 0), 'biometric_type' => $type, 'security_registered' => (int) ($row->biometric_enabled ?? 0) === 1 || $type === 'lockscreen', 'location_registered' => true]);
    }

    public function deviceBiometrics(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['emid', 'device_id'])) return $error;
        $device = DB::table('empdev')->where('emid', (int) $request->emid)->where('device_id', trim((string) $request->device_id));
        if (!$device->exists()) return $this->fail('Device not registered for this employee', 404);
        $device->update(['biometric_enabled' => (int) ($request->biometric_enabled ?? 1), 'biometric_type' => strtolower((string) ($request->biometric_type ?? 'unknown')), 'last_seen_at' => now()]);
        return $this->ok();
    }

    public function fcm(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['device_id', 'fcm_token'])) return $error;
        $r = $this->mobile->resolve($request->all()); if (!$r['emid']) return $this->fail('emid or ecode is required');
        $device = DB::table('empdev')->where('emid', $r['emid'])->where('device_id', trim((string) $request->device_id));
        if (!$device->exists()) return $this->fail('Device not registered for this employee', 404);
        $device->update([
            'fcm_token' => trim((string) $request->fcm_token),
            'fcm_token_updated_at' => now(),
            'fcm_updated_at' => now(),
            'last_seen_at' => now(),
        ]);
        return $this->ok(['emid' => $r['emid'], 'device_id' => $request->device_id]);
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

    public function unregisterDevice(Request $request): JsonResponse { if ($error = $this->input($request, ['device_id'])) return $error; return $this->ok(['deleted' => DB::table('empdev')->where('device_id', trim((string) $request->device_id))->delete()]); }
    public function registerLocation(): JsonResponse { return $this->ok(['registered' => true, 'message' => 'Location registration is no longer required.']); }

    private function resolvedDtr(Request $request): array { return $this->mobile->resolve($request->all()); }
    public function attendanceToday(Request $request): JsonResponse { if ($error = $this->input($request, ['dtrdate'])) return $error; $r = $this->resolvedDtr($request); if (!$r['dtrid']) return $this->fail('Employee not found', 404); return $this->ok(['row' => $this->mobile->dtrRow($r['dtrid'], substr((string) $request->dtrdate, 0, 10)), 'resolved_identity' => ['employee_id' => $r['emid'], 'dtr_emid' => $r['dtrid'], 'ecode' => $r['ecode']]]); }
    public function attendanceLatest(Request $request): JsonResponse { $r = $this->resolvedDtr($request); if (!$r['dtrid']) return $this->fail('Employee not found', 404); return $this->ok(['row' => $this->mobile->dtrRow($r['dtrid']), 'resolved_identity' => ['employee_id' => $r['emid'], 'dtr_emid' => $r['dtrid'], 'ecode' => $r['ecode']]]); }

    public function attendanceRecord(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['device_id', 'field'])) return $error;
        if (!in_array((string) $request->field, ['amin', 'amout', 'pmin', 'pmout', 'otin', 'otout'], true)) return $this->fail('Invalid field');
        $r = $this->resolvedDtr($request); if (!$r['dtrid']) return $this->fail('Employee not found', 404);
        $lat = is_numeric($request->lat) ? (float) $request->lat : null; $lng = is_numeric($request->lng) ? (float) $request->lng : null;
        if ($lat === null || $lng === null) return $this->fail('Latitude and longitude are required');
        $branches = DB::table('combranch')->whereNotNull('emplat')->whereNotNull('emplng')->get(['code', 'emplat', 'emplng']);
        if ($branches->isEmpty()) return $this->fail('No branch locations configured.', 400);
        $nearest = $branches->sortBy(fn ($b) => $this->mobile->distance($lat, $lng, (float) $b->emplat, (float) $b->emplng))->first();
        $distance = $this->mobile->distance($lat, $lng, (float) $nearest->emplat, (float) $nearest->emplng); $radius = (float) env('LOCATION_RADIUS_METERS', env('MOBILE_LOCATION_RADIUS_METERS', 100));
        if ($distance > $radius) return $this->fail('Not within any branch location.', 403, ['nearest_branch' => $nearest->code, 'distance_meters' => (int) round($distance), 'allowed_radius_meters' => $radius]);
        [$date, $serverTime] = $this->mobile->now(); $existing = DB::table('dtrrec')->where('emid', $r['dtrid'])->whereDate('dtrdate', $date)->first();
        $values = [(string) $request->field => $serverTime, 'device_id' => (string) $request->device_id, 'auth_method' => strtolower((string) ($request->auth_method ?? 'unknown')), 'biometric_type' => strtolower((string) ($request->biometric_type ?? 'unknown')), 'location' => trim((string) $nearest->code), 'onsite' => 1];
        if ($existing) DB::table('dtrrec')->where('id', $existing->id)->update($values); else DB::table('dtrrec')->insert(['emid' => $r['dtrid'], 'dtrdate' => $date, ...$values]);
        return $this->ok(['row' => $this->mobile->dtrRow($r['dtrid'], $date), 'server_time' => $serverTime, 'server_date' => $date, 'distance_meters' => (int) round($distance), 'allowed_radius_meters' => $radius]);
    }

    public function history(Request $request, bool $mine = true): JsonResponse
    {
        if ($error = $this->input($request, ['fromDate', 'toDate'])) return $error;
        $r = $mine ? $this->resolvedDtr($request) : ['dtrid' => null]; if ($mine && !$r['dtrid']) return $this->fail('Employee not found', 404);
        $q = DB::table('dtrrec as d')->join('employee as e', 'e.dtrid', '=', 'd.emid')->leftJoin('combranch as b', 'b.code', '=', 'd.location')->whereBetween('d.dtrdate', [substr((string) $request->fromDate, 0, 10), substr((string) $request->toDate, 0, 10)]); if ($mine) $q->where('d.emid', $r['dtrid']); $rows = $q->orderByDesc('d.dtrdate')->limit(min((int) ($request->limit ?? 200), 1000))->get(); $out = []; foreach ($rows as $row) foreach (['amin','amout','pmin','pmout','otin','otout'] as $field) if (!empty($row->{$field}) && $row->{$field} !== '00:00:00') $out[] = ['emid' => (int) $row->emid, 'employeeName' => $this->mobile->name($row), 'dtrdate' => substr((string) $row->dtrdate, 0, 10), 'field' => $field, 'time' => $row->{$field}, 'location' => $row->location, 'branch_code' => $row->code ?? null, 'branch_name' => $row->name ?? null, 'branch_address' => $this->mobile->cleanLocation($row->address ?? null)]; return $this->ok(['rows' => $out]);
    }

    public function statusToday(Request $request): JsonResponse { if ($error = $this->input($request, ['dtrdate'])) return $error; $date = substr((string) $request->dtrdate, 0, 10); $leaveIds = $this->mobile->employeesOnLeave($date); $rows = DB::table('employee as e')->leftJoin('dtrrec as d', function ($j) use ($date) { $j->on('d.emid', '=', 'e.dtrid')->whereDate('d.dtrdate', $date); })->selectRaw("e.id as emid, TRIM(CONCAT_WS(' ', e.fname, e.mname, e.lname)) as name, MAX(d.amin) as amin, MAX(d.amout) as amout, MAX(d.pmin) as pmin, MAX(d.pmout) as pmout")->groupBy('e.id', 'e.fname', 'e.mname', 'e.lname')->get()->map(fn ($r) => ['emid' => (int) $r->emid, 'name' => trim((string) $r->name), 'status' => in_array((int) $r->emid, $leaveIds, true) ? 'On Leave' : (collect(['amin','amout','pmin','pmout'])->contains(fn ($f) => !empty($r->{$f})) ? 'Present' : 'Absent')])->values()->all(); return $this->ok(['rows' => $rows]); }
    public function countsToday(Request $request): JsonResponse { if ($error = $this->input($request, ['dtrdate'])) return $error; $rows = $this->statusToday($request)->getData(true)['rows']; return $this->ok(['data' => ['present' => collect($rows)->where('status', 'Present')->count(), 'absent' => collect($rows)->where('status', 'Absent')->count(), 'onLeave' => collect($rows)->where('status', 'On Leave')->count()]]); }
    public function monthStatus(Request $request): JsonResponse { $request->validate(['emid' => ['required','integer'], 'year' => ['required','integer'], 'month' => ['required','integer','between:1,12']]); $r = $this->mobile->resolve($request->all()); if (!$r['dtrid']) return $this->fail('Employee not found', 404); $start = sprintf('%04d-%02d-01', $request->year, $request->month); $monthStart = \Carbon\Carbon::parse($start); $monthEnd = $monthStart->copy()->endOfMonth(); $leaveDates = $this->mobile->approvedLeaveDates((int) $r['emid'], $monthStart->toDateString(), $monthEnd->toDateString()); $days = []; $date = $monthStart->copy(); while ($date->month == (int) $request->month) { $row = $this->mobile->dtrRow($r['dtrid'], $date->toDateString()); $dateKey = $date->toDateString(); $days[] = ['date' => $dateKey, 'weekday' => $date->format('D'), 'day' => $date->day, 'status' => in_array($dateKey, $leaveDates, true) ? 'On Leave' : ($row && collect(['amin','amout','pmin','pmout'])->contains(fn ($f) => !empty($row->{$f})) ? 'Present' : 'Absent')]; $date->addDay(); } return $this->ok(['rows' => $days]); }

    public function events(Request $request): JsonResponse
    {
        $r = $this->mobile->resolve($request->all());
        if (!$r['emid'] && !$r['ecode']) return $this->fail('emid or ecode required');

        // Return ALL events so every employee can see them, with their own
        // attendance data (time_in / time_out) when an assignment row exists.
        $rows = DB::table('events as e')
            ->leftJoin('event_assignments as a', function ($join) use ($r) {
                $join->on('a.event_id', '=', 'e.id')
                    ->where(function ($q) use ($r) {
                        $q->where('a.employee_id', $r['emid'])
                          ->orWhere('a.employee_code', $r['ecode']);
                    });
            })
            ->orderBy('e.event_date')->orderBy('e.event_time')
            ->get($this->mobileEventColumns());

        return $this->ok(['rows' => $rows, 'resolved_identity' => ['emid' => $r['emid'], 'ecode' => $r['ecode']]]);
    }

    public function eventDetails(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['event_id'])) return $error;
        $r = $this->mobile->resolve($request->all());
        if (!$r['emid'] && !$r['ecode']) return $this->fail('emid or ecode required');
        $row = $this->eventQuery($r, (int) $request->event_id)->first($this->mobileEventColumns());
        return $row ? $this->ok(['row' => $row]) : $this->fail('Event not found', 404);
    }

    public function eventRecord(Request $request): JsonResponse
    {
        if ($error = $this->input($request, ['event_id', 'device_id', 'field'])) return $error;
        if (!in_array((string) $request->field, ['time_in', 'time_out'], true)) return $this->fail('field must be time_in or time_out');
        $r = $this->mobile->resolve($request->all()); if (!$r['emid']) return $this->fail('emid or ecode is required');

        // Fetch the event (no assignment row required yet)
        $event = DB::table('events as e')
            ->leftJoin('event_assignments as a', function ($join) use ($r) {
                $join->on('a.event_id', '=', 'e.id')
                    ->where(function ($q) use ($r) {
                        $q->where('a.employee_id', $r['emid'])
                          ->orWhere('a.employee_code', $r['ecode']);
                    });
            })
            ->where('e.id', (int) $request->event_id)
            ->first(['a.id as assignment_id','a.time_in','a.time_out','e.title','e.description','e.address','e.latitude','e.longitude','e.geofence_radius','e.geofence_unit','e.geofence_shape','e.geofence_polygon','e.event_date','e.event_time']);

        if (!$event) return $this->fail('Event not found', 404);
        if ($request->filled('device_id') && !DB::table('empdev')->where('emid', $r['emid'])->where('device_id', (string) $request->device_id)->exists()) return $this->fail('Device is not registered for this employee.', 403);
        [$today, $serverTime] = $this->mobile->now();
        if ((string) $event->event_date !== $today) return $this->fail('This event is not available today.', 403, ['event_date' => $event->event_date, 'server_date' => $today]);
        $lat = is_numeric($request->lat) ? (float) $request->lat : null; $lng = is_numeric($request->lng) ? (float) $request->lng : null;
        if ($lat === null || $lng === null) return $this->fail('Latitude and longitude are required');
        if ($event->latitude === null || $event->longitude === null) return $this->fail('This event has no location configured.', 422);
        $distance = $this->mobile->distance($lat, $lng, (float) $event->latitude, (float) $event->longitude);
        $configuredRadius = is_numeric($event->geofence_radius) ? (float) $event->geofence_radius : (float) env('EVENT_LOCATION_RADIUS_METERS', 100);
        $radiusMeters = ($event->geofence_unit ?? 'meters') === 'kilometers' ? $configuredRadius * 1000 : $configuredRadius;
        $shape = $event->geofence_shape ?: 'circle';
        $polygon = is_array($event->geofence_polygon)
            ? $event->geofence_polygon
            : json_decode((string) $event->geofence_polygon, true);
        $insideGeofence = $shape !== 'circle' && is_array($polygon) && count($polygon) >= 3
            ? $this->pointInPolygon($lat, $lng, $polygon)
            : $distance <= $radiusMeters;
        if (! $insideGeofence) return $this->fail('You are outside the event location.', 403, ['distance_meters' => (int) round($distance), 'allowed_radius_meters' => $radiusMeters, 'geofence_shape' => $shape]);
        $start = (string) $event->event_time;
        $limit = $request->field === 'time_in' ? date('H:i:s', strtotime($start) + 600) : '23:59:59';
        if ($serverTime < $start || $serverTime > $limit) return $this->fail($request->field === 'time_in' ? 'Time in is not available yet.' : 'Time out is not available yet.', 403, ['allowed_start' => $start, 'allowed_until' => $limit, 'server_time' => $serverTime]);
        if ($request->field === 'time_in' && $event->time_in) return $this->fail('Time in already recorded.');
        if ($request->field === 'time_out' && !$event->time_in) return $this->fail('Record time in first.');
        if ($request->field === 'time_out' && $event->time_out) return $this->fail('Time out already recorded.');
        $prefix = $request->field === 'time_in' ? 'time_in' : 'time_out';

        // Auto-create the assignment row if the employee has none yet, then record attendance
        $employeeInfo = DB::table('employee')->where('id', $r['emid'])->first(['ecode', 'fname', 'mname', 'lname']);
        DB::table('event_assignments')->updateOrInsert(
            ['event_id' => (int) $request->event_id, 'employee_id' => $r['emid']],
            array_filter([
                'employee_code' => $r['ecode'] ?? ($employeeInfo->ecode ?? null),
                'employee_name' => $employeeInfo ? trim(implode(' ', array_filter([$employeeInfo->fname, $employeeInfo->mname, $employeeInfo->lname]))) : null,
                $request->field => $serverTime,
                "{$prefix}_latitude" => $lat,
                "{$prefix}_longitude" => $lng,
                "distance_at_{$prefix}" => (int) round($distance),
                'updated_at' => now(),
                'created_at' => now(),
            ], fn ($v) => $v !== null)
        );
        return $this->eventDetails($request);
    }

    private function eventQuery(array $identity, int $eventId)
    {
        return DB::table('events as e')
            ->leftJoin('event_assignments as a', function ($join) use ($identity) {
                $join->on('a.event_id', '=', 'e.id')
                    ->where(function ($q) use ($identity) {
                        $q->where('a.employee_id', $identity['emid'])
                          ->orWhere('a.employee_code', $identity['ecode']);
                    });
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
            'e.latitude', 'e.longitude', 'e.geofence_radius', 'e.geofence_unit', 'e.geofence_shape', 'e.geofence_polygon', 'e.event_date', 'e.event_time as time_start',
            DB::raw("'23:59:59' as time_end"),
            DB::raw("TIME(DATE_ADD(CONCAT(e.event_date, ' ', e.event_time), INTERVAL 10 MINUTE)) as timein_limit"),
            DB::raw("'23:59:59' as timeout_limit"),
            DB::raw('1 as is_open'),
        ];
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
            if (! isset($polygon[$i][0], $polygon[$i][1], $polygon[$j][0], $polygon[$j][1])) {
                continue;
            }

            $yi = (float) $polygon[$i][0];
            $xi = (float) $polygon[$i][1];
            $yj = (float) $polygon[$j][0];
            $xj = (float) $polygon[$j][1];
            $intersects = (($yi > $latitude) !== ($yj > $latitude))
                && ($longitude < (($xj - $xi) * ($latitude - $yi) / (($yj - $yi) ?: PHP_FLOAT_EPSILON)) + $xi);

            if ($intersects) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
    public function notifications(Request $request): JsonResponse { $r = $this->mobile->resolve($request->query()); if (!$r['emid']) return $this->fail('emid or ecode is required'); $q = DB::table('emp_notification as n')->leftJoin('events as e','e.id','=','n.event_id')->where('n.emid',$r['emid']); if ($request->boolean('unreadOnly')) $q->where('n.is_read',0); return $this->ok(['rows' => $q->orderByDesc('n.created_at')->limit(min((int) ($request->limit ?? 20),100))->get(['n.*','e.title as event_name','e.address as event_location','e.event_date','e.event_time as time_start']), 'resolved_identity' => ['emid' => $r['emid'], 'ecode' => $r['ecode']]]); }
    public function notificationRead(Request $request): JsonResponse { if ($request->boolean('mark_all')) { $r=$this->mobile->resolve($request->all()); $updated=DB::table('emp_notification')->where('emid',$r['emid'])->where('is_read',0)->update(['is_read'=>1,'read_at'=>now()]); } else { if ($error=$this->input($request,['id'])) return $error; $updated=DB::table('emp_notification')->where('id',(int)$request->id)->update(['is_read'=>1,'read_at'=>now()]); } return $this->ok(['updated'=>$updated]); }
}
