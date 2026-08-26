<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\BenefitModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BenefitController extends Controller
{
    private const MODULE_KEY = 'benefit';

    private const CONTRIBUTION_FIELD_LABELS = [
        'contri' => 'Contribution',
        'tax' => 'Tax',
        'ssscon' => 'SSS Contribution',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view benefit'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed benefit setup page for benefit configuration management.'
        );

        return view('pages.setup.benefits.index');
    }

    public function loadBenefit(): JsonResponse
    {
        abort_unless(auth()->user()?->can('view benefit'), 403);

        $benefit = BenefitModel::all();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'Benefit' => $benefit,
            ],
        ]);
    }

    public function updateContribution(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->can('check-uncheck contribution'), 403);

        $request->validate([
            'id' => 'required|integer|exists:benefit,id',
            'field' => 'required|string',
            'value' => 'required|in:0,1',
        ]);

        $allowed = ['contri', 'tax', 'ssscon'];

        if (! in_array($request->field, $allowed, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Field not allowed',
            ], 400);
        }

        $benefit = BenefitModel::findOrFail($request->id);
        $oldValue = (string) $benefit->{$request->field};
        $benefit->{$request->field} = $request->value;
        $benefit->save();

        $fieldLabel = self::CONTRIBUTION_FIELD_LABELS[$request->field] ?? $request->field;
        $oldStatusLabel = $oldValue === '1' ? 'Enabled' : 'Disabled';
        $newStatusLabel = $request->value === '1' ? 'Enabled' : 'Disabled';

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated benefit setting: %s; field=%s; status=%s -> %s.',
                $this->describeBenefit($benefit),
                $fieldLabel,
                $oldStatusLabel,
                $newStatusLabel
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Field updated successfully',
            'field' => $request->field,
            'value' => $request->value,
        ]);
    }

    public function createBenefit(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->can('create benefit'), 403);

        try {
            $validated = $request->validate([
                'code' => 'required|string',
                'name' => 'required|string',
                'typebeni' => 'required',
                'ratebeni' => 'required_if:typebeni,2',
                'computation_type' => 'nullable|in:fixed,per_day_present',
                'per_day_half_day_mode' => 'nullable|in:exclude,half,whole',
            ]);

            $validated['computation_type'] = $validated['computation_type'] ?? 'fixed';
            $validated['per_day_half_day_mode'] = $validated['per_day_half_day_mode'] ?? 'half';
            if ((string) $validated['typebeni'] === '2') {
                $validated['computation_type'] = 'fixed';
                $validated['per_day_half_day_mode'] = 'half';
            }

            if (BenefitModel::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Benefit code already exists.',
                    'errors' => ['code' => ['This benefit code is already taken.']],
                ], 200);
            }

            $benefit = BenefitModel::create($validated);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created benefit: %s.',
                    $this->describeBenefit($benefit)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Benefit created successfully!',
                'data' => $benefit,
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

    public function updateBenefit(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->can('update benefit'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:benefit,id',
                'code' => 'required|string',
                'name' => 'required|string',
                'typebeni' => 'required',
                'ratebeni' => 'required_if:typebeni,2',
                'computation_type' => 'nullable|in:fixed,per_day_present',
                'per_day_half_day_mode' => 'nullable|in:exclude,half,whole',
            ]);

            $validated['computation_type'] = $validated['computation_type'] ?? 'fixed';
            $validated['per_day_half_day_mode'] = $validated['per_day_half_day_mode'] ?? 'half';
            if ((string) $validated['typebeni'] === '2') {
                $validated['computation_type'] = 'fixed';
                $validated['per_day_half_day_mode'] = 'half';
            }

            if (
                BenefitModel::where('code', $validated['code'])
                    ->where('id', '!=', $validated['id'])
                    ->exists()
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Benefit code already exists.',
                ], 409);
            }

            $benefit = BenefitModel::findOrFail($validated['id']);
            $old = $benefit->getOriginal();

            $benefit->update($validated);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated benefit: %s; changes: %s.',
                    $this->describeBenefit($benefit),
                    $this->buildBenefitChangeSummary($old, $benefit)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Benefit updated successfully!',
                'data' => $benefit,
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

    public function deleteBenefit(Request $request): JsonResponse
    {
        abort_unless(auth()->user()->can('delete benefit'), 403);

        try {
            $request->validate([
                'id' => 'required|integer|exists:benefit,id',
            ]);

            $benefit = BenefitModel::findOrFail($request->id);
            $benefitSummary = $this->describeBenefit($benefit);
            $linkedScheduleCount = $benefit->schedules()->count();

            $benefit->schedules()->delete();
            $benefit->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted benefit: %s; deleted linked schedules=%d.',
                    $benefitSummary,
                    $linkedScheduleCount
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Benefit + linked schedules deleted successfully.',
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete benefit.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so benefit setup actions still work.
        }
    }

    private function describeBenefit(BenefitModel $benefit): string
    {
        return sprintf(
            'id=%d, code=%s, name=%s, typebeni=%s, ratebeni=%s, computation_type=%s, half_day_mode=%s, contribution=%s, tax=%s, sss_contribution=%s',
            (int) $benefit->id,
            $this->formatAuditValue($benefit->code),
            $this->formatAuditValue($benefit->name),
            $this->formatAuditValue($benefit->typebeni),
            $this->formatAuditValue($benefit->ratebeni),
            $this->formatAuditValue($benefit->computation_type ?? 'fixed'),
            $this->formatAuditValue($benefit->per_day_half_day_mode ?? 'half'),
            $this->formatToggleValue($benefit->contri ?? null),
            $this->formatToggleValue($benefit->tax ?? null),
            $this->formatToggleValue($benefit->ssscon ?? null)
        );
    }

    private function buildBenefitChangeSummary(array $old, BenefitModel $benefit): string
    {
        $fields = ['code', 'name', 'typebeni', 'ratebeni', 'computation_type', 'per_day_half_day_mode'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $benefit->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function formatToggleValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        return (string) $value === '1' ? 'Enabled' : 'Disabled';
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
