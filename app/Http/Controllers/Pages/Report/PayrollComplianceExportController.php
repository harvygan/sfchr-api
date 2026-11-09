<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Models\Ovtimerec;
use App\Models\PayrollComplianceSetting;
use App\Services\Payroll\PayrollSalaryGenerationService;
use App\Services\Report\PayrollComplianceWorkbookService;
use App\Services\Report\LeaveCreditReportDataService;
use App\Services\System\ActivityLogger;
use App\Support\Payroll\AccountFilterScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollComplianceExportController extends Controller
{
    private const MODULE_KEY = 'payroll_compliance_export';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly PayrollComplianceWorkbookService $workbookService,
        private readonly ?LeaveCreditReportDataService $creditReportData = null,
        private readonly ?PayrollSalaryGenerationService $payrollSalaryGenerationService = null
    ) {
        $this->middleware('permission:report payroll compliance view')->only([
            'index',
            'coverageRuns',
            'preview',
        ]);

        $this->middleware('permission:report payroll compliance export')->only([
            'export',
        ]);

        $this->middleware('permission:report payroll compliance settings manage')->only([
            'settings',
            'saveSettings',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::query()
            ->select('id', 'name', 'account_filter_enabled')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name', 'combranch')
            ->orderBy('name')
            ->get();

        $periods = $this->regularCutoffOptions();
        $complianceSettings = $this->complianceSettings();
        $accountGroups = AccountFilterScope::activeAccounts();

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed payroll compliance export page.'
        );

        return view('pages.report.payroll_compliance_export', compact(
            'branches',
            'departments',
            'periods',
            'complianceSettings',
            'accountGroups'
        ));
    }

    public function preview(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($filters);

        $this->logActivity(
            actionKey: 'view',
            activity: sprintf(
                'Previewed payroll compliance export: %s; records=%d.',
                $this->formatFilterAudit($filters),
                count($payload['rows'])
            )
        );

        return response()->json([
            'status' => true,
            'data' => [
                'preview' => $payload['preview_rows'],
                'summary' => $payload['summary'],
            ],
        ]);
    }

    public function coverageRuns(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'period_id' => ['required', 'integer'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'branch_id' => ['nullable', 'integer'],
            'account_group' => ['nullable', 'string', 'max:20', \Illuminate\Validation\Rule::exists('account_groups', 'code')->where(fn ($query) => $query->where('is_active', true))],
        ]);

        $requestedCoverageType = $validated['payroll_coverage_type'] ?? 'cutoff';
        $accountGroup = AccountFilterScope::normalize(
            ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            $validated['account_group'] ?? null
        );

        $hasCoverageColumns = Schema::hasColumn('payrelease', 'payroll_coverage_type')
            && Schema::hasColumn('payrelease', 'payroll_coverage_from')
            && Schema::hasColumn('payrelease', 'payroll_coverage_to');

        if (! $hasCoverageColumns) {
            return response()->json([
                'status' => true,
                'data' => [[
                    'type' => 'cutoff',
                    'from' => null,
                    'to' => null,
                    'label' => 'Regular Cut-Off',
                    'employee_count' => 0,
                ]],
            ]);
        }

        $runs = DB::table('payrelease')
            ->where('lmnth', (int) $validated['month'])
            ->where('lyr', (int) $validated['year'])
            ->where('payprd', (int) $validated['period_id'])
            ->when(Schema::hasColumn('payrelease', 'payrel'), fn ($query) => $query->where('payrel', 1))
            ->when($accountGroup, function ($query, $value) {
                $query->join('employee as e', 'e.id', '=', 'payrelease.emid')
                    ->where('e.account_group', $value);
            })
            ->when($requestedCoverageType === 'weekly', function ($query) {
                $query->whereRaw("LOWER(TRIM(COALESCE(payroll_coverage_type, ''))) = 'weekly'");
            })
            ->when($requestedCoverageType !== 'weekly', function ($query) {
                $query->where(function ($scope) {
                    $scope->whereNull('payroll_coverage_type')
                        ->orWhereRaw("LOWER(TRIM(COALESCE(payroll_coverage_type, ''))) IN ('cutoff', 'custom', '')");
                });
            })
            ->groupBy('payroll_coverage_type', 'payroll_coverage_from', 'payroll_coverage_to')
            ->get([
                'payroll_coverage_type',
                'payroll_coverage_from',
                'payroll_coverage_to',
                DB::raw('COUNT(DISTINCT emid) as employee_count'),
            ])
            ->map(function ($row) {
                $type = strtolower(trim((string) ($row->payroll_coverage_type ?: 'cutoff')));
                // Custom is a legacy storage value. Present it as Regular
                // Cut-Off while retaining its exact date basis.
                $type = $type === 'custom' ? 'cutoff' : $type;
                $type = in_array($type, ['cutoff', 'weekly'], true) ? $type : 'cutoff';
                $from = $row->payroll_coverage_from !== null ? (string) $row->payroll_coverage_from : null;
                $to = $row->payroll_coverage_to !== null ? (string) $row->payroll_coverage_to : null;
                $count = (int) $row->employee_count;

                return [
                    'type' => $type,
                    'from' => $from,
                    'to' => $to,
                    'label' => $type === 'cutoff' && $from && $to
                        ? sprintf(
                            'Regular Cut-Off: %s - %s (%d employees)',
                            Carbon::parse($from)->format('M j, Y'),
                            Carbon::parse($to)->format('M j, Y'),
                            $count
                        )
                        : ($type === 'cutoff'
                            ? 'Regular Cut-Off — legacy run (coverage dates unavailable)'
                            : sprintf(
                            '%s: %s - %s (%d employees)',
                            $this->coverageTypeLabel($type),
                            Carbon::parse($from)->format('M j, Y'),
                            Carbon::parse($to)->format('M j, Y'),
                            $count
                            )),
                    'employee_count' => $count,
                ];
            })
            ->sortBy([
                ['to', 'desc'],
                ['from', 'desc'],
                ['employee_count', 'desc'],
            ])
            ->values();

        return response()->json([
            'status' => true,
            'data' => $runs,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($filters);
        $coverageSuffix = $filters['payroll_coverage_type'] === 'cutoff'
            ? 'cutoff'
            : $filters['payroll_coverage_type'] . '_' . str_replace('-', '', $filters['base_date_from']) . '_' . str_replace('-', '', $filters['base_date_to']);
        $filename = sprintf(
            'payroll_compliance_detailed_%04d_%02d_period_%d_%s.xlsx',
            $filters['year'],
            $filters['month'],
            $filters['period_id'],
            $coverageSuffix
        );

        $this->logActivity(
            actionKey: 'download',
            activity: sprintf(
                'Exported payroll compliance Detailed XLSX: %s; records=%d.',
                $this->formatFilterAudit($filters),
                count($payload['rows'])
            )
        );

        $file = $this->workbookService->create($payload);

        return response()->download($file, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            'Pragma' => 'public',
        ])->deleteFileAfterSend(true);
    }

    public function settings(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => $this->complianceSettings(),
        ]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'register_title' => ['required', 'string', 'max:255'],
            'payout_offset_days' => ['required', 'integer', 'between:0,31'],
            'prepared_by_name' => ['nullable', 'string', 'max:255'],
            'prepared_by_position' => ['nullable', 'string', 'max:255'],
            'verified_by_name' => ['nullable', 'string', 'max:255'],
            'verified_by_position' => ['nullable', 'string', 'max:255'],
            'approved_by_name' => ['nullable', 'string', 'max:255'],
            'approved_by_position' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'show_logo' => ['nullable', 'boolean'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'logo_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
            'show_account_number' => ['nullable', 'boolean'],
            'show_tagging' => ['nullable', 'boolean'],
        ]);

        if (! Schema::hasTable('payroll_compliance_settings')) {
            return response()->json([
                'status' => false,
                'message' => 'Please run the payroll compliance settings migration first.',
            ], 422);
        }

        $validated['show_account_number'] = $request->boolean('show_account_number');
        $validated['show_tagging'] = $request->boolean('show_tagging');
        $validated['show_logo'] = $request->boolean('show_logo');
        $existing = PayrollComplianceSetting::query()->first();

        if ($request->hasFile('logo_file')) {
            $path = $request->file('logo_file')->store('payroll-compliance/logos', 'public');
            $validated['logo_path'] = 'storage/' . $path;
        } elseif (empty($validated['logo_path'])) {
            $validated['logo_path'] = $existing?->logo_path ?: $this->defaultComplianceSettings()['logo_path'];
        }

        unset($validated['logo_file']);

        $setting = PayrollComplianceSetting::query()->updateOrCreate(
            ['id' => $existing?->id ?? 1],
            array_merge($validated, [
                'created_by' => $existing?->created_by ?: $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ])
        );

        $this->logActivity(
            actionKey: 'update',
            activity: 'Updated payroll compliance workbook settings.'
        );

        return response()->json([
            'status' => true,
            'message' => 'Payroll compliance settings saved.',
            'data' => $this->normalizeComplianceSettings($setting->toArray()),
        ]);
    }

    private function validatedFilters(Request $request): array
    {
        $coverageType = (string) $request->input('payroll_coverage_type', 'cutoff');
        $rules = [
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'period_id' => ['required', 'integer'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'coverage_run_legacy' => ['nullable', 'boolean'],
            'account_group' => ['nullable', 'string', 'max:20', \Illuminate\Validation\Rule::exists('account_groups', 'code')->where(fn ($query) => $query->where('is_active', true))],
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
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'period_id' => (int) $validated['period_id'],
            'payroll_coverage_type' => $validated['payroll_coverage_type'] ?? 'cutoff',
            'coverage_run_legacy' => (bool) ($validated['coverage_run_legacy'] ?? false),
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => ! empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'account_group' => AccountFilterScope::normalize(
                ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                $validated['account_group'] ?? null
            ),
        ];
    }

    private function buildPayload(array $filters): array
    {
        $settings = $this->complianceSettings();
        [$coverageStart, $coverageEnd] = $this->resolveCoverageDates($filters);
        $employees = $this->employeeRows($filters);
        $employeeIds = $employees->pluck('employee_id')->all();
        $amounts = $this->amountMap($filters, $employeeIds);
        $attendance = $this->attendanceSummary($employees, $coverageStart, $coverageEnd);
        $overtimeUnits = $this->postedOvertimeSummary($employees, $coverageStart, $coverageEnd);
        $leaveSummaries = $this->leaveSummaries($employees, $coverageStart, $coverageEnd, $filters['year']);
        $rows = [];

        foreach ($employees as $employee) {
            $employeeId = (int) $employee->employee_id;
            $amount = $amounts[$employeeId] ?? $this->emptyAmountBuckets();
            $att = $attendance[(int) ($employee->dtrid ?? 0)] ?? $this->emptyAttendance();
            $postedOt = $overtimeUnits[(int) ($employee->dtrid ?? 0)] ?? $this->emptyOvertimeUnits();

            // Legacy releases may have a regular OT amount without a linked
            // Ovtimerec posting. In that case, the evaluated DTR total is the
            // only available unit value and is safe only for regular OT.
            if (
                $postedOt['regular_overtime_hours'] === null
                && (float) $amount['regular_overtime'] > 0
                && $att['overtime_hours'] !== null
            ) {
                $postedOt['regular_overtime_hours'] = $att['overtime_hours'];
            }
            $leave = $leaveSummaries[$employeeId] ?? [
                'paid_days' => 0.0,
                'total_credit' => null,
                'remaining_credit' => null,
                'status' => 'Not Initialized',
                'source_label' => null,
                'as_of_date' => $coverageEnd,
                'deficit' => false,
            ];
            $expectedDays = ($filters['payroll_coverage_type'] ?? 'cutoff') === 'cutoff'
                ? ((int) $filters['period_id'] === 3
                    ? round((float) ($employee->base_days ?? 22), 2)
                    : round(((float) ($employee->base_days ?? 22)) / 2, 2))
                : null;

            $basicDeductions = round(
                $amount['late_deduction'] + $amount['undertime_deduction'] + $amount['absence_deduction'],
                2
            );
            $semiNetBasicPay = round($amount['basic_salary'] - $basicDeductions, 2);
            $gross = round(
                $semiNetBasicPay
                + $amount['regular_overtime']
                + $amount['rest_day_overtime']
                + $amount['rest_day_duty']
                + $amount['regular_holiday']
                + $amount['regular_holiday_overtime']
                + $amount['special_holiday']
                + $amount['special_holiday_overtime']
                + $amount['regular_holiday_rest_day']
                + $amount['special_holiday_rest_day']
                + $amount['night_shift']
                + $amount['night_shift_overtime']
                + $amount['meal_allowance']
                + $amount['adjustment']
                + $amount['benefits']
                + $amount['service_charge']
                + $amount['other_earnings'],
                2
            );
            $registerDeductions = round(
                $amount['sss'] + $amount['philhealth'] + $amount['pagibig'] + $amount['withholding_tax']
                + $amount['sss_salary_loan'] + $amount['sss_calamity_loan']
                + $amount['hdmf_salary_loan'] + $amount['hdmf_calamity_loan']
                + $amount['jewelry'] + $amount['vale'] + $amount['retention'] + $amount['charges']
                + $amount['improper_uniform'] + $amount['other_deductions'],
                2
            );
            $totalDeductions = round($basicDeductions + $registerDeductions, 2);
            $netBeforeAllowance = round($gross - $registerDeductions, 2);
            $netPay = round($netBeforeAllowance + $amount['allowances'], 2);

            $rows[] = array_merge([
                'employee_id' => $employee->employee_code ?? '',
                'employee_db_id' => $employeeId,
                'account_no' => $employee->bank_account ?? '',
                'last_name' => $employee->lname ?? '',
                'first_name' => $employee->fname ?? '',
                'middle_name' => $employee->mname ?? '',
                'full_name' => $this->formatEmployeeName($employee->lname, $employee->fname, $employee->mname),
                'branch' => $employee->branch_name ?? '',
                'department' => $employee->department_name ?? '',
                'position' => $employee->position_name ?? '',
                'employee_type' => $this->employeeTypeLabel($employee->employee_type ?? 'regular'),
                'work_category' => $this->workCategoryLabel($employee->work_category ?? 'office'),
                'employment_status' => ((int) ($employee->emrem ?? 0) === 1) ? 'Active' : 'Inactive',
                'payroll_period' => $this->periodLabel($filters),
                'coverage_start' => $coverageStart,
                'coverage_end' => $coverageEnd,
                'payroll_date' => '',
                'salary_grade' => $employee->salary_grade ?? '',
                'monthly_salary' => round((float) ($employee->monthly_salary ?? 0), 2),
                'semi_monthly_salary' => round((float) ($employee->semi_monthly_salary ?? 0), 2),
                'daily_rate' => round((float) ($employee->daily_rate ?? 0), 2),
                'base_days' => round((float) ($employee->base_days ?? 22), 2),
                'salary_basis' => $employee->salary_basis ?: 'Attendance-Based',
                'tagging' => ($employee->salary_basis ?: 'Attendance-Based') === 'Fixed' ? 'M' : 'D',
                'expected_days' => $expectedDays,
                'days_present' => $att['days_present'],
                'days_absent' => $expectedDays === null
                    ? null
                    : round(max(0, $expectedDays - (float) $att['days_present']), 2),
                // Keep attendance minutes separate from posted payroll deductions.
                // The deduction amounts below come from released payrelease rows.
                'late_minutes' => $att['late_minutes'],
                'undertime_minutes' => $att['undertime_minutes'],
                'overtime_hours' => $postedOt['regular_overtime_hours'],
                'holiday_hours' => '',
                'rest_day_hours' => '',
                'paid_leave_days' => $leave['paid_days'],
                'paid_leave_amount' => round($leave['paid_days'] * (float) ($employee->daily_rate ?? 0), 2),
                'total_paid_leaves' => $leave['total_credit'],
                'remaining_leaves' => $leave['remaining_credit'],
                'leave_balance_status' => $leave['status'],
                'leave_balance_source' => $leave['source_display'] ?? $leave['source_label'],
                'leave_balance_as_of' => $leave['as_of_date'],
                'leave_balance_deficit' => $leave['deficit'],
                // Unit values come from the posted Ovtimerec row that produced
                // each released OT amount. Unsupported units stay null so the
                // preview and workbook show a dash instead of a false zero.
                'days_worked_adjustment' => null,
                'days_worked_adjustment_amount' => null,
                'rest_day_overtime_hours' => $postedOt['rest_day_overtime_hours'],
                'regular_holiday_days' => null,
                'regular_holiday_overtime_hours' => $postedOt['regular_holiday_overtime_hours'],
                'special_holiday_days' => null,
                'special_holiday_overtime_hours' => $postedOt['special_holiday_overtime_hours'],
                'regular_holiday_rest_day_days' => $postedOt['regular_holiday_rest_day_hours'],
                'special_holiday_rest_day_days' => $postedOt['special_holiday_rest_day_hours'],
                'night_shift_hours' => null,
                'night_shift_overtime_hours' => $postedOt['night_shift_overtime_hours'],
                'travel_allowance' => 0,
                'special_vale' => 0,
            ], $amount, [
                'semi_net_monthly_basic_pay' => $semiNetBasicPay,
                'gross_pay' => $gross,
                'total_deductions' => $totalDeductions,
                'register_deductions' => $registerDeductions,
                'net_pay_before_allowance' => $netBeforeAllowance,
                'net_pay' => $netPay,
                'generated_by' => '',
                'generated_date' => '',
                'exported_by' => auth()->user()?->fullname ?? auth()->user()?->username ?? auth()->user()?->uname ?? '',
                'exported_date' => now()->format('Y-m-d H:i:s'),
                'remarks' => '',
            ]);
        }

        return [
            'rows' => $rows,
            'preview_rows' => $this->previewRows($rows),
            'summary' => $this->summary($rows),
            'period_label' => $this->periodLabel($filters),
            'register_period_label' => Carbon::parse($coverageStart)->format('F j')
                . '-' . Carbon::parse($coverageEnd)->format('j, Y'),
            'coverage_label' => $coverageStart . ' to ' . $coverageEnd,
            'coverage_start' => $coverageStart,
            'coverage_end' => $coverageEnd,
            'report_year' => $filters['year'],
            'pay_out_period' => Carbon::parse($coverageEnd)->addDays($settings['payout_offset_days'])->format('F j, Y'),
            'branch_label' => $this->branchLabel($filters['branch_id']),
            'department_label' => $this->departmentLabel($filters['department_id']),
            'company_name' => $settings['company_name'],
            'register_title' => $settings['register_title'],
            'prepared_by_name' => $settings['prepared_by_name'],
            'prepared_by_position' => $settings['prepared_by_position'],
            'verified_by_name' => $settings['verified_by_name'],
            'verified_by_position' => $settings['verified_by_position'],
            'approved_by_name' => $settings['approved_by_name'],
            'approved_by_position' => $settings['approved_by_position'],
            'remarks' => $settings['remarks'],
            'show_logo' => $settings['show_logo'],
            'logo_path' => $settings['logo_path'],
            'show_account_number' => $settings['show_account_number'],
            'show_tagging' => $settings['show_tagging'],
        ];
    }

    private function employeeRows(array $filters): Collection
    {
        return DB::table('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->leftJoin('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->whereExists(function ($query) use ($filters) {
                $query->selectRaw('1')
                    ->from('payrelease as pr')
                    ->whereColumn('pr.emid', 'e.id')
                    ->where('pr.lmnth', $filters['month'])
                    ->where('pr.lyr', $filters['year'])
                    ->where('pr.payprd', $filters['period_id']);

                $this->applyReleasedScope($query, 'pr');
                $this->applyCoverageScope($query, $filters, 'pr');
            })
            ->when($filters['branch_id'], fn ($query, $value) => $query->where('e.branch', $value))
            ->when($filters['department_id'], fn ($query, $value) => $query->where('e.dept', $value))
            ->when($filters['account_group'], fn ($query, $value) => $query->where('e.account_group', $value))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->get([
                'e.id as employee_id',
                'e.dtrid',
                'e.ecode as employee_code',
                'e.bankacc as bank_account',
                'e.lname',
                'e.fname',
                'e.mname',
                'e.emrem',
                DB::raw("COALESCE(e.employee_type, 'regular') as employee_type"),
                Schema::hasColumn('employee', 'salary_basis')
                    ? DB::raw("COALESCE(e.salary_basis, 'Attendance-Based') as salary_basis")
                    : DB::raw("'Attendance-Based' as salary_basis"),
                DB::raw("COALESCE(e.work_category, 'office') as work_category"),
                'b.name as branch_name',
                'd.name as department_name',
                DB::raw('COALESCE(p.title, "") as position_name'),
                DB::raw('COALESCE(sg.code, "") as salary_grade'),
                DB::raw('COALESCE(sg.sgamount, 0) as monthly_salary'),
                DB::raw('COALESCE(sg.sghalf, 0) as semi_monthly_salary'),
                DB::raw('COALESCE(sg.dayamt, 0) as daily_rate'),
                DB::raw('COALESCE(sg.base_days, 22) as base_days'),
            ]);
    }

    /**
     * Return paid leave used in the selected cutoff together with the employee's
     * annual credit and balance. Employee leave setup is keyed by DTR ID, while
     * leaveconsume is keyed by the employee table ID.
     */
    private function leaveSummaries(Collection $employees, string $coverageStart, string $coverageEnd, int $year): array
    {
        if ($employees->isEmpty()) {
            return [];
        }

        $employeeIds = $employees->pluck('employee_id')->filter()->unique()->values();
        $paidDays = collect();
        if (Schema::hasTable('leaveconsume')) {
            $leaveDaySums = [
                'COALESCE(SUM(sl), 0)',
                'COALESCE(SUM(vl), 0)',
            ];
            if (Schema::hasColumn('leaveconsume', 'sil')) {
                $leaveDaySums[] = 'COALESCE(SUM(sil), 0)';
            }

            $paidDays = DB::table('leaveconsume')
                ->whereIn('emid', $employeeIds)
                ->whereBetween('dateeffect', [$coverageStart, $coverageEnd])
                ->selectRaw('emid, ' . implode(' + ', $leaveDaySums) . ' as paid_days')
                ->groupBy('emid')
                ->pluck('paid_days', 'emid');
        }

        // Payroll preview rows are query-builder stdClass objects. The leave
        // credit service's authoritative path requires EmployeeModel instances
        // (including the model id and relationships), so reload those records
        // before calculating their balances.
        $balanceEmployees = EmployeeModel::query()->whereKey($employeeIds)->get();
        $balances = ($this->creditReportData ?? app(LeaveCreditReportDataService::class))
            ->rows($balanceEmployees, $year, $coverageEnd, false);

        $result = [];
        foreach ($employees as $employee) {
            $employeeId = (int) $employee->employee_id;
            $balance = $balances[$employeeId] ?? [];
            $configured = (bool) ($balance['configured'] ?? false);
            $earned = $configured
                ? round((float) $balance['earned_vl'] + (float) $balance['earned_sl'] + (float) ($balance['earned_sil'] ?? 0), 3)
                : null;
            $remaining = $configured
                ? round((float) $balance['remaining_vl'] + (float) $balance['remaining_sl'] + (float) ($balance['remaining_sil'] ?? 0), 3)
                : null;

            $result[$employeeId] = [
                'paid_days' => round((float) $paidDays->get($employeeId, 0), 3),
                'total_credit' => $earned,
                'remaining_credit' => $remaining,
                'status' => $balance['status'] ?? 'Not Initialized',
                'source_label' => $balance['source_label'] ?? null,
                'source_display' => $balance['source_display'] ?? $balance['source_label'] ?? null,
                'as_of_date' => $balance['as_of_date'] ?? $coverageEnd,
                'deficit' => $configured && ($balance['remaining_vl'] < 0 || $balance['remaining_sl'] < 0 || ($balance['is_sil_aware'] && $balance['remaining_sil'] < 0)),
            ];
        }

        return $result;
    }

    private function amountMap(array $filters, array $employeeIds): array
    {
        if (empty($employeeIds)) {
            return [];
        }

        $benefits = DB::table('benefit')->pluck('name', 'id')->all();
        $deductions = DB::table('deduction')->pluck('name', 'id')->all();
        $map = [];

        $rows = DB::table('payrelease as pr')
            ->whereIn('pr.emid', $employeeIds)
            ->where('pr.lmnth', $filters['month'])
            ->where('pr.lyr', $filters['year'])
            ->where('pr.payprd', $filters['period_id']);

        $this->applyCoverageScope($rows, $filters, 'pr');
        $this->applyReleasedScope($rows, 'pr');

        $rows = $rows
            ->groupBy('pr.emid', 'pr.paytype', 'pr.payid', 'pr.charge_source_type', 'pr.retention_source_type')
            ->get([
                'pr.emid',
                'pr.paytype',
                'pr.payid',
                'pr.charge_source_type',
                'pr.retention_source_type',
                DB::raw('SUM(COALESCE(pr.eeamt,0)) as amount'),
            ]);

        foreach ($employeeIds as $employeeId) {
            $map[(int) $employeeId] = $this->emptyAmountBuckets();
        }

        foreach ($rows as $row) {
            $employeeId = (int) $row->emid;
            $payType = (int) $row->paytype;
            $payId = (int) $row->payid;
            $amount = round((float) $row->amount, 2);

            if ($payType === 1) {
                $map[$employeeId]['basic_salary'] += $amount;
                continue;
            }

            if (in_array($payType, [2, 3], true)) {
                $bucket = $this->earningBucket((string) ($benefits[$payId] ?? ''));
                $map[$employeeId][$bucket] += $amount;
                continue;
            }

            if (in_array($payType, [4, 5, 6, 7], true)) {
                $bucket = $this->deductionBucket(
                    (string) ($deductions[$payId] ?? ''),
                    (string) ($row->charge_source_type ?? ''),
                    (string) ($row->retention_source_type ?? '')
                );
                $map[$employeeId][$bucket] += $amount;
            }
        }

        foreach ($map as $employeeId => $amounts) {
            foreach ($amounts as $key => $value) {
                $map[$employeeId][$key] = round((float) $value, 2);
            }
        }

        return $map;
    }

    private function attendanceSummary(Collection $employees, string $from, string $to): array
    {
        $dtrIds = $employees->pluck('dtrid')->filter()->map(fn ($id) => (int) $id)->values()->all();
        $summary = [];

        if (empty($dtrIds)) {
            return $summary;
        }

        foreach ($dtrIds as $dtrId) {
            $summary[$dtrId] = $this->emptyAttendance();
        }

        $rows = collect();
        if (Schema::hasTable('evaltime') && Schema::hasTable('dtrrec')) {
            $rows = EvalTime::query()
                ->backedByFinalDtr()
                ->latestPerEmployeeDate()
                ->whereIn('emdtrid', $dtrIds)
                ->whereDate('ddate', '>=', $from)
                ->whereDate('ddate', '<=', $to)
                ->get(['emdtrid', 'ddate', 'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm', 'otime']);
        }

        foreach ($rows as $row) {
            $dtrId = (int) $row->emdtrid;
            $summary[$dtrId] ??= $this->emptyAttendance();
            $summary[$dtrId]['late_minutes'] = (int) ($summary[$dtrId]['late_minutes'] ?? 0)
                + (int) ($row->nlateam ?? 0) + (int) ($row->nlatepm ?? 0);
            $summary[$dtrId]['undertime_minutes'] = (int) ($summary[$dtrId]['undertime_minutes'] ?? 0)
                + (int) ($row->nlateoutam ?? 0) + (int) ($row->nlateoutpm ?? 0);
            $summary[$dtrId]['overtime_hours'] = (float) ($summary[$dtrId]['overtime_hours'] ?? 0)
                + (((int) ($row->otime ?? 0)) / 60);
        }

        $attendanceService = $this->payrollSalaryGenerationService
            ?? app(PayrollSalaryGenerationService::class);

        foreach ($employees as $employee) {
            $dtrId = (int) ($employee->dtrid ?? 0);
            if ($dtrId <= 0) {
                continue;
            }

            $summary[$dtrId] ??= $this->emptyAttendance();
            $summary[$dtrId]['days_present'] = $attendanceService->attendanceDays($dtrId, $from, $to);
        }

        foreach ($summary as $dtrId => $row) {
            $summary[$dtrId]['days_present'] = round((float) $row['days_present'], 2);
            $summary[$dtrId]['overtime_hours'] = $row['overtime_hours'] === null
                ? null
                : round((float) $row['overtime_hours'], 2);
        }

        return $summary;
    }

    private function postedOvertimeSummary(Collection $employees, string $from, string $to): array
    {
        $dtrIds = $employees->pluck('dtrid')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($dtrIds) || ! Schema::hasTable('ovtimerec')) {
            return [];
        }

        $query = Ovtimerec::query()
            ->with('benefit:id,code,name')
            ->whereIn('dtremid', $dtrIds)
            ->whereBetween('ddate', [$from, $to]);

        // When row keys are available, include only OT rows that were actually
        // posted for this payroll coverage. This keeps the hours aligned with
        // the released amount instead of counting pending OT records.
        if (Schema::hasTable('emotadd') && Schema::hasColumn('emotadd', 'ot_row_key')) {
            $query->whereExists(function ($posted) use ($from, $to): void {
                $posted->selectRaw('1')
                    ->from('emotadd as posted_ot')
                    ->whereRaw("posted_ot.ot_row_key = CONCAT('ovtimerec-', ovtimerec.id)");

                if (Schema::hasColumn('emotadd', 'basedatefr')) {
                    $posted->whereDate('posted_ot.basedatefr', $from);
                }
                if (Schema::hasColumn('emotadd', 'basedateto')) {
                    $posted->whereDate('posted_ot.basedateto', $to);
                }
            });
        }

        $summary = [];
        foreach ($query->get(['id', 'dtremid', 'ddate', 'benifid', 'nohrs']) as $record) {
            $hours = max(0.0, (float) ($record->nohrs ?? 0));
            if ($hours <= 0) {
                continue;
            }

            $dtrId = (int) $record->dtremid;
            $summary[$dtrId] ??= $this->emptyOvertimeUnits();

            $benefit = $record->benefit;
            $text = strtolower(trim(($benefit->code ?? '') . ' ' . ($benefit->name ?? '')));
            $isRestDay = str_contains($text, 'rest day')
                || str_contains($text, 'rd-')
                || str_contains($text, 'rd ');
            $isRegularHoliday = str_contains($text, 'regular holiday')
                || str_contains($text, 'rh-')
                || str_contains($text, 'rh ');
            $isSpecialHoliday = str_contains($text, 'special holiday')
                || str_contains($text, 'snw')
                || str_contains($text, 'sh-')
                || str_contains($text, 'sh ');
            $isNightShift = str_contains($text, 'night') || str_contains($text, 'nsd');

            $key = match (true) {
                $isRegularHoliday && $isRestDay => 'regular_holiday_rest_day_hours',
                $isSpecialHoliday && $isRestDay => 'special_holiday_rest_day_hours',
                $isRegularHoliday => 'regular_holiday_overtime_hours',
                $isSpecialHoliday => 'special_holiday_overtime_hours',
                $isNightShift => 'night_shift_overtime_hours',
                $isRestDay => 'rest_day_overtime_hours',
                default => 'regular_overtime_hours',
            };

            $summary[$dtrId][$key] = (float) ($summary[$dtrId][$key] ?? 0) + $hours;
        }

        foreach ($summary as $dtrId => $units) {
            foreach ($units as $key => $hours) {
                if ($hours !== null) {
                    $summary[$dtrId][$key] = round((float) $hours, 2);
                }
            }
        }

        return $summary;
    }

    private function emptyAmountBuckets(): array
    {
        return [
            'basic_salary' => 0.0,
            'regular_overtime' => 0.0,
            'rest_day_overtime' => 0.0,
            'rest_day_duty' => 0.0,
            'regular_holiday' => 0.0,
            'regular_holiday_overtime' => 0.0,
            'special_holiday' => 0.0,
            'special_holiday_overtime' => 0.0,
            'regular_holiday_rest_day' => 0.0,
            'special_holiday_rest_day' => 0.0,
            'night_shift' => 0.0,
            'night_shift_overtime' => 0.0,
            'meal_allowance' => 0.0,
            'adjustment' => 0.0,
            'thirteenth_month' => 0.0,
            'benefits' => 0.0,
            'allowances' => 0.0,
            'service_charge' => 0.0,
            'other_earnings' => 0.0,
            'late_deduction' => 0.0,
            'undertime_deduction' => 0.0,
            'absence_deduction' => 0.0,
            'sss' => 0.0,
            'philhealth' => 0.0,
            'pagibig' => 0.0,
            'withholding_tax' => 0.0,
            'sss_salary_loan' => 0.0,
            'sss_calamity_loan' => 0.0,
            'hdmf_salary_loan' => 0.0,
            'hdmf_calamity_loan' => 0.0,
            'jewelry' => 0.0,
            'vale' => 0.0,
            'retention' => 0.0,
            'charges' => 0.0,
            'improper_uniform' => 0.0,
            'other_deductions' => 0.0,
        ];
    }

    private function emptyAttendance(): array
    {
        return [
            'days_present' => 0.0,
            'days_absent' => 0,
            'late_minutes' => null,
            'undertime_minutes' => null,
            'overtime_hours' => null,
        ];
    }

    private function emptyOvertimeUnits(): array
    {
        return [
            'regular_overtime_hours' => null,
            'rest_day_overtime_hours' => null,
            'regular_holiday_overtime_hours' => null,
            'special_holiday_overtime_hours' => null,
            'regular_holiday_rest_day_hours' => null,
            'special_holiday_rest_day_hours' => null,
            'night_shift_overtime_hours' => null,
        ];
    }

    private function earningBucket(string $name): string
    {
        $lower = strtolower($name);

        return match (true) {
            str_contains($lower, '13th') => 'thirteenth_month',
            (str_contains($lower, 'regular holiday') || str_contains($lower, 'rh '))
                && str_contains($lower, 'rest') => 'regular_holiday_rest_day',
            (str_contains($lower, 'special') || str_contains($lower, 'snw'))
                && str_contains($lower, 'rest') => 'special_holiday_rest_day',
            (str_contains($lower, 'regular holiday') || str_contains($lower, 'rh '))
                && str_contains($lower, 'overtime') => 'regular_holiday_overtime',
            (str_contains($lower, 'special') || str_contains($lower, 'snw'))
                && str_contains($lower, 'overtime') => 'special_holiday_overtime',
            str_contains($lower, 'night') && str_contains($lower, 'overtime') => 'night_shift_overtime',
            str_contains($lower, 'night') => 'night_shift',
            str_contains($lower, 'rest day') && str_contains($lower, 'overtime') => 'rest_day_overtime',
            str_contains($lower, 'rest day') => 'rest_day_duty',
            str_contains($lower, 'regular holiday') || str_contains($lower, 'rh worked') => 'regular_holiday',
            str_contains($lower, 'special') || str_contains($lower, 'snw') => 'special_holiday',
            str_contains($lower, 'regular day') && str_contains($lower, 'overtime') => 'regular_overtime',
            str_contains($lower, 'overtime') || str_contains($lower, ' ot') => 'regular_overtime',
            str_contains($lower, 'meal') => 'meal_allowance',
            str_contains($lower, 'service charge') => 'service_charge',
            str_contains($lower, 'adjustment') => 'adjustment',
            str_contains($lower, 'allowance') => 'allowances',
            str_contains($lower, 'benefit') => 'benefits',
            default => 'other_earnings',
        };
    }

    private function deductionBucket(string $name, string $chargeSourceType, string $retentionSourceType): string
    {
        $lower = strtolower($name . ' ' . $chargeSourceType . ' ' . $retentionSourceType);

        return match (true) {
            str_contains($lower, 'late') => 'late_deduction',
            str_contains($lower, 'under') => 'undertime_deduction',
            str_contains($lower, 'absent') || str_contains($lower, 'absence') => 'absence_deduction',
            str_contains($lower, 'improper') && str_contains($lower, 'uniform') => 'improper_uniform',
            str_contains($lower, 'sss') && str_contains($lower, 'calamity') => 'sss_calamity_loan',
            str_contains($lower, 'sss') && (str_contains($lower, 'loan') || str_contains($lower, 'multi-purpose') || str_contains($lower, 'emergency')) => 'sss_salary_loan',
            (str_contains($lower, 'hdmf') || str_contains($lower, 'pag-ibig') || str_contains($lower, 'pagibig'))
                && str_contains($lower, 'calamity') => 'hdmf_calamity_loan',
            (str_contains($lower, 'hdmf') || str_contains($lower, 'pag-ibig') || str_contains($lower, 'pagibig'))
                && (str_contains($lower, 'loan') || str_contains($lower, 'multi-purpose')) => 'hdmf_salary_loan',
            str_contains($lower, 'sss') => 'sss',
            str_contains($lower, 'phil') => 'philhealth',
            str_contains($lower, 'pag') || str_contains($lower, 'ibig') => 'pagibig',
            str_contains($lower, 'withholding') || str_contains($lower, 'tax') => 'withholding_tax',
            str_contains($lower, 'jewelry') => 'jewelry',
            str_contains($lower, 'cash') || str_contains($lower, 'vale') || str_contains($lower, 'bale') => 'vale',
            str_contains($lower, 'retention') => 'retention',
            str_contains($lower, 'account_charge') || str_contains($lower, 'account charge') || str_contains($lower, 'charge') => 'charges',
            default => 'other_deductions',
        };
    }

    private function previewRows(array $rows): array
    {
        return array_map(fn (array $row) => [
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['full_name'],
            'account_no' => $row['account_no'],
            'department' => $row['department'],
            'position' => $row['position'],
            'tagging' => $row['tagging'],
            'monthly_salary' => $row['monthly_salary'],
            'semi_monthly_salary' => $row['semi_monthly_salary'],
            'daily_rate' => $row['daily_rate'],
            'expected_days' => $row['expected_days'],
            'days_present' => $row['days_present'],
            'late_minutes' => $row['late_minutes'],
            'late_deduction' => -(float) $row['late_deduction'],
            'undertime_minutes' => $row['undertime_minutes'],
            'undertime_deduction' => -(float) $row['undertime_deduction'],
            'paid_leave_days' => $row['paid_leave_days'],
            'paid_leave_amount' => $row['paid_leave_amount'],
            'total_paid_leaves' => $row['total_paid_leaves'],
            'remaining_leaves' => $row['remaining_leaves'],
            'days_worked_adjustment' => $row['days_worked_adjustment'],
            'days_worked_adjustment_amount' => $row['days_worked_adjustment_amount'],
            'semi_net_monthly_basic_pay' => $row['semi_net_monthly_basic_pay'],
            'overtime_hours' => $row['overtime_hours'],
            'regular_overtime' => $row['regular_overtime'],
            'rest_day_overtime_hours' => $row['rest_day_overtime_hours'],
            'rest_day_overtime' => (float) $row['rest_day_overtime'] + (float) $row['rest_day_duty'],
            'regular_holiday_days' => $row['regular_holiday_days'],
            'regular_holiday' => $row['regular_holiday'],
            'regular_holiday_overtime_hours' => $row['regular_holiday_overtime_hours'],
            'regular_holiday_overtime' => $row['regular_holiday_overtime'],
            'special_holiday_days' => $row['special_holiday_days'],
            'special_holiday' => $row['special_holiday'],
            'special_holiday_overtime_hours' => $row['special_holiday_overtime_hours'],
            'special_holiday_overtime' => $row['special_holiday_overtime'],
            'regular_holiday_rest_day_days' => $row['regular_holiday_rest_day_days'],
            'regular_holiday_rest_day' => $row['regular_holiday_rest_day'],
            'special_holiday_rest_day_days' => $row['special_holiday_rest_day_days'],
            'special_holiday_rest_day' => $row['special_holiday_rest_day'],
            'night_shift_hours' => $row['night_shift_hours'],
            'night_shift' => $row['night_shift'],
            'night_shift_overtime_hours' => $row['night_shift_overtime_hours'],
            'night_shift_overtime' => $row['night_shift_overtime'],
            'service_charge' => $row['service_charge'],
            'meal_allowance' => $row['meal_allowance'],
            'adjustment' => (float) $row['adjustment'] + (float) $row['benefits'] + (float) $row['other_earnings'],
            'gross_pay' => $row['gross_pay'],
            'sss' => -(float) $row['sss'],
            'philhealth' => -(float) $row['philhealth'],
            'pagibig' => -(float) $row['pagibig'],
            'sss_salary_loan' => -(float) $row['sss_salary_loan'],
            'sss_calamity_loan' => -(float) $row['sss_calamity_loan'],
            'hdmf_salary_loan' => -(float) $row['hdmf_salary_loan'],
            'hdmf_calamity_loan' => -(float) $row['hdmf_calamity_loan'],
            'jewelry' => -(float) $row['jewelry'],
            'vale' => -(float) $row['vale'],
            'retention' => -(float) $row['retention'],
            'charges' => -(float) ($row['charges'] + $row['withholding_tax'] + $row['other_deductions']),
            'improper_uniform' => -(float) $row['improper_uniform'],
            'net_pay_before_allowance' => $row['net_pay_before_allowance'],
            'allowance' => $row['allowances'],
            'special_vale' => -(float) $row['special_vale'],
            'net_pay' => $row['net_pay'],
            'thirteenth_month' => $row['thirteenth_month'],
        ], $rows);
    }

    private function summary(array $rows): array
    {
        $items = [
            'total_employees' => ['label' => 'Total Employees', 'value' => count($rows), 'money' => false],
            'total_basic_salary' => ['label' => 'Total Basic Salary', 'value' => $this->sum($rows, 'basic_salary'), 'money' => true],
            'total_overtime_pay' => [
                'label' => 'Total Overtime Pay',
                'value' => $this->sum($rows, 'regular_overtime')
                    + $this->sum($rows, 'rest_day_overtime')
                    + $this->sum($rows, 'regular_holiday_overtime')
                    + $this->sum($rows, 'special_holiday_overtime')
                    + $this->sum($rows, 'night_shift_overtime'),
                'money' => true,
            ],
            'total_benefits_allowances' => ['label' => 'Total Benefits / Allowances', 'value' => $this->sum($rows, 'benefits') + $this->sum($rows, 'allowances'), 'money' => true],
            'total_gross_pay' => ['label' => 'Total Gross Pay', 'value' => $this->sum($rows, 'gross_pay'), 'money' => true],
            'total_deductions' => ['label' => 'Total Deductions', 'value' => $this->sum($rows, 'total_deductions'), 'money' => true],
            'total_net_pay' => ['label' => 'Total Net Pay', 'value' => $this->sum($rows, 'net_pay'), 'money' => true],
            'total_sss' => ['label' => 'Total SSS', 'value' => $this->sum($rows, 'sss'), 'money' => true],
            'total_philhealth' => ['label' => 'Total PhilHealth', 'value' => $this->sum($rows, 'philhealth'), 'money' => true],
            'total_pagibig' => ['label' => 'Total Pag-IBIG', 'value' => $this->sum($rows, 'pagibig'), 'money' => true],
            'total_withholding_tax' => ['label' => 'Total Withholding Tax', 'value' => $this->sum($rows, 'withholding_tax'), 'money' => true],
            'total_cash_advance' => ['label' => 'Total Cash Advance', 'value' => $this->sum($rows, 'vale'), 'money' => true],
        ];

        foreach ($items as $key => $item) {
            $items[$key]['formatted'] = $item['money']
                ? number_format((float) $item['value'], 2)
                : number_format((float) $item['value'], 0);
        }

        return $items;
    }

    private function sum(array $rows, string $key): float
    {
        return round(array_sum(array_map(fn (array $row) => (float) ($row[$key] ?? 0), $rows)), 2);
    }

    private function exportHeadings(): array
    {
        return [
            'Employee ID', 'Last Name', 'First Name', 'Middle Name', 'Full Name', 'Branch', 'Department', 'Position',
            'Employee Type', 'Work Category', 'Employment Status', 'Payroll Period', 'Coverage Start', 'Coverage End',
            'Payroll Date', 'Salary Grade', 'Monthly Salary', 'Base Days', 'Salary Basis', 'Days Present', 'Days Absent',
            'Late Minutes', 'Undertime Minutes', 'Overtime Hours', 'Holiday Hours', 'Rest Day Hours', 'Basic Salary',
            'Overtime Pay', 'Holiday Pay', 'Benefits', 'Allowances', 'Service Charge', 'Other Earnings', 'Gross Pay',
            'Late Deduction', 'Undertime Deduction', 'Absence Deduction', 'SSS', 'PhilHealth', 'Pag-IBIG',
            'Withholding Tax', 'Cash Advance', 'Loans', 'Retention', 'Other Deductions', 'Total Deductions', 'Net Pay',
            'Generated By', 'Generated Date', 'Exported By', 'Exported Date', 'Remarks',
        ];
    }

    private function mapExportRow(array $row): array
    {
        $keys = [
            'employee_id', 'last_name', 'first_name', 'middle_name', 'full_name', 'branch', 'department', 'position',
            'employee_type', 'work_category', 'employment_status', 'payroll_period', 'coverage_start', 'coverage_end',
            'payroll_date', 'salary_grade', 'monthly_salary', 'base_days', 'salary_basis', 'days_present', 'days_absent',
            'late_minutes', 'undertime_minutes', 'overtime_hours', 'holiday_hours', 'rest_day_hours', 'basic_salary',
            'overtime_pay', 'holiday_pay', 'benefits', 'allowances', 'service_charge', 'other_earnings', 'gross_pay',
            'late_deduction', 'undertime_deduction', 'absence_deduction', 'sss', 'philhealth', 'pagibig',
            'withholding_tax', 'cash_advance', 'loans', 'retention', 'other_deductions', 'total_deductions', 'net_pay',
            'generated_by', 'generated_date', 'exported_by', 'exported_date', 'remarks',
        ];

        return array_map(function (string $key) use ($row) {
            $value = $row[$key] ?? '';

            if (is_float($value) || is_int($value)) {
                return number_format((float) $value, 2, '.', '');
            }

            return $value;
        }, $keys);
    }

    private function resolveCoverageDates(array $filters): array
    {
        if (! empty($filters['base_date_from']) && ! empty($filters['base_date_to'])) {
            return [(string) $filters['base_date_from'], (string) $filters['base_date_to']];
        }

        $month = (int) $filters['month'];
        $year = (int) $filters['year'];

        return match ((int) $filters['period_id']) {
            1 => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month)],
            2 => [sprintf('%04d-%02d-16', $year, $month), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)))],
            default => [sprintf('%04d-%02d-01', $year, $month), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)))],
        };
    }

    private function applyCoverageScope($query, array $filters, string $alias = 'payrelease'): void
    {
        if (! Schema::hasColumn('payrelease', 'payroll_coverage_type')) {
            return;
        }

        $coverageType = $filters['payroll_coverage_type'] ?? 'cutoff';
        if ($coverageType === 'cutoff') {
            $query->where(function ($scope) use ($alias, $filters) {
                if (
                    ! empty($filters['base_date_from'])
                    && ! empty($filters['base_date_to'])
                    && Schema::hasColumn('payrelease', 'payroll_coverage_from')
                    && Schema::hasColumn('payrelease', 'payroll_coverage_to')
                ) {
                    $scope->where(function ($regular) use ($alias, $filters) {
                        $regular->where(function ($type) use ($alias) {
                            $type->whereNull("{$alias}.payroll_coverage_type")
                                ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
                        })
                            ->whereDate("{$alias}.payroll_coverage_from", $filters['base_date_from'])
                            ->whereDate("{$alias}.payroll_coverage_to", $filters['base_date_to']);
                    });

                    $scope->orWhere(function ($legacy) use ($alias, $filters) {
                        $legacy
                            ->where("{$alias}.payroll_coverage_type", 'custom')
                            ->whereDate("{$alias}.payroll_coverage_from", $filters['base_date_from'])
                            ->whereDate("{$alias}.payroll_coverage_to", $filters['base_date_to']);
                    });

                    if (! empty($filters['coverage_run_legacy'])) {
                        $scope->orWhere(function ($undatedLegacy) use ($alias) {
                            $undatedLegacy
                                ->whereNull("{$alias}.payroll_coverage_type")
                                ->whereNull("{$alias}.payroll_coverage_from")
                                ->whereNull("{$alias}.payroll_coverage_to");
                        });
                    }
                } else {
                    $scope->whereNull("{$alias}.payroll_coverage_type")
                        ->orWhere("{$alias}.payroll_coverage_type", 'cutoff');
                }
            });

            return;
        }

        $query->where("{$alias}.payroll_coverage_type", $coverageType);

        if (! empty($filters['base_date_from']) && Schema::hasColumn('payrelease', 'payroll_coverage_from')) {
            $query->whereDate("{$alias}.payroll_coverage_from", $filters['base_date_from']);
        }

        if (! empty($filters['base_date_to']) && Schema::hasColumn('payrelease', 'payroll_coverage_to')) {
            $query->whereDate("{$alias}.payroll_coverage_to", $filters['base_date_to']);
        }
    }

    private function applyReleasedScope($query, string $alias = 'payrelease'): void
    {
        if (Schema::hasColumn('payrelease', 'payrel')) {
            $query->where("{$alias}.payrel", 1);
        }
    }

    private function payPeriodOptions(): array
    {
        if (! Schema::hasTable('payperiordrec')) {
            return [1 => '15th of the Month', 2 => '30th of the Month', 3 => '15th & 30th of the Month'];
        }

        $rows = DB::table('payperiordrec')->orderBy('id')->get(['id', 'title']);

        return $rows->isNotEmpty()
            ? $rows->mapWithKeys(fn ($row) => [(int) $row->id => (string) $row->title])->all()
            : [1 => '15th of the Month', 2 => '30th of the Month', 3 => '15th & 30th of the Month'];
    }

    private function regularCutoffOptions(): array
    {
        return [
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
        ];
    }

    private function periodLabel(array $filters): string
    {
        $periodTitle = ($filters['payroll_coverage_type'] ?? 'cutoff') === 'weekly'
            ? match ((int) $filters['period_id']) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown Week',
            }
            : ($this->regularCutoffOptions()[(int) $filters['period_id']] ?? ('Period ' . $filters['period_id']));

        return sprintf(
            '%s %d - %s',
            date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            $filters['year'],
            $periodTitle
        );
    }

    private function branchLabel(?int $branchId): string
    {
        return $branchId
            ? (ComBranch::query()->where('id', $branchId)->value('name') ?? 'Unknown Branch')
            : 'All Branch';
    }

    private function departmentLabel(?int $departmentId): string
    {
        return $departmentId
            ? (DepartmentModel::query()->where('id', $departmentId)->value('name') ?? 'Unknown Department')
            : 'All Department';
    }

    private function employeeTypeLabel(?string $value): string
    {
        return match ((string) $value) {
            'regular' => 'Regular',
            'non_regularized' => 'Non-Regularized',
            'outsourced' => 'Outsourced',
            'key_personnel' => 'Key Personnel',
            default => 'All Employee Types',
        };
    }

    private function workCategoryLabel(?string $value): string
    {
        return match ((string) $value) {
            'office' => 'Office',
            'non_office' => 'Non-Office',
            default => 'All Work Categories',
        };
    }

    private function formatEmployeeName(?string $lname, ?string $fname, ?string $mname): string
    {
        return trim(trim((string) $lname) . ', ' . trim(trim((string) $fname) . ' ' . trim((string) $mname)), ', ');
    }

    private function formatFilterAudit(array $filters): string
    {
        [$coverageStart, $coverageEnd] = $this->resolveCoverageDates($filters);

        return sprintf(
            'period=%s, coverage_type=%s, coverage=%s to %s, branch=%s, department=%s, account=%s',
            $this->periodLabel($filters),
            $this->coverageTypeLabel($filters['payroll_coverage_type']),
            $coverageStart,
            $coverageEnd,
            $this->branchLabel($filters['branch_id']),
            $this->departmentLabel($filters['department_id']),
            $filters['account_group'] ?? 'All Accounts'
        );
    }

    private function coverageTypeLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Date Range',
            default => 'Regular Cut-Off',
        };
    }

    private function complianceSettings(): array
    {
        if (! Schema::hasTable('payroll_compliance_settings')) {
            return $this->defaultComplianceSettings();
        }

        $setting = PayrollComplianceSetting::query()->first();

        return $this->normalizeComplianceSettings($setting?->toArray() ?? []);
    }

    private function defaultComplianceSettings(): array
    {
        return [
            'company_name' => 'A&D GROUP INCORPORATED',
            'register_title' => 'Payroll Register',
            'payout_offset_days' => 2,
            'prepared_by_name' => 'MA. SOCORRO G. SOBERANO, RPm',
            'prepared_by_position' => 'HR/PAYROLL - TEAM LEAD',
            'verified_by_name' => 'ATTY. ALYSSA DANICA L. TAN, CPA',
            'verified_by_position' => 'ADGI CHO - MANAGING DIRECTOR',
            'approved_by_name' => 'AR. ARMANDO S. TAN/MS EDINA L. TAN',
            'approved_by_position' => 'PRESIDENT/VICE PRESIDENT',
            'remarks' => 'Mandatory Contributions Alignment',
            'show_logo' => true,
            'logo_path' => 'images/company-logo/dgi logo.png',
            'show_account_number' => false,
            'show_tagging' => false,
        ];
    }

    private function normalizeComplianceSettings(array $settings): array
    {
        $normalized = array_merge($this->defaultComplianceSettings(), $settings);
        $normalized['payout_offset_days'] = min(max((int) $normalized['payout_offset_days'], 0), 31);
        $normalized['show_logo'] = (bool) $normalized['show_logo'];
        $normalized['show_account_number'] = (bool) $normalized['show_account_number'];
        $normalized['show_tagging'] = (bool) $normalized['show_tagging'];
        $logoPath = trim((string) ($normalized['logo_path'] ?? ''));
        $normalized['logo_url'] = $logoPath !== '' ? asset($logoPath) : '';
        $normalized['logo_file_name'] = $logoPath !== '' ? basename($logoPath) : '';

        return $normalized;
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: $employeeId
            );
        } catch (\Throwable) {
            // Keep logging non-blocking.
        }
    }
}
