<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Jobs\SendEventCreatedPushNotification;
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
        $rules = [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'event_date' => 'required|date',
            'event_time' => 'required|date_format:H:i',
            'address' => 'nullable|string|max:1000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'integer|exists:employee,id',
        ];

        if ($withId) {
            $rules = ['id' => 'required|integer|exists:events,id'] + $rules;
        }

        return $request->validate($rules);
    }

    private function syncAssignments(Event $event, array $employeeIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));
        $employees = EmployeeModel::query()->whereIn('id', $ids)->get();
        $event->assignments()->whereNotIn('employee_id', $employees->pluck('id'))->delete();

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
