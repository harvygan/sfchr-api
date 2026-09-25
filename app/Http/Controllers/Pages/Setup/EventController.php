<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Jobs\SendEventCreatedPushNotification;
use App\Jobs\SendEventUpdatedPushNotification;
use App\Models\Event;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class EventController extends Controller
{
    private const MODULE_KEY = 'events';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view events'), 403);

        $this->logActivity('view', 'Viewed events setup page for event management.');

        return view('pages.setup.events.index');
    }

    public function load(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view events'), 403);

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'events' => Event::with('assignments.employee')->latest('event_date')->latest('id')->get(),
                'employees' => EmployeeModel::query()
                    ->whereNull('inactive_date')
                    ->orderBy('lname')->orderBy('fname')
                    ->get(['id', 'ecode', 'fname', 'mname', 'lname']),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create events'), 403);

        try {
            $validated = $this->validatedData($request);
            $employeeIds = $validated['employee_ids'] ?? [];
            unset($validated['employee_ids']);
            $event = DB::transaction(function () use ($validated, $employeeIds): Event {
                $event = Event::create($validated);
                $this->syncAssignments($event, $employeeIds);
                return $event->load('assignments.employee');
            });
            $this->logActivity('create', sprintf('Created event: id=%d, title=%s.', $event->id, $event->title));

            try {
                SendEventCreatedPushNotification::dispatch((int) $event->id)->afterCommit();
            } catch (\Throwable $e) {
                Log::error('Event created but push notification could not be queued.', [
                    'event_id' => $event->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json(['success' => true, 'message' => 'Event created successfully!', 'data' => $event], 201);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            Log::error('Event creation failed.', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Something went wrong while creating the event.'], 500);
        }
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update events'), 403);

        try {
            $validated = $this->validatedData($request, true);
            $event = Event::findOrFail($validated['id']);
            unset($validated['id']);
            $employeeIds = $validated['employee_ids'] ?? [];
            unset($validated['employee_ids']);
            DB::transaction(function () use ($event, $validated, $employeeIds): void {
                $event->update($validated);
                $this->syncAssignments($event, $employeeIds);
            });
            $event->load('assignments.employee');
            $this->logActivity('update', sprintf('Updated event: id=%d, title=%s.', $event->id, $event->title));

            try {
                SendEventUpdatedPushNotification::dispatch((int) $event->id)->afterCommit();
            } catch (\Throwable $e) {
                Log::error('Event updated but push notification could not be queued.', [
                    'event_id' => $event->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json(['success' => true, 'message' => 'Event updated successfully!', 'data' => $event->refresh()]);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            Log::error('Event update failed.', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Something went wrong while updating the event.'], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete events'), 403);

        try {
            $validated = $request->validate(['id' => 'required|integer|exists:events,id']);
            $event = Event::findOrFail($validated['id']);
            $title = $event->title;
            $event->assignments()->delete();
            $event->delete();
            $this->logActivity('delete', sprintf('Deleted event: id=%d, title=%s.', $validated['id'], $title));

            return response()->json(['success' => true, 'message' => 'Event deleted successfully.']);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validation failed', 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            Log::error('Event deletion failed.', ['error' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => 'Failed to delete event.'], 500);
        }
    }

    private function validatedData(Request $request, bool $withId = false): array
    {
        $polygon = $request->input('geofence_polygon');
        if (is_string($polygon) && trim($polygon) !== '') {
            $decodedPolygon = json_decode($polygon, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw ValidationException::withMessages(['geofence_polygon' => 'Polygon coordinates must be valid JSON.']);
            }
            $request->merge(['geofence_polygon' => $decodedPolygon]);
        } elseif ($polygon === '' || $polygon === null) {
            $request->merge(['geofence_polygon' => null]);
        }

        $rules = [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'event_date' => 'required|date',
            'event_time' => 'required|date_format:H:i',
            'address' => 'nullable|string|max:1000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'geofence_radius' => 'nullable|numeric|gt:0|max:200000',
            'geofence_unit' => 'nullable|in:meters,kilometers',
            'geofence_shape' => 'nullable|in:circle,polygon,square,rectangle',
            'geofence_polygon' => 'nullable|array',
            'geofence_polygon.*' => 'array|size:2',
            'geofence_polygon.*.0' => 'numeric|between:-90,90',
            'geofence_polygon.*.1' => 'numeric|between:-180,180',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'integer|exists:employee,id',
        ];

        if ($withId) {
            $rules = ['id' => 'required|integer|exists:events,id'] + $rules;
        }

        $validated = $request->validate($rules);
        $hasLatitude = array_key_exists('latitude', $validated) && $validated['latitude'] !== null;
        $hasLongitude = array_key_exists('longitude', $validated) && $validated['longitude'] !== null;

        if ($hasLatitude !== $hasLongitude) {
            throw ValidationException::withMessages(['latitude' => 'Latitude and longitude must be provided together.']);
        }

        $geofenceFields = ['geofence_radius', 'geofence_unit', 'geofence_shape', 'geofence_polygon'];
        $hasGeofence = collect($geofenceFields)->contains(fn (string $field): bool => array_key_exists($field, $validated) && $validated[$field] !== null);

        if (! $hasLatitude) {
            foreach ($geofenceFields as $field) {
                $validated[$field] = null;
            }
        } elseif ($hasGeofence) {
            if (($validated['geofence_radius'] ?? null) === null || ($validated['geofence_unit'] ?? null) === null || ($validated['geofence_shape'] ?? null) === null) {
                throw ValidationException::withMessages(['geofence_radius' => 'Range, unit, and shape are required when a geofence is configured.']);
            }

            if ($validated['geofence_shape'] !== 'circle') {
                if (! $this->isValidPolygon($validated['geofence_polygon'] ?? [])) {
                    throw ValidationException::withMessages(['geofence_polygon' => 'A geofence boundary must have at least three distinct points that form a boundary.']);
                }
                if (in_array($validated['geofence_shape'], ['square', 'rectangle'], true) && count($validated['geofence_polygon'] ?? []) !== 4) {
                    throw ValidationException::withMessages(['geofence_polygon' => 'Square and rectangle geofences must contain four boundary corners.']);
                }
            } else {
                $validated['geofence_polygon'] = null;
            }
        } else {
            foreach ($geofenceFields as $field) {
                $validated[$field] = null;
            }
        }

        return $validated;
    }

    private function isValidPolygon(array $polygon): bool
    {
        $points = array_values(array_map(static fn (array $point): array => [(float) $point[0], (float) $point[1]], $polygon));
        $uniquePoints = [];
        foreach ($points as $point) {
            $uniquePoints[sprintf('%.7F:%.7F', $point[0], $point[1])] = true;
        }

        if (count($uniquePoints) < 3) {
            return false;
        }

        $area = 0.0;
        $count = count($points);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $area += ($points[$j][1] * $points[$i][0]) - ($points[$i][1] * $points[$j][0]);
        }

        return abs($area) > 1e-12;
    }

    private function syncAssignments(Event $event, array $employeeIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));
        $employees = EmployeeModel::query()->whereIn('id', $ids)->get();

        // Keep the assignment relationship as the source of truth. Existing
        // assignment rows retain their attendance fields; deselected rows are
        // removed and newly selected employees are attached once.
        $event->employees()->sync($employees->modelKeys());

        foreach ($employees as $employee) {
            $event->assignments()->updateOrCreate(
                ['employee_id' => $employee->id],
                ['employee_code' => $employee->ecode, 'employee_name' => $employee->full_name]
            );
        }
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(moduleKey: self::MODULE_KEY, actionKey: $actionKey, activity: $activity, employeeId: null);
        } catch (\Throwable) {
            // Activity logging must not prevent event management actions.
        }
    }
}
