<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class EmployeeNotificationsApiController
{
    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly EmployeePortalJsonResponder $responder,
    ) {}

    public function index(Request $request): Response
    {
        try {
            $employee = $this->contextResolver->requireEmployee($request);
            $limit = min(max((int) $request->query('limit', 50), 1), 100);
            $items = [];
            $unreadCount = 0;

            if (Schema::hasTable('mobile_notifications')) {
                $unreadCount += DB::table('mobile_notifications')
                    ->where('employee_id', (int) $employee->getKey())
                    ->whereNull('read_at')
                    ->count();
                $items = DB::table('mobile_notifications')
                    ->where('employee_id', (int) $employee->getKey())
                    ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit($limit)
                    ->get(['id', 'type', 'title', 'body', 'target', 'read_at', 'created_at'])
                    ->map(static function (object $row): array {
                        $target = json_decode((string) $row->target, true);

                        return [
                            'id' => (int) $row->id,
                            'source' => 'mobile',
                            'type' => (string) $row->type,
                            'title' => (string) $row->title,
                            'message' => (string) $row->body,
                            'target' => is_array($target) ? $target : [],
                            'is_read' => $row->read_at !== null,
                            'created_at' => $row->created_at,
                        ];
                    })->all();
            }

            // Keep legacy event notifications visible while the mobile inbox
            // transitions from emp_notification to the typed notification table.
            if (Schema::hasTable('emp_notification')) {
                $unreadCount += DB::table('emp_notification')
                    ->where('emid', (int) $employee->getKey())
                    ->where('is_read', 0)
                    ->count();
            }
            if (Schema::hasTable('emp_notification')) {
                $legacy = DB::table('emp_notification as n')
                    ->leftJoin('events as e', 'e.id', '=', 'n.event_id')
                    ->where('n.emid', (int) $employee->getKey())
                    ->orderBy('n.is_read')
                    ->orderByDesc('n.created_at')
                    ->orderByDesc('n.id')
                    ->limit($limit)
                    ->get([
                        'n.id', 'n.event_id', 'n.title', 'n.is_read', 'n.created_at',
                        'e.title as event_name', 'e.address as event_location',
                        'e.event_date', 'e.event_time as time_start',
                    ]);

                foreach ($legacy as $row) {
                    $eventId = (int) ($row->event_id ?? 0);
                    $eventName = trim((string) ($row->event_name ?? ''));
                    $eventTitle = trim((string) ($row->title ?? 'Event update'));
                    if ($eventName !== '' && in_array(mb_strtolower($eventTitle), ['new event', 'event updated', 'event update'], true)) {
                        $eventTitle .= ': '.$eventName;
                    }
                    $items[] = [
                        'id' => (int) $row->id,
                        'source' => 'event',
                        'type' => 'event',
                        'title' => $eventTitle,
                        'message' => $this->legacyEventDetails($row),
                        'target' => ['screen' => 'event', 'event_id' => $eventId],
                        'event_id' => $eventId,
                        'event_name' => (string) ($row->event_name ?? ''),
                        'event_location' => (string) ($row->event_location ?? ''),
                        'event_date' => (string) ($row->event_date ?? ''),
                        'time_start' => (string) ($row->time_start ?? ''),
                        'is_read' => (bool) $row->is_read,
                        'created_at' => $row->created_at,
                    ];
                }
            }

            usort($items, static function (array $a, array $b): int {
                $readOrder = ((bool) ($a['is_read'] ?? false)) <=> ((bool) ($b['is_read'] ?? false));
                if ($readOrder !== 0) return $readOrder;

                $createdOrder = strcmp(
                    (string) ($b['created_at'] ?? ''),
                    (string) ($a['created_at'] ?? ''),
                );
                if ($createdOrder !== 0) return $createdOrder;

                return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
            });
            $items = array_slice($items, 0, $limit);

            return $this->responder->success([
                'items' => $items,
                'unread_count' => $unreadCount,
            ]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    private function legacyEventDetails(object $row): string
    {
        $parts = [];
        $date = trim((string) ($row->event_date ?? ''));
        if ($date !== '') {
            try { $parts[] = Carbon::parse($date)->format('M j, Y'); } catch (Throwable) {}
        }
        $time = trim((string) ($row->time_start ?? ''));
        if ($time !== '') {
            try { $parts[] = Carbon::parse($time)->format('g:i A'); } catch (Throwable) {}
        }
        $location = trim((string) ($row->event_location ?? ''));
        if ($location !== '') $parts[] = $location;

        return implode(' | ', $parts);
    }

    public function read(Request $request): Response
    {
        try {
            $employee = $this->contextResolver->requireEmployee($request);
            $data = $request->validate([
                'id' => ['nullable', 'integer', 'min:1'],
                'source' => ['nullable', 'in:mobile,event'],
                'mark_all' => ['nullable', 'boolean'],
            ]);
            $employeeId = (int) $employee->getKey();
            $updated = 0;

            if (($data['mark_all'] ?? false) === true) {
                if (Schema::hasTable('mobile_notifications')) {
                    $updated += DB::table('mobile_notifications')
                        ->where('employee_id', $employeeId)
                        ->whereNull('read_at')
                        ->update(['read_at' => now(), 'updated_at' => now()]);
                }
                if (Schema::hasTable('emp_notification')) {
                    $updated += DB::table('emp_notification')
                        ->where('emid', $employeeId)
                        ->where('is_read', 0)
                        ->update(['is_read' => 1]);
                }
            } else {
                if (! isset($data['id'])) {
                    return $this->responder->error('', 422);
                }
                $source = $data['source'] ?? 'mobile';
                if ($source === 'event' && Schema::hasTable('emp_notification')) {
                    $updated = DB::table('emp_notification')
                        ->where('id', (int) $data['id'])
                        ->where('emid', $employeeId)
                        ->update(['is_read' => 1]);
                } elseif (Schema::hasTable('mobile_notifications')) {
                    $updated = DB::table('mobile_notifications')
                        ->where('id', (int) $data['id'])
                        ->where('employee_id', $employeeId)
                        ->whereNull('read_at')
                        ->update(['read_at' => now(), 'updated_at' => now()]);
                }
            }

            return $this->responder->success(['updated' => $updated]);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    private function errorFrom(Throwable $exception): Response
    {
        if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
        if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
        if ($exception instanceof ValidationException) return $this->responder->validation($exception->errors());
        if ($exception instanceof QueryException) {
            report($exception);
            return $this->responder->error('', 503);
        }
        if ($exception instanceof HttpExceptionInterface) {
            return $this->responder->error('', $exception->getStatusCode());
        }

        report($exception);
        return $this->responder->error('', 500);
    }
}
