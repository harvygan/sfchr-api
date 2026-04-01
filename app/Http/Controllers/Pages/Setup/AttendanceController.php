<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\DeductionModel;
use App\Models\TardinessModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    private const MODULE_KEY = 'attendance';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view attendance'), 403);

        $this->logAttendanceActivity(
            actionKey: 'view',
            activity: 'Viewed attendance setup page for managing tardiness deduction rules.'
        );

        return view('pages.setup.attendance.index');
    }

    public function loadTardiness(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view attendance'), 403);

        $tardiness = TardinessModel::with('deduction')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'Tardiness' => $tardiness,
            ],
        ]);
    }

    public function createAttendance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create attendance'), 403);

        try {
            $validated = $request->validate([
                'deduc' => 'required|string',
                'tardi' => 'required',
                'tardie' => 'required',
                'tardien' => 'required',
                'tardin' => 'required',
            ]);

            if (TardinessModel::where('deduc', $validated['deduc'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance Deduction already exists.',
                    'errors' => ['code' => ['This attendance deduction id is already taken.']],
                ], 200);
            }

            $attendance = TardinessModel::create($validated);
            $attendance->load('deduction');

            $this->logAttendanceActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created attendance deduction rule: %s.',
                    $this->describeAttendance($attendance)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Attendance created successfully!',
                'data' => $attendance,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateAttendance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update attendance'), 403);

        try {
            $validated = $request->validate([
                'deduc' => 'required|string',
                'tardi' => 'required|numeric',
                'tardie' => 'required|numeric',
                'tardien' => 'required|integer',
                'tardin' => 'required|integer',
                'id' => 'required|integer',
            ]);

            $attendance = TardinessModel::findOrFail($validated['id']);
            $old = $attendance->getOriginal();

            if (
                TardinessModel::where('deduc', $validated['deduc'])
                    ->where('id', '!=', $validated['id'])
                    ->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Attendance Deduction already exists.',
                    'errors' => ['deduc' => ['This attendance deduction id is already taken.']],
                ], 200);
            }

            $attendance->update($validated);
            $attendance->load('deduction');

            $this->logAttendanceActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated attendance deduction rule: %s; changes: %s.',
                    $this->describeAttendance($attendance),
                    $this->buildAttendanceChangeSummary($old, $attendance)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Attendance updated successfully!',
                'data' => $attendance,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteAttendance(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete attendance'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:tardiness,id',
            ]);

            $attendance = TardinessModel::findOrFail($validated['id']);
            $attendance->load('deduction');
            $attendanceSummary = $this->describeAttendance($attendance);

            $attendance->delete();

            $this->logAttendanceActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted attendance deduction rule: %s.',
                    $attendanceSummary
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Attendance deleted successfully!',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function logAttendanceActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so attendance setup actions still work.
        }
    }

    private function describeAttendance(TardinessModel $attendance): string
    {
        $attendance->loadMissing('deduction');

        return sprintf(
            'id=%d, deduction=%s, tardi=%s, tardie=%s, tardien=%s, tardin=%s',
            (int) $attendance->id,
            $this->formatDeductionReference(
                $this->normalizeNullableInt($attendance->deduc),
                $attendance->deduction
            ),
            $this->formatAuditValue($attendance->tardi),
            $this->formatAuditValue($attendance->tardie),
            $this->formatAuditValue($attendance->tardien),
            $this->formatAuditValue($attendance->tardin)
        );
    }

    private function buildAttendanceChangeSummary(array $old, TardinessModel $attendance): string
    {
        $attendance->loadMissing('deduction');

        $fields = ['tardi', 'tardie', 'tardien', 'tardin'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $attendance->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        $oldDeductionId = $this->normalizeNullableInt($old['deduc'] ?? null);
        $newDeductionId = $this->normalizeNullableInt($attendance->deduc);

        if ($oldDeductionId !== $newDeductionId) {
            $deductionIds = array_values(array_unique(array_filter([$oldDeductionId, $newDeductionId])));
            $deductions = $deductionIds === []
                ? collect()
                : DeductionModel::query()->whereIn('id', $deductionIds)->get()->keyBy('id');

            $changes[] = sprintf(
                'deduction: %s -> %s',
                $this->formatDeductionReference($oldDeductionId, $deductions->get($oldDeductionId)),
                $this->formatDeductionReference($newDeductionId, $deductions->get($newDeductionId) ?? $attendance->deduction)
            );
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatDeductionReference(?int $deductionId, ?DeductionModel $deduction = null): string
    {
        if ($deductionId === null) {
            return 'null';
        }

        $deduction ??= DeductionModel::query()->find($deductionId);

        return sprintf(
            'id=%d, code=%s, name=%s',
            $deductionId,
            $this->formatAuditValue($deduction?->code ?? 'Unknown'),
            $this->formatAuditValue($deduction?->name ?? 'Unknown')
        );
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
