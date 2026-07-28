<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollComplianceExportController extends Controller
{
    private const MODULE_KEY = 'payroll_compliance_export';

    public function __construct(private readonly ActivityLogger $activityLogger)
    {
        $this->middleware('permission:report payroll compliance view')->only([
            'index',
            'preview',
        ]);

        $this->middleware('permission:report payroll compliance export')->only([
            'export',
        ]);
    }

    public function index(): View
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $employees = DB::table('employee')
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->orderBy('lname')
            ->orderBy('fname')
            ->limit(1000)
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $this->formatEmployeeName($row->lname, $row->fname, $row->mname),
                'code' => $row->ecode ?? '',
            ]);

        $periods = $this->payPeriodOptions();

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed payroll compliance export page.'
        );

        return view('pages.report.payroll_compliance_export', compact(
            'branches',
            'departments',
            'employees',
            'periods'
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
            ),
            employeeId: $filters['employee_id']
        );

        return response()->json([
            'status' => true,
            'data' => [
                'preview' => $payload['preview_rows'],
                'summary' => $payload['summary'],
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $payload = $this->buildPayload($filters);
        $filename = 'payroll_compliance_export_' . now()->format('Ymd_His') . '.csv';

        $this->logActivity(
            actionKey: 'download',
            activity: sprintf(
                'Exported payroll compliance CSV: %s; records=%d.',
                $this->formatFilterAudit($filters),
                count($payload['rows'])
            ),
            employeeId: $filters['employee_id']
        );

        return response()->streamDownload(function () use ($payload, $filters) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['Payroll Compliance Export']);
            fputcsv($out, ['Payroll Period', $payload['period_label']]);
            fputcsv($out, ['Attendance Coverage', $payload['coverage_label']]);
            fputcsv($out, ['Branch', $payload['branch_label']]);
            fputcsv($out, ['Department', $payload['department_label']]);
            fputcsv($out, ['Employee Type', $this->employeeTypeLabel($filters['employee_type'])]);
            fputcsv($out, ['Work Category', $this->workCategoryLabel($filters['work_category'])]);
            fputcsv($out, ['Employment Status', ucfirst($filters['employment_status'])]);
            fputcsv($out, ['Exported By', auth()->user()?->fullname ?? auth()->user()?->username ?? auth()->user()?->uname ?? '']);
            fputcsv($out, ['Exported Date', now()->format('Y-m-d H:i:s')]);
            fputcsv($out, []);

            fputcsv($out, $this->exportHeadings());

            foreach ($payload['rows'] as $row) {
                fputcsv($out, $this->mapExportRow($row));
            }

            fputcsv($out, []);
            fputcsv($out, ['Summary']);
            foreach ($payload['summary'] as $key => $value) {
                fputcsv($out, [$value['label'], $value['formatted']]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'period_id' => ['required', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'employee_type' => ['nullable', 'string', 'in:regular,non_regularized,outsourced,key_personnel'],
            'work_category' => ['nullable', 'string', 'in:office,non_office'],
            'employment_status' => ['nullable', 'string', 'in:active,inactive,all'],
        ]);

        return [
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'period_id' => (int) $validated['period_id'],
            'date_from' => $validated['date_from'] ?? null,
            'date_to' => $validated['date_to'] ?? null,
            'branch_id' => ! empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            'department_id' => ! empty($validated['department_id']) ? (int) $validated['department_id'] : null,
            'employee_id' => ! empty($validated['employee_id']) ? (int) $validated['employee_id'] : null,
            'employee_type' => $validated['employee_type'] ?? null,
            'work_category' => $validated['work_category'] ?? null,
            'employment_status' => $validated['employment_status'] ?? 'active',
        ];
    }

    private function buildPayload(array $filters): array
    {
        [$coverageStart, $coverageEnd] = $this->resolveCoverageDates($filters);
        $employees = $this->employeeRows($filters);
        $employeeIds = $employees->pluck('employee_id')->all();
        $amounts = $this->amountMap($filters, $employeeIds);
        $attendance = $this->attendanceSummary($employees, $coverageStart, $coverageEnd);
        $rows = [];

        foreach ($employees as $employee) {
            $employeeId = (int) $employee->employee_id;
            $amount = $amounts[$employeeId] ?? $this->emptyAmountBuckets();
            $att = $attendance[(int) ($employee->dtrid ?? 0)] ?? $this->emptyAttendance();

            $gross = round($amount['basic_salary'] + $amount['overtime_pay'] + $amount['holiday_pay'] + $amount['benefits'] + $amount['allowances'] + $amount['service_charge'] + $amount['other_earnings'], 2);
            $totalDeductions = round($amount['late_deduction'] + $amount['undertime_deduction'] + $amount['absence_deduction'] + $amount['sss'] + $amount['philhealth'] + $amount['pagibig'] + $amount['withholding_tax'] + $amount['cash_advance'] + $amount['loans'] + $amount['retention'] + $amount['other_deductions'], 2);
            $netPay = round($gross - $totalDeductions, 2);

            $rows[] = array_merge([
                'employee_id' => $employee->employee_code ?? '',
                'employee_db_id' => $employeeId,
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
                'base_days' => round((float) ($employee->base_days ?? 22), 2),
                'salary_basis' => in_array((string) ($employee->employee_type ?? 'regular'), ['outsourced', 'key_personnel'], true) ? 'Fixed' : 'Attendance-Based',
                'days_present' => $att['days_present'],
                'days_absent' => $att['days_absent'],
                'late_minutes' => $att['late_minutes'],
                'undertime_minutes' => $att['undertime_minutes'],
                'overtime_hours' => $att['overtime_hours'],
                'holiday_hours' => '',
                'rest_day_hours' => '',
            ], $amount, [
                'gross_pay' => $gross,
                'total_deductions' => $totalDeductions,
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
            'coverage_label' => $coverageStart . ' to ' . $coverageEnd,
            'branch_label' => $this->branchLabel($filters['branch_id']),
            'department_label' => $this->departmentLabel($filters['department_id']),
        ];
    }

    private function employeeRows(array $filters): Collection
    {
        return DB::table('employee as e')
            ->leftJoin('combranch as b', 'b.id', '=', 'e.branch')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emprevdesig as p', 'p.id', '=', 'e.designation')
            ->leftJoin('emsalary as es', 'es.emid', '=', 'e.id')
            ->leftJoin('salarygrade as sg', 'sg.id', '=', 'es.salid')
            ->whereExists(function ($query) use ($filters) {
                $query->selectRaw('1')
                    ->from('payrelease as pr')
                    ->whereColumn('pr.emid', 'e.id')
                    ->where('pr.lmnth', $filters['month'])
                    ->where('pr.lyr', $filters['year'])
                    ->where('pr.payprd', $filters['period_id']);
            })
            ->when($filters['branch_id'], fn ($query, $value) => $query->where('e.branch', $value))
            ->when($filters['department_id'], fn ($query, $value) => $query->where('e.dept', $value))
            ->when($filters['employee_id'], fn ($query, $value) => $query->where('e.id', $value))
            ->when($filters['employee_type'], fn ($query, $value) => $query->where('e.employee_type', $value))
            ->when($filters['work_category'], fn ($query, $value) => $query->where('e.work_category', $value))
            ->when($filters['employment_status'] === 'active', fn ($query) => $query->where('e.emrem', 1))
            ->when($filters['employment_status'] === 'inactive', fn ($query) => $query->where(function ($q) {
                $q->whereNull('e.emrem')->orWhere('e.emrem', '<>', 1);
            }))
            ->orderBy('e.lname')
            ->orderBy('e.fname')
            ->get([
                'e.id as employee_id',
                'e.dtrid',
                'e.ecode as employee_code',
                'e.lname',
                'e.fname',
                'e.mname',
                'e.emrem',
                DB::raw("COALESCE(e.employee_type, 'regular') as employee_type"),
                DB::raw("COALESCE(e.work_category, 'office') as work_category"),
                'b.name as branch_name',
                'd.name as department_name',
                DB::raw('COALESCE(p.name, "") as position_name'),
                DB::raw('COALESCE(sg.code, "") as salary_grade'),
                DB::raw('COALESCE(sg.sgamount, 0) as monthly_salary'),
                DB::raw('COALESCE(sg.base_days, 22) as base_days'),
            ]);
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
            ->where('pr.payprd', $filters['period_id'])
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

        if (empty($dtrIds) || ! Schema::hasTable('evaltime')) {
            return $summary;
        }

        $rows = DB::table('evaltime')
            ->whereIn('emdtrid', $dtrIds)
            ->whereDate('ddate', '>=', $from)
            ->whereDate('ddate', '<=', $to)
            ->get(['emdtrid', 'nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm', 'otime', 'nday']);

        foreach ($rows as $row) {
            $dtrId = (int) $row->emdtrid;
            $summary[$dtrId] ??= $this->emptyAttendance();
            $dayValue = is_numeric($row->nday) ? (float) $row->nday : 0.0;

            $summary[$dtrId]['days_present'] += $dayValue;
            $summary[$dtrId]['days_absent'] += $dayValue <= 0 ? 1 : 0;
            $summary[$dtrId]['late_minutes'] += (int) ($row->nlateam ?? 0) + (int) ($row->nlatepm ?? 0);
            $summary[$dtrId]['undertime_minutes'] += (int) ($row->nlateoutam ?? 0) + (int) ($row->nlateoutpm ?? 0);
            $summary[$dtrId]['overtime_hours'] += round(((int) ($row->otime ?? 0)) / 60, 2);
        }

        foreach ($summary as $dtrId => $row) {
            $summary[$dtrId]['days_present'] = round((float) $row['days_present'], 2);
            $summary[$dtrId]['overtime_hours'] = round((float) $row['overtime_hours'], 2);
        }

        return $summary;
    }

    private function emptyAmountBuckets(): array
    {
        return [
            'basic_salary' => 0.0,
            'overtime_pay' => 0.0,
            'holiday_pay' => 0.0,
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
            'cash_advance' => 0.0,
            'loans' => 0.0,
            'retention' => 0.0,
            'other_deductions' => 0.0,
        ];
    }

    private function emptyAttendance(): array
    {
        return [
            'days_present' => 0.0,
            'days_absent' => 0,
            'late_minutes' => 0,
            'undertime_minutes' => 0,
            'overtime_hours' => 0.0,
        ];
    }

    private function earningBucket(string $name): string
    {
        $lower = strtolower($name);

        return match (true) {
            str_contains($lower, 'overtime') || str_contains($lower, ' ot') => 'overtime_pay',
            str_contains($lower, 'holiday') => 'holiday_pay',
            str_contains($lower, 'allowance') => 'allowances',
            str_contains($lower, 'service charge') => 'service_charge',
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
            str_contains($lower, 'sss') => 'sss',
            str_contains($lower, 'phil') => 'philhealth',
            str_contains($lower, 'pag') || str_contains($lower, 'ibig') => 'pagibig',
            str_contains($lower, 'withholding') || str_contains($lower, 'tax') => 'withholding_tax',
            str_contains($lower, 'cash') || str_contains($lower, 'vale') => 'cash_advance',
            str_contains($lower, 'loan') => 'loans',
            str_contains($lower, 'retention') => 'retention',
            str_contains($lower, 'account_charge') || str_contains($lower, 'account charge') => 'other_deductions',
            default => 'other_deductions',
        };
    }

    private function previewRows(array $rows): array
    {
        return array_map(fn (array $row) => [
            'employee_id' => $row['employee_id'],
            'employee_name' => $row['full_name'],
            'department' => $row['department'],
            'payroll_period' => $row['payroll_period'],
            'basic_salary' => $row['basic_salary'],
            'gross_pay' => $row['gross_pay'],
            'total_deductions' => $row['total_deductions'],
            'net_pay' => $row['net_pay'],
        ], $rows);
    }

    private function summary(array $rows): array
    {
        $items = [
            'total_employees' => ['label' => 'Total Employees', 'value' => count($rows), 'money' => false],
            'total_basic_salary' => ['label' => 'Total Basic Salary', 'value' => $this->sum($rows, 'basic_salary'), 'money' => true],
            'total_overtime_pay' => ['label' => 'Total Overtime Pay', 'value' => $this->sum($rows, 'overtime_pay'), 'money' => true],
            'total_benefits_allowances' => ['label' => 'Total Benefits / Allowances', 'value' => $this->sum($rows, 'benefits') + $this->sum($rows, 'allowances'), 'money' => true],
            'total_gross_pay' => ['label' => 'Total Gross Pay', 'value' => $this->sum($rows, 'gross_pay'), 'money' => true],
            'total_deductions' => ['label' => 'Total Deductions', 'value' => $this->sum($rows, 'total_deductions'), 'money' => true],
            'total_net_pay' => ['label' => 'Total Net Pay', 'value' => $this->sum($rows, 'net_pay'), 'money' => true],
            'total_sss' => ['label' => 'Total SSS', 'value' => $this->sum($rows, 'sss'), 'money' => true],
            'total_philhealth' => ['label' => 'Total PhilHealth', 'value' => $this->sum($rows, 'philhealth'), 'money' => true],
            'total_pagibig' => ['label' => 'Total Pag-IBIG', 'value' => $this->sum($rows, 'pagibig'), 'money' => true],
            'total_withholding_tax' => ['label' => 'Total Withholding Tax', 'value' => $this->sum($rows, 'withholding_tax'), 'money' => true],
            'total_cash_advance' => ['label' => 'Total Cash Advance', 'value' => $this->sum($rows, 'cash_advance'), 'money' => true],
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
        if (! empty($filters['date_from']) && ! empty($filters['date_to'])) {
            return [$filters['date_from'], $filters['date_to']];
        }

        $month = (int) $filters['month'];
        $year = (int) $filters['year'];

        return match ((int) $filters['period_id']) {
            1 => [sprintf('%04d-%02d-01', $year, $month), sprintf('%04d-%02d-15', $year, $month)],
            2 => [sprintf('%04d-%02d-16', $year, $month), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)))],
            default => [sprintf('%04d-%02d-01', $year, $month), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)))],
        };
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

    private function periodLabel(array $filters): string
    {
        return sprintf(
            '%s %d - %s',
            date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            $filters['year'],
            $this->payPeriodOptions()[(int) $filters['period_id']] ?? ('Period ' . $filters['period_id'])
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
            'period=%s, coverage=%s to %s, branch=%s, department=%s, employee=%s, employee_type=%s, work_category=%s, employment_status=%s',
            $this->periodLabel($filters),
            $coverageStart,
            $coverageEnd,
            $this->branchLabel($filters['branch_id']),
            $this->departmentLabel($filters['department_id']),
            $filters['employee_id'] ?: 'All Employees',
            $this->employeeTypeLabel($filters['employee_type']),
            $this->workCategoryLabel($filters['work_category']),
            $filters['employment_status']
        );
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
