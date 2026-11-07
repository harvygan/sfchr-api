<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\DeductionModel;
use App\Models\EmployeeModel;
use App\Models\EmLoanModel;
use App\Models\EmLoanScheduleModel;
use App\Services\BackOfficeNotificationService;
use App\Services\System\ActivityLogger;
use App\Support\OrganizationFilterOptions;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanController extends Controller
{
    private const MODULE_KEY = 'loan';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
        $this->middleware('permission:transaction company loans')->only([
            'index',
        ]);

        $this->middleware('permission:transother loan')->only([
            'load',
            'deductions',
            'employees',
        ]);

        $this->middleware('permission:transother loan add')->only([
            'store',
        ]);

        $this->middleware('permission:transother loan upd')->only([
            'get',
            'update',
            'loandeducsched',
            'loandeducschedSave',
            'loandeducschedDel',
            'loandeducschedDelRow',
        ]);

        $this->middleware('permission:transother loan del')->only([
            'delete',
        ]);
    }

    public function index()
    {
        $user = Auth::user();
        $notificationState = app(BackOfficeNotificationService::class)->state($user);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed Company Loans page.'
        );

        return view('pages.transaction.loan', [
            ...OrganizationFilterOptions::viewData(),
            'canViewCompanyLoans' => $user?->can('transaction company loans') ?? false,
            'isEmployeeApproval' => false,
            'companyLoanRoutePrefix' => 'transaction.company_loans',
            'canApproveCompanyLoan' => $user?->can('transaction company loan approve') ?? false,
            'canRejectCompanyLoan' => $user?->can('transaction company loan reject') ?? false,
            'canApproveCompanyLoanAdditionalDeduction' => $user?->can('transaction company loan additional deduction approve') ?? false,
            'canRejectCompanyLoanAdditionalDeduction' => $user?->can('transaction company loan additional deduction reject') ?? false,
            'additionalCompanyLoanDeductionHasUnread' => (bool) ($notificationState['categories'][BackOfficeNotificationService::CATEGORY_COMPANY_LOAN_ADDITIONAL]['has_unread'] ?? false),
            'defaultStartMonth' => now()->format('Y-m'),
        ]);
    }

    public function deductions(): JsonResponse
    {
        $list = DeductionModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'deduction_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = EmLoanModel::query()
            ->from('emloan as el')
            ->join('employee as em', 'em.id', '=', 'el.employee')
            ->select([
                'el.id as lid',
                'el.employee as employee_id',
                'em.ecode as em_id',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, '')) as name"),
                'el.accntno as account_no',
                'el.loanamt as amount',
                'el.nomnth as no_months',
                'el.smnth as raw_start_month',
                'el.emnth as raw_end_month',
                'el.deduction as deduction_id',
                'el.loanstatus as status',
                'el.lperiod as period',
                'el.ldate as loan_date',
                DB::raw("(
                    el.nomnth - (
                        SELECT COUNT(DISTINCT CONCAT(pr.lyr, '-', LPAD(pr.lmnth, 2, '0')))
                        FROM payrelease pr
                        WHERE pr.emid = el.employee
                          AND pr.lnid = el.id
                    )
                ) as rem_months"),
            ])
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname');

        if (!empty($validated['date_from'])) {
            $query->whereDate('el.ldate', '>=', $validated['date_from']);
        }

        if (!empty($validated['date_to'])) {
            $query->whereDate('el.ldate', '<=', $validated['date_to']);
        }

        if (!empty($validated['deduction_id'])) {
            $query->where('el.deduction', (int) $validated['deduction_id']);
        }

        $rows = $query->get();
        $scheduleSummaries = $this->buildLoanScheduleSummaries($rows->pluck('lid')->all());

        $list = $rows->map(function ($row) use ($scheduleSummaries) {
            $summary = $scheduleSummaries[(int) $row->lid] ?? null;

            return [
                'lid' => (int) $row->lid,
                'employee_id' => (int) $row->employee_id,
                'em_id' => $row->em_id,
                'name' => trim($row->name),
                'account_no' => $row->account_no,
                'amount' => (float) $row->amount,
                'no_months' => (int) $row->no_months,
                'start_month' => $summary['start_month'] ?? $this->normalizeMonthValue($row->raw_start_month),
                'end_month' => $summary['end_month'] ?? $this->normalizeMonthValue($row->raw_end_month),
                'rem_months' => (int) $row->rem_months,
                'deduction_id' => (int) $row->deduction_id,
                'status' => (int) $row->status,
                'period' => $row->period !== null ? (int) $row->period : null,
                'loan_date' => $row->loan_date,
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function get(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $data = EmLoanModel::query()
            ->from('emloan as el')
            ->join('employee as em', 'el.employee', '=', 'em.id')
            ->select([
                'el.id as lid',
                'el.deduction as deduction_id',
                'em.id as em_id',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, '')) as name"),
                'el.accntno as account_no',
                'el.loanamt as amount',
                'el.nomnth as no_months',
                'el.loanstatus as status',
                'el.ldate as loan_date',
                DB::raw("(
                    el.nomnth - (
                        SELECT COUNT(DISTINCT CONCAT(pr.lyr, '-', LPAD(pr.lmnth, 2, '0')))
                        FROM payrelease pr
                        WHERE pr.emid = el.employee
                          AND pr.lnid = el.id
                    )
                ) as rem_months"),
            ])
            ->where('el.id', (int) $validated['id'])
            ->first();

        return response()->json([
            'status' => true,
            'data' => $data ? [[
                'lid' => (int) $data->lid,
                'deduction_id' => (int) $data->deduction_id,
                'em_id' => (int) $data->em_id,
                'name' => trim($data->name),
                'account_no' => $data->account_no,
                'amount' => (float) $data->amount,
                'no_months' => (int) $data->no_months,
                'rem_months' => (int) $data->rem_months,
                'status' => (int) $data->status,
                'loan_date' => $data->loan_date,
            ]] : [],
        ]);
    }

    public function employees(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $q = trim((string) ($validated['q'] ?? ''));

        $query = DB::table('employee as em')
            ->leftJoin('combranch as b', 'b.id', '=', 'em.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'em.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'em.empos')
            ->select([
                'em.id',
                'em.ecode as emp_id_no',
                DB::raw("TRIM(CONCAT(COALESCE(em.lname,''), ', ', COALESCE(em.fname,''), IFNULL(CONCAT(' ', em.mname), ''))) as name"),
                'em.branch as branch_id',
                'em.dept as department_id',
                'b.name as branch',
                'd.name as department',
                DB::raw("COALESCE(p.title, em.designation, '') as designation"),
            ])
            ->orderBy('em.lname')
            ->orderBy('em.fname')
            ->orderBy('em.mname');

        if (!empty($validated['branch_id'])) {
            $query->where('em.branch', (int) $validated['branch_id']);
        }

        if (!empty($validated['department_id'])) {
            $query->where('em.dept', (int) $validated['department_id']);
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('em.ecode', 'like', "%{$q}%")
                    ->orWhere('em.lname', 'like', "%{$q}%")
                    ->orWhere('em.fname', 'like', "%{$q}%")
                    ->orWhere('em.mname', 'like', "%{$q}%");
            });
        }

        $list = $query->limit(500)->get()->map(function ($row) {
            return [
                'id' => (int) $row->id,
                'emp_id_no' => $row->emp_id_no,
                'name' => trim((string) $row->name),
                'branch_id' => $row->branch_id ? (int) $row->branch_id : null,
                'branch' => $row->branch ?? '',
                'department_id' => $row->department_id ? (int) $row->department_id : null,
                'department' => $row->department ?? '',
                'designation' => $row->designation ?? '',
            ];
        });

        return response()->json([
            'status' => true,
            'data' => [
                'list' => $list,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_no' => ['nullable', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'emp_id' => ['required', 'integer', 'exists:employee,id'],
            'loan_date' => ['required', 'date'],
            'no_months' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:1,2'],
        ]);

        $loan = null;

        DB::transaction(function () use (&$loan, $validated) {
            $loan = EmLoanModel::create([
                'accntno' => $validated['account_no'] ?? null,
                'loanamt' => $validated['amount'],
                'deduction' => (int) $validated['deduction_id'],
                'employee' => (int) $validated['emp_id'],
                'ldate' => Carbon::parse($validated['loan_date'])->format('Y-m-d'),
                'nomnth' => (int) $validated['no_months'],
                'loanstatus' => (int) $validated['status'],
            ]);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created employee loan: id=%d; employee=[%s]; deduction=[%s]; account_no=%s; amount=%s; no_months=%d; loan_date=%s; status=%s.',
                    (int) $loan->id,
                    $this->employeeAuditLabel((int) $loan->employee),
                    $this->deductionAuditLabel((int) $loan->deduction),
                    $this->scalarAuditValue($loan->accntno),
                    $this->decimalAuditValue($loan->loanamt),
                    (int) $loan->nomnth,
                    (string) $loan->ldate,
                    $this->scalarAuditValue($loan->loanstatus)
                ),
                employeeId: (int) $loan->employee
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Loan added successfully',
            'data' => [
                'id' => $loan->id,
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:emloan,id'],
            'account_no' => ['nullable', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'min:0'],
            'deduction_id' => ['required', 'integer', 'exists:deduction,id'],
            'emp_id' => ['required', 'integer', 'exists:employee,id'],
            'loan_date' => ['required', 'date'],
            'no_months' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:1,2'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['id']);
        $old = $loan->getOriginal();

        DB::transaction(function () use ($loan, $validated, $old) {
            $loan->update([
                'accntno' => $validated['account_no'] ?? null,
                'loanamt' => $validated['amount'],
                'deduction' => (int) $validated['deduction_id'],
                'employee' => (int) $validated['emp_id'],
                'ldate' => Carbon::parse($validated['loan_date'])->format('Y-m-d'),
                'nomnth' => (int) $validated['no_months'],
                'loanstatus' => (int) $validated['status'],
            ]);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated employee loan: id=%d; employee: [%s] -> [%s]; deduction: [%s] -> [%s]; account_no: %s -> %s; amount: %s -> %s; no_months: %s -> %s; loan_date: %s -> %s; status: %s -> %s.',
                    (int) $loan->id,
                    $this->employeeAuditLabel(isset($old['employee']) ? (int) $old['employee'] : null),
                    $this->employeeAuditLabel((int) $loan->employee),
                    $this->deductionAuditLabel(isset($old['deduction']) ? (int) $old['deduction'] : null),
                    $this->deductionAuditLabel((int) $loan->deduction),
                    $this->scalarAuditValue($old['accntno'] ?? null),
                    $this->scalarAuditValue($loan->accntno),
                    $this->decimalAuditValue($old['loanamt'] ?? null),
                    $this->decimalAuditValue($loan->loanamt),
                    $this->scalarAuditValue($old['nomnth'] ?? null),
                    $this->scalarAuditValue($loan->nomnth),
                    $this->scalarAuditValue($old['ldate'] ?? null),
                    $this->scalarAuditValue($loan->ldate),
                    $this->scalarAuditValue($old['loanstatus'] ?? null),
                    $this->scalarAuditValue($loan->loanstatus)
                ),
                employeeId: (int) $loan->employee
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Loan updated successfully',
        ]);
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['id']);
        $snapshot = $loan->getAttributes();

        DB::transaction(function () use ($loan, $snapshot) {
            EmLoanScheduleModel::query()
                ->where('emloan', $loan->id)
                ->delete();

            $loan->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted employee loan: id=%d; employee=[%s]; deduction=[%s]; account_no=%s; amount=%s; no_months=%s; loan_date=%s; status=%s.',
                    (int) $snapshot['id'],
                    $this->employeeAuditLabel(isset($snapshot['employee']) ? (int) $snapshot['employee'] : null),
                    $this->deductionAuditLabel(isset($snapshot['deduction']) ? (int) $snapshot['deduction'] : null),
                    $this->scalarAuditValue($snapshot['accntno'] ?? null),
                    $this->decimalAuditValue($snapshot['loanamt'] ?? null),
                    $this->scalarAuditValue($snapshot['nomnth'] ?? null),
                    $this->scalarAuditValue($snapshot['ldate'] ?? null),
                    $this->scalarAuditValue($snapshot['loanstatus'] ?? null)
                ),
                employeeId: isset($snapshot['employee']) ? (int) $snapshot['employee'] : null
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Loan deleted successfully',
        ]);
    }

    public function loandeducsched(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $loan = EmLoanModel::query()
            ->from('emloan as el')
            ->join('employee as em', 'em.id', '=', 'el.employee')
            ->select([
                'el.id as lid',
                DB::raw("CONCAT(em.lname, ', ', em.fname, ' ', COALESCE(em.mname, '')) as name"),
                'el.accntno as account_no',
                'el.loanamt as amount',
                'el.nomnth as no_months',
                'el.amortization as monthly_amortization',
                'el.smnth as raw_start_month',
                'el.emnth as raw_end_month',
                'el.lperiod as lperiod',
            ])
            ->where('el.id', (int) $validated['loan_id'])
            ->first();

        $rawSchedule = EmLoanScheduleModel::query()
            ->from('emloansched as s')
            ->select([
                's.lmnth',
                's.lyr',
                's.lperiod',
                's.amortization',
            ])
            ->where('s.emloan', (int) $validated['loan_id'])
            ->orderBy('s.lyr')
            ->orderBy('s.lmnth')
            ->get();

        $scheduleSummary = $this->summarizeLoanScheduleRows($rawSchedule);
        $schedule = $scheduleSummary['schedule'];

        return response()->json([
            'status' => true,
            'data' => [
                'loan' => $loan ? [
                    'lid' => (int) $loan->lid,
                    'name' => trim($loan->name),
                    'account_no' => $loan->account_no,
                    'amount' => (float) $loan->amount,
                    'no_months' => $scheduleSummary['no_months'] ?? (int) $loan->no_months,
                    'monthly_amortization' => $loan->monthly_amortization !== null
                        ? (float) $loan->monthly_amortization
                        : ($scheduleSummary['monthly_amortization'] ?? null),
                    'start_month' => $scheduleSummary['start_month'] ?? $this->normalizeMonthValue($loan->raw_start_month),
                    'end_month' => $scheduleSummary['end_month'] ?? $this->normalizeMonthValue($loan->raw_end_month),
                    'lperiod' => $loan->lperiod !== null ? (int) $loan->lperiod : 3,
                    'coverage_type' => $scheduleSummary['coverage_type']
                        ?? ((int) ($loan->lperiod ?? 3) >= 4 && (int) ($loan->lperiod ?? 3) <= 7 ? 'weekly' : 'cutoff'),
                    'selected_periods' => $scheduleSummary['selected_periods']
                        ?? $this->legacyLoanSelectedPeriods((int) ($loan->lperiod ?? 3)),
                    'total_15' => $scheduleSummary['total_15'] ?? 0.0,
                    'total_30' => $scheduleSummary['total_30'] ?? 0.0,
                ] : null,
                'schedule' => $schedule,
            ],
        ]);
    }

    public function loandeducschedSave(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
            'coverage_type' => ['nullable', 'in:cutoff,weekly'],
            'selected_periods' => ['nullable', 'array'],
            'selected_periods.*' => ['integer', 'between:1,4'],
            'period' => ['nullable', 'integer', 'between:1,8'],
            'months' => ['required', 'integer', 'min:1'],
            'start_month' => ['required', 'date_format:Y-m'],
            'end_month' => ['nullable', 'date_format:Y-m'],
            'amortization' => ['required', 'numeric', 'min:0.01'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['loan_id']);
        $legacyPeriod = (int) ($validated['period'] ?? 3);
        $coverageType = $validated['coverage_type']
            ?? ($legacyPeriod >= 4 ? 'weekly' : 'cutoff');
        $selectionWasProvided = $request->exists('selected_periods');
        $selectedPeriods = array_values(array_unique(array_map(
            'intval',
            $validated['selected_periods'] ?? []
        )));
        sort($selectedPeriods);

        if ($selectedPeriods === []) {
            if ($selectionWasProvided) {
                throw ValidationException::withMessages([
                    'selected_periods' => 'Select at least one deduction period.',
                ]);
            }

            $selectedPeriods = $coverageType === 'weekly'
                ? [1, 2, 3, 4]
                : match ($legacyPeriod) {
                    1 => [1],
                    2 => [2],
                    default => [1, 2],
                };
        }

        $allowedPeriods = $coverageType === 'weekly' ? range(1, 4) : [1, 2];
        if (array_diff($selectedPeriods, $allowedPeriods) !== []) {
            throw ValidationException::withMessages([
                'selected_periods' => $coverageType === 'weekly'
                    ? 'Select valid weekly deduction periods.'
                    : 'Select the 15th and/or 30th Cut-off.',
            ]);
        }

        $storagePeriods = $coverageType === 'weekly'
            ? array_map(static fn (int $period): int => $period + 3, $selectedPeriods)
            : $selectedPeriods;
        $loanPeriod = $coverageType === 'weekly'
            ? $storagePeriods[0]
            : (count($selectedPeriods) === 2 ? 3 : $selectedPeriods[0]);
        $months = (int) $validated['months'];
        $amortization = round((float) $validated['amortization'], 2);
        $start = Carbon::createFromFormat('Y-m', $validated['start_month'])->startOfMonth();
        $end = $start->copy()->addMonths($months - 1)->startOfMonth();
        $totalCents = (int) round($amortization * 100);
        $baseCents = intdiv($totalCents, count($storagePeriods));
        $allocations = array_fill(0, count($storagePeriods), $baseCents);
        $allocations[count($allocations) - 1] += $totalCents - ($baseCents * count($storagePeriods));

        DB::transaction(function () use (
            $loan,
            $coverageType,
            $selectedPeriods,
            $storagePeriods,
            $loanPeriod,
            $months,
            $amortization,
            $allocations,
            $start,
            $end
        ) {
            EmLoanScheduleModel::query()
                ->where('emloan', $loan->id)
                ->delete();

            $loan->update([
                'nomnth' => $months,
                'smnth' => $start->format('Y-m'),
                'emnth' => $end->format('Y-m'),
                'lperiod' => $loanPeriod,
                'amortization' => $amortization,
            ]);

            for ($x = 0; $x < $months; $x++) {
                $monthDate = $start->copy()->addMonths($x);
                $month = (int) $monthDate->format('m');
                $year = (int) $monthDate->format('Y');

                foreach ($storagePeriods as $index => $storagePeriod) {
                    EmLoanScheduleModel::create([
                        'emloan' => $loan->id,
                        'lperiod' => $storagePeriod,
                        'lmnth' => $month,
                        'lyr' => $year,
                        'amortization' => $allocations[$index] / 100,
                    ]);
                }
            }

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated loan deduction schedule: loan_id=%d; employee=[%s]; deduction=[%s]; coverage=%s; periods=%s; months=%d; start_month=%s; end_month=%s; amortization=%s.',
                    (int) $loan->id,
                    $this->employeeAuditLabel((int) $loan->employee),
                    $this->deductionAuditLabel((int) $loan->deduction),
                    $coverageType,
                    implode(',', $selectedPeriods),
                    $months,
                    $start->format('Y-m'),
                    $end->format('Y-m'),
                    $this->decimalAuditValue($amortization)
                ),
                employeeId: (int) $loan->employee
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Schedule saved successfully.',
        ]);
    }

    public function loandeducschedDel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
        ]);

        $loan = EmLoanModel::findOrFail((int) $validated['loan_id']);

        DB::transaction(function () use ($validated, $loan) {
            EmLoanScheduleModel::query()
                ->where('emloan', (int) $validated['loan_id'])
                ->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted all loan deduction schedule rows: loan_id=%d; employee=[%s]; deduction=[%s].',
                    (int) $loan->id,
                    $this->employeeAuditLabel((int) $loan->employee),
                    $this->deductionAuditLabel((int) $loan->deduction)
                ),
                employeeId: (int) $loan->employee
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Schedule deleted successfully',
        ]);
    }

    public function loandeducschedDelRow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'loan_id' => ['required', 'integer', 'exists:emloan,id'],
            'month_label' => ['required', 'string'],
        ]);

        [$month, $year] = array_pad(explode('/', $validated['month_label']), 2, null);

        if (!$month || !$year) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid month selected.',
            ], 422);
        }

        $loan = EmLoanModel::findOrFail((int) $validated['loan_id']);

        DB::transaction(function () use ($validated, $month, $year, $loan) {
            EmLoanScheduleModel::query()
                ->where('emloan', (int) $validated['loan_id'])
                ->where('lmnth', (int) $month)
                ->where('lyr', (int) $year)
                ->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted loan deduction schedule row: loan_id=%d; employee=[%s]; deduction=[%s]; month=%02d/%04d.',
                    (int) $loan->id,
                    $this->employeeAuditLabel((int) $loan->employee),
                    $this->deductionAuditLabel((int) $loan->deduction),
                    (int) $month,
                    (int) $year
                ),
                employeeId: (int) $loan->employee
            );
        });

        return response()->json([
            'status' => true,
            'message' => 'Schedule row deleted successfully',
        ]);
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        $this->activityLogger->write(
            moduleKey: self::MODULE_KEY,
            actionKey: $actionKey,
            activity: $activity,
            employeeId: $employeeId
        );
    }

    private function employeeAuditLabel(?int $employeeId): string
    {
        if (!$employeeId) {
            return 'id=null, emp_id=null, name=Unknown';
        }

        $employee = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->find($employeeId);

        if (!$employee) {
            return 'id=' . $employeeId . ', emp_id=Unknown, name=Unknown';
        }

        return sprintf(
            'id=%d, emp_id=%s, name=%s',
            (int) $employee->id,
            $employee->ecode ?: 'Unknown',
            $this->employeeFullName(
                (string) $employee->lname,
                (string) $employee->fname,
                $employee->mname
            )
        );
    }

    private function deductionAuditLabel(?int $deductionId): string
    {
        if (!$deductionId) {
            return 'id=null, name=Unknown';
        }

        $deduction = DeductionModel::query()
            ->select('id', 'name')
            ->find($deductionId);

        if (!$deduction) {
            return 'id=' . $deductionId . ', name=Unknown';
        }

        return sprintf(
            'id=%d, name=%s',
            (int) $deduction->id,
            $deduction->name ?: 'Unknown'
        );
    }

    private function employeeFullName(string $lname, string $fname, ?string $mname): string
    {
        return trim(sprintf(
            '%s, %s %s',
            trim($lname),
            trim($fname),
            trim((string) $mname)
        ));
    }

    private function scalarAuditValue(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        $stringValue = trim((string) $value);

        return $stringValue === '' ? 'null' : $stringValue;
    }

    private function decimalAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function loanPeriodLabel(int $period): string
    {
        return match ($period) {
            1 => '15th only',
            2 => '30th only',
            3 => '15th and 30th',
            default => 'Unknown',
        };
    }

    private function normalizeMonthValue($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            return $value;
        }

        if (preg_match('/^\d{1,2}\/\d{4}$/', $value)) {
            [$month, $year] = explode('/', $value);
            return sprintf('%04d-%02d', (int) $year, (int) $month);
        }

        if (preg_match('/^\d{1,2}-\d{4}$/', $value)) {
            [$month, $year] = explode('-', $value);
            return sprintf('%04d-%02d', (int) $year, (int) $month);
        }

        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
            try {
                return Carbon::parse($value)->format('Y-m');
            } catch (\Throwable $e) {
                return null;
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function buildLoanScheduleSummaries(array $loanIds): array
    {
        $loanIds = collect($loanIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($loanIds->isEmpty()) {
            return [];
        }

        $rows = EmLoanScheduleModel::query()
            ->whereIn('emloan', $loanIds->all())
            ->orderBy('lyr')
            ->orderBy('lmnth')
            ->get([
                'emloan',
                'lmnth',
                'lyr',
                'lperiod',
                'amortization',
            ]);

        $summaries = [];

        foreach ($rows->groupBy('emloan') as $loanId => $loanRows) {
            $summaries[(int) $loanId] = $this->summarizeLoanScheduleRows($loanRows);
        }

        return $summaries;
    }

    private function summarizeLoanScheduleRows($rows): array
    {
        $rows = collect($rows);

        if ($rows->isEmpty()) {
            return [
                'schedule' => [],
                'total_15' => 0.0,
                'total_30' => 0.0,
                'start_month' => null,
                'end_month' => null,
                'no_months' => null,
                'monthly_amortization' => null,
                'coverage_type' => null,
                'selected_periods' => null,
            ];
        }

        $hasWeeklyRows = $rows->contains(fn ($row) => (int) $row->lperiod >= 4 && (int) $row->lperiod <= 7);
        $hasRegularRows = $rows->contains(fn ($row) => in_array((int) $row->lperiod, [1, 2], true));
        $hasLegacyRows = $rows->contains(fn ($row) => (int) $row->lperiod === 3);
        $coverageType = $hasWeeklyRows ? 'weekly' : 'cutoff';

        if ($hasWeeklyRows) {
            $selectedPeriods = $rows
                ->map(fn ($row) => (int) $row->lperiod - 3)
                ->filter(fn (int $period) => $period >= 1 && $period <= 4)
                ->unique()
                ->sort()
                ->values()
                ->all();
        } elseif ($hasRegularRows) {
            $selectedPeriods = $rows
                ->map(fn ($row) => (int) $row->lperiod)
                ->filter(fn (int $period) => in_array($period, [1, 2], true))
                ->unique()
                ->sort()
                ->values()
                ->all();
        } elseif ($hasLegacyRows) {
            // Legacy schedules stored one monthly row as lperiod=3. The old
            // payroll logic treats that amount as both regular cut-offs.
            $selectedPeriods = [1, 2];
        } else {
            $selectedPeriods = [];
        }

        $schedule = $rows
            ->groupBy(function ($row) {
                return sprintf('%04d-%02d', (int) $row->lyr, (int) $row->lmnth);
            })
            ->sortKeys()
            ->map(function ($monthRows, $monthKey) {
                $monthRows = collect($monthRows);
                $hasExplicitRows = $monthRows->contains(fn ($row) => in_array((int) $row->lperiod, [1, 2], true));
                $hasWeeklyRows = $monthRows->contains(fn ($row) => (int) $row->lperiod >= 4 && (int) $row->lperiod <= 7);
                $deductions = [];

                if (!$hasExplicitRows && !$hasWeeklyRows) {
                    $legacyMonthlyAmount = round((float) $monthRows
                        ->filter(fn ($row) => (int) $row->lperiod === 3)
                        ->sum(fn ($row) => (float) $row->amortization), 2);
                    $deduction15 = round($legacyMonthlyAmount / 2, 2);
                    $deductions[1] = $deduction15;
                    $deductions[2] = round($legacyMonthlyAmount - $deduction15, 2);
                } else {
                    foreach ($monthRows as $row) {
                        $storagePeriod = (int) $row->lperiod;
                        $displayPeriod = $storagePeriod >= 4 ? $storagePeriod - 3 : $storagePeriod;

                        if ($displayPeriod < 1 || $displayPeriod > 4 || $storagePeriod === 3) {
                            continue;
                        }

                        $deductions[$displayPeriod] = round(
                            (float) ($deductions[$displayPeriod] ?? 0) + (float) $row->amortization,
                            2
                        );
                    }
                }

                [$year, $month] = array_map('intval', explode('-', $monthKey));

                return [
                    'month' => sprintf('%02d/%04d', $month, $year),
                    'deductions' => $deductions,
                    'deduction_15' => (float) ($deductions[1] ?? 0),
                    'deduction_30' => (float) ($deductions[2] ?? 0),
                ];
            })
            ->values();

        $periodTotals = [];
        foreach ($schedule as $monthRow) {
            foreach (($monthRow['deductions'] ?? []) as $period => $amount) {
                $periodTotals[(int) $period] = round(
                    (float) ($periodTotals[(int) $period] ?? 0) + (float) $amount,
                    2
                );
            }
        }

        return [
            'schedule' => $schedule->all(),
            'total_15' => round((float) $schedule->sum('deduction_15'), 2),
            'total_30' => round((float) $schedule->sum('deduction_30'), 2),
            'start_month' => $rows
                ->sortBy(fn ($row) => sprintf('%04d-%02d', (int) $row->lyr, (int) $row->lmnth))
                ->map(fn ($row) => sprintf('%04d-%02d', (int) $row->lyr, (int) $row->lmnth))
                ->first(),
            'end_month' => $rows
                ->sortBy(fn ($row) => sprintf('%04d-%02d', (int) $row->lyr, (int) $row->lmnth))
                ->map(fn ($row) => sprintf('%04d-%02d', (int) $row->lyr, (int) $row->lmnth))
                ->last(),
            'no_months' => $schedule->count(),
            'monthly_amortization' => $schedule->isNotEmpty()
                ? round((float) array_sum($schedule->first()['deductions'] ?? []), 2)
                : null,
            'coverage_type' => $coverageType,
            'selected_periods' => $selectedPeriods,
            'period_totals' => $periodTotals,
        ];
    }

    private function legacyLoanSelectedPeriods(int $period): array
    {
        if ($period >= 4 && $period <= 7) {
            return [1, 2, 3, 4];
        }

        return match ($period) {
            1 => [1],
            2 => [2],
            default => [1, 2],
        };
    }
}
