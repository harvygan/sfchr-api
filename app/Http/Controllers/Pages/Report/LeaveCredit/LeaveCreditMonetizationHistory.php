<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report\LeaveCredit;

use App\Http\Controllers\Controller;
use App\Models\LeaveCreditMonetization;
use App\Services\Leave\LeaveCreditMonetizationService;
use App\Support\Leave\LeaveMonetizationClassification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

final class LeaveCreditMonetizationHistory extends Controller
{
    public function __construct(private readonly LeaveCreditMonetizationService $monetization)
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        return view('pages.report.LeaveCredit.monetization_history', [
            'classificationLabels' => LeaveMonetizationClassification::labels(),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('report leave credit individual'), 403);

        $filters = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employee,id'],
            'credit_year' => ['nullable', 'integer', 'digits:4'],
            'bucket' => ['nullable', 'string', 'in:vl,sl,sil'],
            'status' => ['nullable', 'string', 'in:active,reversal,void'],
        ]);

        if (! Schema::hasTable('leave_credit_monetizations')) {
            return response()->json(['data' => []]);
        }

        $rows = \DB::table('leave_credit_monetizations as lcm')
            ->leftJoin('employee as e', 'e.id', '=', 'lcm.employee_id')
            ->when(isset($filters['employee_id']), fn ($query) => $query->where('lcm.employee_id', $filters['employee_id']))
            ->when(isset($filters['credit_year']), fn ($query) => $query->where('lcm.credit_year', $filters['credit_year']))
            ->when(isset($filters['bucket']), fn ($query) => $query->where('lcm.bucket', $filters['bucket']))
            ->when(isset($filters['status']), fn ($query) => $query->where('lcm.status', $filters['status']))
            ->orderByDesc('lcm.cutoff_date')
            ->orderByDesc('lcm.id')
            ->get([
                'lcm.id',
                'lcm.employee_id',
                'e.ecode as employee_no',
                'e.lname',
                'e.fname',
                'e.mname',
                'lcm.credit_year',
                'lcm.cutoff_date',
                'lcm.bucket',
                'lcm.available_units',
                'lcm.monetized_units',
                'lcm.daily_salary',
                'lcm.monetized_value',
                'lcm.classification',
                'lcm.is_taxable',
                'lcm.is_contribution_bearing',
                'lcm.payroll_month',
                'lcm.payroll_year',
                'lcm.payroll_cutoff',
                'lcm.payroll_run_key',
                'lcm.status',
                'lcm.source',
                'lcm.reversal_of_id',
                'lcm.created_at',
            ])
            ->map(static function (object $row): array {
                $name = trim((string) ($row->lname ?? '').', '.(string) ($row->fname ?? '').' '.(string) ($row->mname ?? ''));
                $name = trim($name, ' ,');

                return [
                    'id' => (int) $row->id,
                    'employee_id' => (int) $row->employee_id,
                    'employee_no' => (string) ($row->employee_no ?? $row->employee_id),
                    'employee_name' => $name,
                    'credit_year' => (int) $row->credit_year,
                    'cutoff_date' => (string) $row->cutoff_date,
                    'bucket' => strtoupper((string) $row->bucket),
                    'available_units' => (float) $row->available_units,
                    'monetized_units' => (float) $row->monetized_units,
                    'daily_salary' => (float) $row->daily_salary,
                    'monetized_value' => (float) $row->monetized_value,
                    'classification' => $row->classification === null ? null : (int) $row->classification,
                    'classification_label' => LeaveMonetizationClassification::label($row->classification === null ? null : (int) $row->classification),
                    'is_taxable' => (bool) $row->is_taxable,
                    'is_contribution_bearing' => (bool) $row->is_contribution_bearing,
                    'payroll_month' => $row->payroll_month === null ? null : (int) $row->payroll_month,
                    'payroll_year' => $row->payroll_year === null ? null : (int) $row->payroll_year,
                    'payroll_cutoff' => $row->payroll_cutoff === null ? null : (int) $row->payroll_cutoff,
                    'payroll_run_key' => $row->payroll_run_key,
                    'status' => (string) $row->status,
                    'source' => (string) $row->source,
                    'reversal_of_id' => $row->reversal_of_id === null ? null : (int) $row->reversal_of_id,
                    'created_at' => $row->created_at,
                ];
            })
            ->values();

        $eventIds = $rows->pluck('id')->map(fn (int $id): int => $id)->values();
        $reversedEventIds = LeaveCreditMonetization::query()
            ->whereIn('reversal_of_id', $eventIds)
            ->pluck('reversal_of_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $linkedPayrollStates = Schema::hasColumn('payrelease', 'leave_credit_monetization_id')
            ? \DB::table('payrelease')
                ->whereIn('leave_credit_monetization_id', $eventIds)
                ->get(['leave_credit_monetization_id', 'payrel'])
                ->groupBy('leave_credit_monetization_id')
            : collect();
        $canReverse = auth()->user()?->can('adjust leave credits') ?? false;

        $rows = $rows->map(function (array $row) use ($reversedEventIds, $linkedPayrollStates, $canReverse): array {
            $eventId = (int) $row['id'];
            $states = $linkedPayrollStates->get($eventId, collect());
            $hasFinalizedPayroll = $states->contains(fn (object $state): bool => (int) ($state->payrel ?? 0) === 1);
            $hasDraftPayroll = $states->isNotEmpty() && ! $hasFinalizedPayroll;
            $hasReversal = in_array($eventId, $reversedEventIds, true);

            $row['can_reverse'] = $canReverse
                && $row['status'] === 'active'
                && ! $hasReversal
                && ! $hasFinalizedPayroll
                && ! $hasDraftPayroll;
            $row['reversal_blocked_reason'] = $hasReversal
                ? 'Already reversed'
                : ($hasFinalizedPayroll
                    ? 'Released payroll is immutable'
                    : ($hasDraftPayroll ? 'Delete or regenerate the draft payroll first' : null));

            return $row;
        })->values();

        return response()->json(['data' => $rows]);
    }

    public function reverse(Request $request, LeaveCreditMonetization $event): JsonResponse
    {
        abort_unless(auth()->user()?->can('adjust leave credits'), 403);

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        try {
            $reversal = $this->monetization->reverse(
                (int) $event->id,
                (int) $request->user()->getAuthIdentifier(),
                $data['reason'],
            );

            return response()->json([
                'message' => 'Leave-credit monetization reversed successfully.',
                'data' => [
                    'reversal_id' => (int) $reversal->id,
                    'reversal_of_id' => (int) $reversal->reversal_of_id,
                ],
            ], 201);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to reverse the leave-credit monetization. Refresh the history and try again.',
            ], 500);
        }
    }
}
