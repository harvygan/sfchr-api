<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Exceptions\ReleasedPayrollLockedException;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Payroll\PayrollReleaseGuard;
use App\Services\Payroll\PayrollProtectedDeductionFinalizationService;
use App\Services\System\ActivityLogger;
use App\Support\Payroll\AccountFilterScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollSheetController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PayrollReleaseGuard $releaseGuard,
        private readonly PayrollProtectedDeductionFinalizationService $protectedDeductionFinalizer,
    ) {
        $this->middleware('permission:view payroll sheet')
            ->only([
                'index',
                'load',
                'print',
            ]);

        $this->middleware('permission:update payroll sheet hold')
            ->only([
                'toggleHold',
            ]);

        $this->middleware('permission:release payroll sheet')
            ->only([
                'release',
                'releaseAll',
                'unreleaseAll',
            ]);

        $this->middleware('permission:download payroll sheet')
            ->only([
                'download',
            ]);
    }

    public function index()
    {
        $branches = ComBranch::query()
            ->select('id', 'name', 'account_filter_enabled')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $periods = $this->regularCutoffOptions();
        $accountGroups = AccountFilterScope::activeAccounts();

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed payroll sheet page.'
        );

        return view('pages.transaction.payroll.payroll_sheet', compact('branches', 'departments', 'periods', 'accountGroups'));
    }

    public function load(Request $request)
    {
        try {
            $filters = $this->validatedFilters($request);
            $payload = $this->buildPayload($filters, true);

            return response()->json([
                'status' => true,
                'data' => $payload,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first() ?: 'Please check the payroll sheet filters.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            logger()->error('Payroll sheet load failed', [
                'message' => $e->getMessage(),
                'request' => $request->all(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to load payroll sheet.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function toggleHold(Request $request)
    {
        $coverageType = $request->input('payroll_coverage_type', 'cutoff');
        $allowedPeriods = $coverageType === 'weekly'
            ? [1, 2, 3, 4, 5]
            : array_keys($this->regularCutoffOptions());

        $rules = [
            'employee_id' => ['required', 'integer'],
            'branch' => ['nullable', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'integer', Rule::in($allowedPeriods)],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'on_hold' => ['required', 'integer', 'in:0,1'],
            'account_group' => ['nullable', 'string', 'max:20', Rule::exists('account_groups', 'code')->where(fn ($query) => $query->where('is_active', true))],
        ];

        if (in_array($coverageType, ['weekly', 'custom'], true)) {
            $rules['base_date_from'] = ['required', 'date'];
            $rules['base_date_to'] = ['required', 'date', 'after_or_equal:base_date_from'];
        } else {
            $rules['base_date_from'] = ['nullable', 'date'];
            $rules['base_date_to'] = ['nullable', 'date', 'after_or_equal:base_date_from'];
        }

        $validated = $request->validate($rules);

        $employeeId = (int) $validated['employee_id'];
        $month = (int) $validated['month'];
        $year = (int) $validated['year'];
        $cutoff = (int) $validated['cutoff'];
        $onHold = (int) $validated['on_hold'];
        $coverageFilters = [
            'payroll_coverage_type' => $validated['payroll_coverage_type'] ?? 'cutoff',
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
        ];
        $accountGroup = AccountFilterScope::normalize(
            ! empty($validated['branch']) ? (int) $validated['branch'] : null,
            $validated['account_group'] ?? null
        );

        if ($accountGroup !== null && ! DB::table('employee')
            ->where('id', $employeeId)
            ->where('account_group', $accountGroup)
            ->exists()) {
            return response()->json([
                'status' => false,
                'message' => 'The selected employee does not match the selected Account filter.',
            ], 422);
        }

        try {
            $previousOnHold = DB::transaction(function () use ($employeeId, $month, $year, $cutoff, $onHold, $coverageFilters) {
                $scope = DB::table('payrelease')
                    ->where('emid', $employeeId)
                    ->where('lmnth', $month)
                    ->where('lyr', $year)
                    ->where('payprd', $cutoff);

                $this->applyCoverageScope($scope, $coverageFilters);
                $rows = $scope->lockForUpdate()->get(['onhold', 'payrel']);

                $this->releaseGuard->assertDraft(
                    $rows->map(fn ($row) => (object) ['emid' => $employeeId, 'payrel' => $row->payrel]),
                    'change the hold status of'
                );

                $previousOnHold = $rows->first()?->onhold;
                $update = DB::table('payrelease')
                    ->where('emid', $employeeId)
                    ->where('lmnth', $month)
                    ->where('lyr', $year)
                    ->where('payprd', $cutoff);

                $this->applyCoverageScope($update, $coverageFilters);
                $update->update(['onhold' => $onHold]);

                if (Schema::hasTable('emsalary') && Schema::hasColumn('emsalary', 'ohs')) {
                    DB::table('emsalary')
                        ->where('emid', $employeeId)
                        ->update(['ohs' => $onHold]);
                }

                return $previousOnHold;
            });
        } catch (ReleasedPayrollLockedException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 409);
        }

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated payroll sheet hold status: employee=%s, month=%s, year=%d, cutoff=%s, on_hold=%s -> %s.',
                $this->employeeAuditLabel($employeeId),
                date('F', strtotime(sprintf('%04d-%02d-01', $year, $month))),
                $year,
                $this->cutoffLabel($cutoff, $coverageType),
                $this->holdLabel($previousOnHold),
                $this->holdLabel($onHold)
            ),
            employeeId: $employeeId
        );

        return response()->json([
            'status' => true,
            'message' => 'Payroll hold status updated successfully.',
        ]);
    }

    public function release(Request $request)
    {
        $releaseInput = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employee,id'],
        ]);
        $filters = $this->validatedFilters($request);
        $employeeId = (int) $releaseInput['employee_id'];

        $employee = DB::table('employee as e')
            ->leftJoin('emsalary as s', 's.emid', '=', 'e.id')
            ->where('e.id', $employeeId)
            ->where('e.emrem', 1)
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']))
            ->when($filters['account_group'], fn ($q) => $q->where('e.account_group', $filters['account_group']))
            ->first([
                'e.id',
                'e.lname',
                'e.fname',
                'e.mname',
                DB::raw('COALESCE(s.ohs, 0) as on_hold'),
            ]);

        if (!$employee) {
            return response()->json([
                'status' => false,
                'message' => 'The selected employee is inactive or does not match the payroll filters.',
            ], 422);
        }

        if ((int) $employee->on_hold === 1) {
            return response()->json([
                'status' => false,
                'message' => 'This employee is on hold. Remove the hold before releasing payroll.',
            ], 409);
        }

        try {
            $this->releaseGuard->assertNoStaleLeaveCreditImpacts($employeeId, $filters);
            $result = $this->protectedDeductionFinalizer->releaseEmployeeScope($employeeId, $filters);
        } catch (\Throwable $exception) {
            Log::error('Payroll employee release failed.', [
                'employee_id' => $employeeId,
                'filters' => $filters,
                'exception' => $exception,
            ]);

            return response()->json(['status' => false, 'message' => $this->payrollActionFailureMessage($exception)], 409);
        }

        if ($result['already_released']) {
            return response()->json([
                'status' => true,
                'message' => sprintf('Payroll for %s was already released.', $this->formatEmployeeName($employee->lname, $employee->fname, $employee->mname)),
            ]);
        }

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Released employee payroll: employee=%s, %s, matched_rows=%d, released_rows=%d.',
                $this->formatEmployeeName($employee->lname, $employee->fname, $employee->mname),
                $this->formatFilterAudit($filters),
                $result['row_count'],
                $result['row_count']
            ),
            employeeId: $employeeId
        );

        return response()->json([
            'status' => true,
            'message' => sprintf(
                'Payroll for %s released successfully.',
                $this->formatEmployeeName($employee->lname, $employee->fname, $employee->mname)
            ),
        ]);
    }

    public function releaseAll(Request $request)
    {
        $filters = $this->validatedFilters($request);

        if ((int) $filters['on_hold'] === 1) {
            return response()->json([
                'status' => false,
                'message' => 'On-hold payroll cannot be released. Switch off the On Hold filter first.',
            ], 409);
        }

        $scopeRows = DB::table('payrelease as pr')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['cutoff'])
            ->where('pr.onhold', 0);
        $this->applyCoverageScope($scopeRows, $filters, 'pr');
        $generatedEmployeeIds = $scopeRows->distinct()->pluck('pr.emid')->map(fn ($id) => (int) $id)->all();

        $employeeIds = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->whereIn('e.id', $generatedEmployeeIds)
            ->where('e.emrem', 1)
            ->where('s.ohs', 0)
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']))
            ->when($filters['account_group'], fn ($q) => $q->where('e.account_group', $filters['account_group']))
            ->pluck('e.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($employeeIds)) {
            return response()->json([
                'status' => false,
                'message' => 'No eligible non-held employees match the selected payroll filters.',
            ], 422);
        }

        $outcomes = [];
        $releasedEmployeeCount = 0;
        $releasedRowCount = 0;
        $failedEmployeeCount = 0;
        foreach ($employeeIds as $employeeId) {
            try {
                $this->releaseGuard->assertNoStaleLeaveCreditImpacts($employeeId, $filters);
                $result = $this->protectedDeductionFinalizer->releaseEmployeeScope($employeeId, $filters);
                $outcomes[] = [
                    'employee_id' => $employeeId,
                    'status' => $result['already_released'] ? 'already_released' : 'released',
                    'message' => $result['already_released'] ? 'Payroll was already released.' : 'Payroll released successfully.',
                ];
                if (! $result['already_released']) {
                    $releasedEmployeeCount++;
                    $releasedRowCount += $result['row_count'];
                }
            } catch (\Throwable $exception) {
                Log::error('Payroll release-all employee failed.', [
                    'employee_id' => $employeeId,
                    'filters' => $filters,
                    'exception' => $exception,
                ]);

                $failedEmployeeCount++;
                $outcomes[] = ['employee_id' => $employeeId, 'status' => 'failed', 'message' => $this->payrollActionFailureMessage($exception)];
            }
        }

        if ($releasedEmployeeCount > 0) {
            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Released payroll per employee: %s, employees=%d, rows=%d, failed=%d.',
                    $this->formatFilterAudit($filters),
                    $releasedEmployeeCount,
                    $releasedRowCount,
                    $failedEmployeeCount
                )
            );
        }

        return response()->json([
            'status' => $failedEmployeeCount === 0,
            'message' => sprintf('Released payroll for %d employee(s), %d row(s); %d employee(s) failed.', $releasedEmployeeCount, $releasedRowCount, $failedEmployeeCount),
            'employees' => $outcomes,
        ]);
    }

    public function unreleaseAll(Request $request)
    {
        $filters = $this->validatedFilters($request);

        $releasedScope = DB::table('payrelease as pr')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['cutoff'])
            ->where('pr.onhold', $filters['on_hold'])
            ->where('pr.payrel', 1);
        $this->applyCoverageScope($releasedScope, $filters, 'pr');
        $releasedEmployeeIds = $releasedScope->distinct()->pluck('pr.emid')->map(fn ($id) => (int) $id)->all();

        $employeeIds = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->whereIn('e.id', $releasedEmployeeIds)
            ->where('e.emrem', 1)
            ->where('s.ohs', $filters['on_hold'])
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']))
            ->when($filters['account_group'], fn ($q) => $q->where('e.account_group', $filters['account_group']))
            ->pluck('e.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($employeeIds)) {
            return response()->json([
                'status' => false,
                'message' => 'No employees match the selected payroll filters.',
            ], 422);
        }

        $outcomes = [];
        $unreleasedEmployeeCount = 0;
        $unreleasedRowCount = 0;
        $failedEmployeeCount = 0;
        foreach ($employeeIds as $employeeId) {
            try {
                $rowCount = $this->protectedDeductionFinalizer->unreleaseEmployeeScope($employeeId, $filters);
                $outcomes[] = [
                    'employee_id' => $employeeId,
                    'status' => $rowCount > 0 ? 'unreleased' : 'unchanged',
                    'message' => $rowCount > 0 ? 'Payroll was unreleased.' : 'No released payroll remains under this scope.',
                ];
                if ($rowCount > 0) {
                    $unreleasedEmployeeCount++;
                    $unreleasedRowCount += $rowCount;
                }
            } catch (\Throwable $exception) {
                $failedEmployeeCount++;
                $outcomes[] = ['employee_id' => $employeeId, 'status' => 'failed', 'message' => $this->payrollActionFailureMessage($exception)];
            }
        }

        if ($unreleasedRowCount === 0 && $failedEmployeeCount === 0) {
            return response()->json([
                'status' => true,
                'message' => 'No released payroll remains under the selected filters.',
            ]);
        }

        if ($unreleasedRowCount > 0) {
            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Unreleased payroll with audited deduction reversals: %s, employees=%d, rows=%d, failed=%d.',
                    $this->formatFilterAudit($filters),
                    $unreleasedEmployeeCount,
                    $unreleasedRowCount,
                    $failedEmployeeCount
                )
            );
        }

        return response()->json([
            'status' => $failedEmployeeCount === 0,
            'message' => sprintf(
                'Unreleased payroll for %d employee(s) (%d payroll rows); %d employee(s) could not be unreleased.',
                $unreleasedEmployeeCount,
                $unreleasedRowCount,
                $failedEmployeeCount
            ),
            'employees' => $outcomes,
        ]);
    }

    public function print(Request $request)
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($filters, true);

        $this->logActivity(
            actionKey: 'print',
            activity: sprintf(
                'Printed payroll sheet: %s.',
                $this->formatFilterAudit($filters)
            )
        );

        return view('pages.transaction.payroll.payroll_sheet_print', $payload + [
                'download_mode' => false,
                'auto_print' => true,
            ]);
    }

    public function download(Request $request, string $type)
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($filters, true);
        $safeType = strtolower($type);

        if (!in_array($safeType, ['csv', 'xls', 'word', 'doc', 'pdf'], true)) {
            abort(404);
        }

        $this->logActivity(
            actionKey: 'download',
            activity: sprintf(
                'Downloaded payroll sheet: format=%s, %s.',
                $safeType,
                $this->formatFilterAudit($filters)
            )
        );

        return match ($safeType) {
            'csv' => $this->downloadCsv($payload),
            'xls' => $this->downloadHtmlTable(
                $payload,
                'application/vnd.ms-excel',
                'payroll_sheet_' . $payload['file_stub'] . '.xls'
            ),
            'word', 'doc' => $this->downloadHtmlTable(
                $payload,
                'application/msword',
                'payroll_sheet_' . $payload['file_stub'] . '.doc'
            ),
            'pdf' => $this->downloadPdf($payload),
        };
    }

    private function buildPayload(array $filters, bool $syncNet = false): array
    {
        $branchName = $filters['branch_id']
            ? (ComBranch::query()->where('id', $filters['branch_id'])->value('name') ?? 'Unknown Branch')
            : 'All Branch';

        $departmentName = $filters['department_id']
            ? (DepartmentModel::query()->where('id', $filters['department_id'])->value('name') ?? 'Unknown Department')
            : 'All Department';

        $employeeRows = DB::table('employee as e')
            ->join('emsalary as s', 's.emid', '=', 'e.id')
            ->where('e.emrem', 1)
            ->where('s.ohs', $filters['on_hold'])
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']))
            ->when($filters['account_group'], fn ($q) => $q->where('e.account_group', $filters['account_group']))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->orderBy('e.mname')
            ->get([
                'e.id',
                'e.ecode',
                'e.bankacc',
                'e.lname',
                'e.fname',
                'e.mname',
                's.ohs',
            ]);

        $hasMonetizationLink = Schema::hasColumn('payrelease', 'leave_credit_monetization_id')
            && Schema::hasTable('leave_credit_monetizations');
        $specialBenefitTypeExpression = Schema::hasColumn('payrelease', 'payroll_run_key')
            ? "MAX(CASE WHEN pr.payroll_run_key LIKE 'other-benefits:bonus:%' THEN 'bonus' WHEN pr.payroll_run_key LIKE 'other-benefits:13th:%' THEN '13th' WHEN pr.payroll_run_key LIKE 'other-benefits:14th:%' THEN '14th' ELSE NULL END)"
            : null;
        $releaseRowsQuery = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['cutoff'])
            ->where('pr.onhold', $filters['on_hold'])
            ->where('e.emrem', 1)
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']))
            ->when($filters['account_group'], fn ($q) => $q->where('e.account_group', $filters['account_group']))
            ->groupBy('pr.emid', 'pr.paytype', 'pr.payid')
            ->orderBy('pr.paytype')
            ->orderBy('pr.payid')
            ->orderBy('pr.emid');

        if ($specialBenefitTypeExpression !== null) {
            // Keep the source run key in each group so normal salary and
            // separately generated benefit rows never collapse together.
            $releaseRowsQuery->groupBy('pr.payroll_run_key');
        }

        $this->applyCoverageScope($releaseRowsQuery, $filters, 'pr');
        if ($hasMonetizationLink) {
            $releaseRowsQuery->leftJoin('leave_credit_monetizations as lcm', 'lcm.id', '=', 'pr.leave_credit_monetization_id')
                ->groupBy('lcm.is_contribution_bearing');
        }
        $releaseColumns = [
                'pr.emid',
                'pr.paytype',
                'pr.payid',
                DB::raw('SUM(COALESCE(pr.eeamt,0)) as amount'),
            ];
        if ($specialBenefitTypeExpression !== null) {
            $releaseColumns[] = DB::raw($specialBenefitTypeExpression . ' as payroll_special_type');
        }
        if (Schema::hasColumn('payrelease', 'leave_credit_monetization_id')) {
            $releaseRowsQuery->groupBy('pr.leave_credit_monetization_id');
            $releaseColumns[] = 'pr.leave_credit_monetization_id';
        }
        if ($hasMonetizationLink) {
            $releaseColumns[] = 'lcm.is_contribution_bearing as monetization_contribution_bearing';
        }
        if (Schema::hasColumn('payrelease', 'government_loan_id')) {
            $releaseRowsQuery->groupBy('pr.government_loan_id');
            $releaseColumns[] = 'pr.government_loan_id';
        }
        $releaseRows = $releaseRowsQuery->get($releaseColumns);

        $releaseStatusQuery = DB::table('payrelease as pr')
            ->join('employee as e', 'e.id', '=', 'pr.emid')
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['cutoff'])
            ->where('pr.onhold', $filters['on_hold'])
            ->where('e.emrem', 1)
            ->when($filters['branch_id'], fn ($q) => $q->where('e.branch', $filters['branch_id']))
            ->when($filters['department_id'], fn ($q) => $q->where('e.dept', $filters['department_id']))
            ->when($filters['account_group'], fn ($q) => $q->where('e.account_group', $filters['account_group']))
            ->groupBy('pr.emid');

        $this->applyCoverageScope($releaseStatusQuery, $filters, 'pr');
        $releaseStatusByEmployee = $releaseStatusQuery
            ->get([
                'pr.emid',
                DB::raw('COUNT(*) as payroll_row_count'),
                DB::raw('SUM(CASE WHEN COALESCE(pr.payrel, 0) = 1 THEN 1 ELSE 0 END) as released_row_count'),
            ])
            ->keyBy('emid');

        $benefitMeta = $this->benefitMeta();
        $deductionMeta = $this->deductionMeta();
        $columns = $this->buildColumns($releaseRows, $benefitMeta, $deductionMeta);
        $rowsByEmployee = $releaseRows->groupBy('emid');

        $totals = [];
        foreach ($columns as $column) {
            $totals[$column['key']] = 0.0;
        }
        $totals['deduction_total'] = 0.0;
        $totals['total'] = 0.0;
        $releaseSummary = [
            'employee_count' => 0,
            'payroll_row_count' => 0,
            'released_employee_count' => 0,
            'released_row_count' => 0,
        ];

        $rows = [];
        foreach ($employeeRows as $index => $employee) {
            $employeeId = (int) $employee->id;
            $cells = [];
            $salaryTotal = 0.0;
            $benefitTotal = 0.0;
            $benefitSssTotal = 0.0;
            $deductionTotal = 0.0;
            $deductionSssTotal = 0.0;

            $employeeReleaseRows = $rowsByEmployee->get($employeeId, collect());
            $releaseStatus = $releaseStatusByEmployee->get($employeeId);
            $payrollRowCount = (int) ($releaseStatus->payroll_row_count ?? 0);
            $releasedRowCount = (int) ($releaseStatus->released_row_count ?? 0);

            if ((int) $employee->ohs === 1) {
                $releaseState = 'on_hold';
            } elseif ($payrollRowCount === 0) {
                $releaseState = 'no_payroll';
            } elseif ($releasedRowCount === $payrollRowCount) {
                $releaseState = 'released';
            } elseif ($releasedRowCount > 0) {
                $releaseState = 'partial';
            } else {
                $releaseState = 'draft';
                $releaseSummary['employee_count']++;
                $releaseSummary['payroll_row_count'] += $payrollRowCount;
            }

            if ($releasedRowCount > 0) {
                $releaseSummary['released_employee_count']++;
                $releaseSummary['released_row_count'] += $releasedRowCount;
            }

            foreach ($employeeReleaseRows as $releaseRow) {
                $payType = (int) $releaseRow->paytype;
                $payId = (int) $releaseRow->payid;
                $specialBenefitType = $this->normalizeSpecialBenefitType($releaseRow->payroll_special_type ?? null);
                $amount = round((float) $releaseRow->amount, 2);
                $key = $this->payrollColumnKey($payType, $payId, (int) ($releaseRow->government_loan_id ?? 0), (int) ($releaseRow->leave_credit_monetization_id ?? 0), $specialBenefitType);

                $cells[$key] = round(($cells[$key] ?? 0) + $amount, 2);

                if ($payType === 1) {
                    if ($specialBenefitType !== null) {
                        $benefitTotal += $amount;
                    } else {
                        $salaryTotal += $amount;
                    }
                } elseif (in_array($payType, [2, 3], true)) {
                    $benefitTotal += $amount;
                    if ((int) ($releaseRow->leave_credit_monetization_id ?? 0) > 0
                        ? (int) ($releaseRow->monetization_contribution_bearing ?? 0) === 1
                        : (($benefitMeta[$payId]['ssscon'] ?? 0) === 1)) {
                        $benefitSssTotal += $amount;
                    }
                } elseif (in_array($payType, [4, 5, 6, 7], true)) {
                    $deductionTotal += $amount;
                    if (($deductionMeta[$payId]['ssscon'] ?? 0) === 1) {
                        $deductionSssTotal += $amount;
                    }
                }
            }

            foreach ($columns as $column) {
                $cells[$column['key']] = round((float) ($cells[$column['key']] ?? 0), 2);
                $totals[$column['key']] = round(($totals[$column['key']] ?? 0) + $cells[$column['key']], 2);
            }

            $netTotal = round(($salaryTotal + $benefitTotal) - $deductionTotal, 2);
            $netSssBase = round(($salaryTotal + $benefitSssTotal) - $deductionSssTotal, 2);

            if ($syncNet && (int) $filters['cutoff'] === 2 && ($filters['payroll_coverage_type'] ?? 'cutoff') === 'cutoff' && Schema::hasTable('payreleasenet')) {
                $appDate = date('Y-m-d', strtotime(sprintf('%04d-%02d-01 +1 month', $filters['year'], $filters['month'])));

                DB::table('payreleasenet')->updateOrInsert(
                    [
                        'emid' => $employeeId,
                        'lmnth' => $filters['month'],
                        'lyr' => $filters['year'],
                        'payprd' => $filters['cutoff'],
                    ],
                    [
                        'lmnthapp' => (int) date('m', strtotime($appDate)),
                        'lyrapp' => (int) date('Y', strtotime($appDate)),
                        'netsal' => $netSssBase,
                    ]
                );
            }

            $totals['deduction_total'] = round($totals['deduction_total'] + $deductionTotal, 2);
            $totals['total'] = round($totals['total'] + $netTotal, 2);

            $rows[] = [
                'no' => $index + 1,
                'employee_id' => $employeeId,
                'employee_code' => $employee->ecode,
                'acct_no' => $employee->bankacc,
                'employee_name' => $this->formatEmployeeName($employee->lname, $employee->fname, $employee->mname),
                'hold' => (int) $employee->ohs,
                'release_state' => $releaseState,
                'can_release' => $releaseState === 'draft',
                'payroll_row_count' => $payrollRowCount,
                'cells' => $cells,
                'deduction_total' => round($deductionTotal, 2),
                'total' => $netTotal,
            ];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => $totals,
            'release_summary' => $releaseSummary,
            'month_label' => date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            'year' => $filters['year'],
            'cutoff' => $filters['cutoff'],
            'cutoff_label' => $this->cutoffLabel(
                $filters['cutoff'],
                $filters['payroll_coverage_type'] ?? 'cutoff'
            ),
            'coverage_type' => $filters['payroll_coverage_type'] ?? 'cutoff',
            'coverage_label' => $this->coverageLabel($filters['payroll_coverage_type'] ?? 'cutoff'),
            'range_from' => $filters['base_date_from'] ?? null,
            'range_to' => $filters['base_date_to'] ?? null,
            'branch_name' => $branchName,
            'department_name' => $departmentName,
            'on_hold' => $filters['on_hold'],
            'file_stub' => sprintf(
                '%04d_%02d_%s_%s_to_%s_cutoff_%d_hold_%d',
                $filters['year'],
                $filters['month'],
                $filters['payroll_coverage_type'] ?? 'cutoff',
                str_replace('-', '', $filters['base_date_from'] ?? 'all'),
                str_replace('-', '', $filters['base_date_to'] ?? 'all'),
                $filters['cutoff'],
                $filters['on_hold']
            ),
        ];
    }

    private function buildColumns($releaseRows, array $benefitMeta, array $deductionMeta): array
    {
        $columnMap = [];

        foreach ($releaseRows as $row) {
            $payType = (int) $row->paytype;
            $payId = (int) $row->payid;
            $specialBenefitType = $this->normalizeSpecialBenefitType($row->payroll_special_type ?? null);

            if ($payType === 1) {
                if ($specialBenefitType !== null) {
                    $key = 'special_' . $specialBenefitType;
                    $columnMap[$key] = [
                        'key' => $key,
                        'label' => $this->specialBenefitLabel($specialBenefitType),
                        'paytype' => 1,
                        'payid' => 0,
                        'special_type' => $specialBenefitType,
                    ];
                } else {
                    $columnMap['salary'] = [
                        'key' => 'salary',
                        'label' => 'Salary',
                        'paytype' => 1,
                        'payid' => 0,
                    ];
                }
                continue;
            }

            if (in_array($payType, [2, 3], true)) {
                $meta = $benefitMeta[$payId] ?? ['name' => 'Benefit ' . $payId];
                $monetizationId = (int) ($row->leave_credit_monetization_id ?? 0);
                $key = $this->payrollColumnKey($payType, $payId, 0, $monetizationId);
                $columnMap[$key] = [
                    'key' => $key,
                    'label' => $monetizationId > 0 ? 'Leave Monetization' : $meta['name'],
                    'paytype' => $payType,
                    'payid' => $payId,
                    'leave_credit_monetization_id' => $monetizationId,
                ];
            }

            if (in_array($payType, [4, 5, 6, 7], true)) {
                if ((int) ($row->government_loan_id ?? 0) > 0) {
                    $columnMap['government_loan'] = [
                        'key' => 'government_loan',
                        'label' => 'Government Loan',
                        'paytype' => 5,
                        'payid' => 0,
                    ];
                    continue;
                }
                $meta = $deductionMeta[$payId] ?? ['name' => 'Deduction ' . $payId];
                $key = 'p' . $payType . '_' . $payId;
                $columnMap[$key] = [
                    'key' => $key,
                    'label' => $meta['name'],
                    'paytype' => $payType,
                    'payid' => $payId,
                ];
            }
        }

        $columns = array_values($columnMap);
        usort($columns, function (array $a, array $b) {
            return [$a['paytype'], $a['payid'], $a['leave_credit_monetization_id'] ?? 0, $a['special_type'] ?? '']
                <=> [$b['paytype'], $b['payid'], $b['leave_credit_monetization_id'] ?? 0, $b['special_type'] ?? ''];
        });

        return $columns;
    }

    private function payrollColumnKey(int $payType, int $payId, int $governmentLoanId = 0, int $monetizationId = 0, ?string $specialBenefitType = null): string
    {
        if ($payType === 1) {
            return $specialBenefitType !== null ? 'special_' . $specialBenefitType : 'salary';
        }
        if ($governmentLoanId > 0) {
            return 'government_loan';
        }
        if ($monetizationId > 0) {
            return 'leave_monetization_'.$monetizationId;
        }

        return 'p'.$payType.'_'.$payId;
    }

    private function normalizeSpecialBenefitType(?string $type): ?string
    {
        $type = strtolower(trim((string) $type));

        return in_array($type, ['bonus', '13th', '14th'], true) ? $type : null;
    }

    private function specialBenefitLabel(string $type): string
    {
        return match ($type) {
            '13th' => '13th Month Pay',
            '14th' => '14th Month Pay',
            default => 'Bonus',
        };
    }

    private function benefitMeta(): array
    {
        if (!Schema::hasTable('benefit')) {
            return [];
        }

        return DB::table('benefit')
            ->select('id', 'name', 'ssscon')
            ->get()
            ->keyBy('id')
            ->map(fn ($row) => [
                'name' => $row->name,
                'ssscon' => (int) ($row->ssscon ?? 0),
            ])
            ->all();
    }

    private function deductionMeta(): array
    {
        if (!Schema::hasTable('deduction')) {
            return [];
        }

        return DB::table('deduction')
            ->select('id', 'name', 'ssscon')
            ->get()
            ->keyBy('id')
            ->map(fn ($row) => [
                'name' => $row->name,
                'ssscon' => (int) ($row->ssscon ?? 0),
            ])
            ->all();
    }

    private function validatedFilters(Request $request): array
    {
        $coverageType = $request->input('payroll_coverage_type', 'cutoff');
        $allowedPeriods = $coverageType === 'weekly'
            ? [1, 2, 3, 4, 5]
            : array_keys($this->regularCutoffOptions());

        $rules = [
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'account_group' => ['nullable', 'string', 'max:20', Rule::exists('account_groups', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => ['required', 'integer', Rule::in($allowedPeriods)],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'on_hold' => ['nullable', 'integer', 'in:0,1'],
        ];

        if (in_array($coverageType, ['weekly', 'custom'], true)) {
            $rules['base_date_from'] = ['required', 'date'];
            $rules['base_date_to'] = ['required', 'date', 'after_or_equal:base_date_from'];
        } else {
            $rules['base_date_from'] = ['nullable', 'date'];
            $rules['base_date_to'] = ['nullable', 'date', 'after_or_equal:base_date_from'];
        }

        $validated = $request->validate($rules);

        return [
            'branch_id' => !empty($validated['branch']) ? (int) $validated['branch'] : null,
            'department_id' => !empty($validated['department']) ? (int) $validated['department'] : null,
            'account_group' => AccountFilterScope::normalize(
                ! empty($validated['branch']) ? (int) $validated['branch'] : null,
                $validated['account_group'] ?? null
            ),
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'cutoff' => (int) $validated['cutoff'],
            'payroll_coverage_type' => $validated['payroll_coverage_type'] ?? 'cutoff',
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
            'on_hold' => isset($validated['on_hold']) ? (int) $validated['on_hold'] : 0,
        ];
    }

    private function applyCoverageScope($query, array $filters, string $alias = 'payrelease'): void
    {
        if (!Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return;
        }

        $coverageType = $filters['payroll_coverage_type'] ?? 'cutoff';

        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) use ($alias, $filters) {
                $scope->where(function ($regular) use ($alias) {
                    $regular->whereNull("{$alias}.payroll_coverage_type")
                        ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
                });

                // Keep payroll generated before coverage types were reduced
                // to Regular/Weekly visible when its selected date basis
                // matches the current filters. New Regular payroll continues
                // to use the cutoff scope above.
                if (
                    !empty($filters['base_date_from'])
                    && !empty($filters['base_date_to'])
                    && Schema::hasColumn('payrelease', 'payroll_coverage_from')
                    && Schema::hasColumn('payrelease', 'payroll_coverage_to')
                ) {
                    $scope->orWhere(function ($legacy) use ($alias, $filters) {
                        $legacy
                            ->where("{$alias}.payroll_coverage_type", 'custom')
                            ->where("{$alias}.payroll_coverage_from", $filters['base_date_from'])
                            ->where("{$alias}.payroll_coverage_to", $filters['base_date_to']);
                    });
                }
            });

            return;
        }

        $query->where("{$alias}.payroll_coverage_type", $coverageType);

        if (!empty($filters['base_date_from']) && Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
            $query->where("{$alias}.payroll_coverage_from", $filters['base_date_from']);
        }

        if (!empty($filters['base_date_to']) && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->where("{$alias}.payroll_coverage_to", $filters['base_date_to']);
        }
    }

    private function payrollActionFailureMessage(\Throwable $exception): string
    {
        return $exception instanceof \LogicException
            ? $exception->getMessage()
            : 'Payroll could not be updated; no partial protected-deduction changes were committed. Please review and retry.';
    }

    private function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Date Range',
            default => 'Regular Cut-Off',
        };
    }

    private function payPeriodOptions(): array
    {
        if (Schema::hasTable('payperiordrec')) {
            $titleColumn = Schema::hasColumn('payperiordrec', 'title') ? 'title' : null;
            if ($titleColumn) {
                $rows = DB::table('payperiordrec')
                    ->select('id', $titleColumn)
                    ->orderBy('id')
                    ->get();

                if ($rows->isNotEmpty()) {
                    return $rows->mapWithKeys(fn ($row) => [(int) $row->id => (string) $row->{$titleColumn}])->all();
                }
            }
        }

        return [
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            5 => 'Bonus',
            6 => '13th Month Pay',
            7 => '14th Month Pay',
        ];
    }

    private function regularCutoffOptions(): array
    {
        return [
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
        ];
    }

    private function formatEmployeeName(?string $lname, ?string $fname, ?string $mname): string
    {
        $middleInitial = $mname ? strtoupper(substr(trim($mname), 0, 1)) . '.' : '';

        return trim(
            strtoupper((string) $lname) . ', ' .
            ucfirst(strtolower((string) $fname)) .
            ($middleInitial ? ' ' . $middleInitial : '')
        );
    }

    private function cutoffLabel(int $cutoff, string $coverageType = 'cutoff'): string
    {
        if ($coverageType === 'weekly') {
            return match ($cutoff) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown Week',
            };
        }

        return $this->regularCutoffOptions()[$cutoff]
            ?? $this->payPeriodOptions()[$cutoff]
            ?? ('Period ' . $cutoff);
    }

    private function downloadCsv(array $payload)
    {
        $filename = 'payroll_sheet_' . $payload['file_stub'] . '.csv';

        return response()->streamDownload(function () use ($payload) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Payroll Sheet']);
            fputcsv($out, ['Branch', $payload['branch_name']]);
            fputcsv($out, ['Department', $payload['department_name']]);
            fputcsv($out, ['Month', $payload['month_label']]);
            fputcsv($out, ['Year', $payload['year']]);
            fputcsv($out, ['Cutoff', $payload['cutoff_label']]);
            fputcsv($out, ['Coverage Type', $payload['coverage_label']]);
            if (!empty($payload['range_from']) && !empty($payload['range_to'])) {
                fputcsv($out, ['Coverage Range', $payload['range_from'] . ' to ' . $payload['range_to']]);
            }
            fputcsv($out, ['On Hold', $payload['on_hold'] ? 'Yes' : 'No']);
            fputcsv($out, []);

            $header = ['No.', 'ID', 'Acct #', 'Name'];
            foreach ($payload['columns'] as $column) {
                $header[] = $column['label'];
            }
            $header[] = 'Total Deduction';
            $header[] = 'Total';
            fputcsv($out, $header);

            foreach ($payload['rows'] as $row) {
                $line = [
                    $row['no'],
                    $row['employee_code'],
                    $row['acct_no'],
                    $row['employee_name'],
                ];

                foreach ($payload['columns'] as $column) {
                    $line[] = number_format((float) ($row['cells'][$column['key']] ?? 0), 2, '.', '');
                }

                $line[] = number_format((float) ($row['deduction_total'] ?? 0), 2, '.', '');
                $line[] = number_format((float) ($row['total'] ?? 0), 2, '.', '');
                fputcsv($out, $line);
            }

            $grand = array_fill(0, count($payload['columns']) + 6, '');
            $grand[3] = 'TOTAL';
            foreach ($payload['columns'] as $index => $column) {
                $grand[4 + $index] = number_format((float) ($payload['totals'][$column['key']] ?? 0), 2, '.', '');
            }
            $grand[count($grand) - 2] = number_format((float) ($payload['totals']['deduction_total'] ?? 0), 2, '.', '');
            $grand[count($grand) - 1] = number_format((float) ($payload['totals']['total'] ?? 0), 2, '.', '');
            fputcsv($out, $grand);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadHtmlTable(array $payload, string $contentType, string $filename)
    {
        $html = view('pages.transaction.payroll.payroll_sheet_print', $payload + [
                'download_mode' => true,
                'auto_print' => false,
            ])->render();

        return response($html)
            ->header('Content-Type', $contentType . '; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    private function downloadPdf(array $payload)
    {
        $html = view('pages.transaction.payroll.payroll_sheet_print', $payload + [
                'download_mode' => true,
                'auto_print' => false,
            ])->render();

        if (class_exists('Dompdf\\Dompdf')) {
            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A3', 'landscape');
            $dompdf->render();

            return response($dompdf->output())
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="payroll_sheet_' . $payload['file_stub'] . '.pdf"');
        }

        return response($html)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="payroll_sheet_' . $payload['file_stub'] . '.pdf"');
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: 'payroll_sheet',
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable $e) {
            // keep silent to match project pattern
        }
    }

    private function formatFilterAudit(array $filters): string
    {
        $branchLabel = $filters['branch_id']
            ? sprintf(
                'id=%d, name=%s',
                $filters['branch_id'],
                ComBranch::query()->where('id', $filters['branch_id'])->value('name') ?? 'Unknown'
            )
            : 'All Branch';

        $departmentLabel = $filters['department_id']
            ? sprintf(
                'id=%d, name=%s',
                $filters['department_id'],
                DepartmentModel::query()->where('id', $filters['department_id'])->value('name') ?? 'Unknown'
            )
            : 'All Department';

        return sprintf(
            'branch=%s, department=%s, account=%s, month=%s, year=%d, cutoff=%s, on_hold=%s',
            $branchLabel,
            $departmentLabel,
            $filters['account_group'] ?? 'All Accounts',
            date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            $filters['year'],
            $this->cutoffLabel(
                (int) $filters['cutoff'],
                $filters['payroll_coverage_type'] ?? 'cutoff'
            ),
            $this->holdLabel($filters['on_hold'])
        );
    }

    private function employeeAuditLabel(int $employeeId): string
    {
        $employee = DB::table('employee')
            ->where('id', $employeeId)
            ->first([
                'id',
                'ecode',
                'lname',
                'fname',
                'mname',
            ]);

        if (!$employee) {
            return sprintf('id=%d, code=Unknown, name=Unknown', $employeeId);
        }

        return sprintf(
            'id=%d, code=%s, name=%s',
            $employeeId,
            $employee->ecode ?? 'Unknown',
            $this->formatEmployeeName($employee->lname, $employee->fname, $employee->mname)
        );
    }

    private function holdLabel($value): string
    {
        if ($value === null) {
            return 'Unknown';
        }

        return (int) $value === 1 ? 'Yes' : 'No';
    }
}
