<?php

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Payroll\OtherBenefitsGenerationService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OtherBenefitsController extends Controller
{
    private const MODULE_KEY = 'other_benefits';

    public function __construct(
        private OtherBenefitsGenerationService $generationService,
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('permission:view payroll other benefits')->only([
            'index',
            'branches',
            'departments',
            'load',
        ]);

        $this->middleware('permission:create payroll other benefits')->only([
            'store',
            'previewAmount',
        ]);

        $this->middleware('permission:download payroll other benefits')->only([
            'download',
        ]);

        $this->middleware('permission:print payroll other benefits')->only([
            'print',
        ]);
    }

    public function index(): View
    {
        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed payroll other benefits generation page.'
        );

        return view('pages.transaction.payroll.other_benefits');
    }

    public function branches(): JsonResponse
    {
        $branches = ComBranch::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $branches]);
    }

    public function departments(): JsonResponse
    {
        $departments = DepartmentModel::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $departments]);
    }

    public function load(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request, false);
        $dataset = $this->generationService->dataset($filters);

        return response()->json([
            'status' => true,
            'data' => [
                'columns' => $dataset['columns'],
                'rows' => $dataset['rows'],
                'grand_total' => $dataset['grand_total_text'],
            ],
        ]);
    }

    public function previewAmount(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request, false);
        $meta = $this->generationService->typeMeta($filters['type']);

        if (! $filters['generate_employee_id'] || ! in_array($meta['key'], ['13th', '14th'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Select one employee and choose 13th or 14th Month Pay to preview an amount.',
            ], 422);
        }

        return response()->json([
            'status' => true,
            'data' => ['amount' => $this->generationService->previewAmount($filters)],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, true);
            $result = $this->generationService->generate($filters);
            $meta = $this->generationService->typeMeta($filters['type']);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Generated payroll other benefits: type=%s, month=%02d, year=%d, schedule=%s, payroll_period=%s, branch=%s, department=%s, employee=%s, on_hold=%s, for_regular=%s, for_probationary=%s, base_on=%s, benefit_amount_override=%s, bonus_enabled=%s, bonus_amount=%s, with_tax=%s, matched_employees=%d, eligible_employees=%d, rows_written=%d, skipped_released=%d, skipped_legacy=%d.',
                    $meta['label'],
                    $filters['month'],
                    $filters['year'],
                    $filters['payroll_schedule_label'],
                    $filters['payroll_period_label'],
                    $this->branchAuditLabel($filters['branch_id']),
                    $this->departmentAuditLabel($filters['department_id']),
                    $this->employeeAuditLabel($filters['generate_employee_id']),
                    $this->yesNoLabel((int) $filters['on_hold']),
                    $this->yesNoLabel((int) $filters['for_regular']),
                    $this->yesNoLabel((int) $filters['for_probationary']),
                    $filters['base_on'],
                    $filters['benefit_amount_override'] === null
                        ? 'automatic'
                        : number_format((float) $filters['benefit_amount_override'], 2, '.', ''),
                    $this->yesNoLabel((int) $filters['bonus_enabled']),
                    number_format((float) $filters['bonus_amount'], 2, '.', ''),
                    $this->yesNoLabel((int) $filters['with_tax']),
                    $result['employee_count'],
                    $result['eligible_count'],
                    $result['row_count'],
                    $result['skipped_released_count'],
                    $result['skipped_legacy_count']
                ),
                employeeId: $filters['generate_employee_id']
            );

            return response()->json([
                'status' => true,
                'message' => sprintf(
                    '%s generated. Matched employees: %d. Eligible employees: %d. Rows written: %d. Skipped because already released: %d. Skipped for older unmarked rows needing review: %d.',
                    $meta['label'],
                    $result['employee_count'],
                    $result['eligible_count'],
                    $result['row_count'],
                    $result['skipped_released_count'],
                    $result['skipped_legacy_count'],
                ),
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => collect($e->errors())->flatten()->first() ?? 'The selected payroll schedule is invalid.',
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Generate failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function print(Request $request): View
    {
        $filters = $this->validatedFilters($request, false);
        $dataset = $this->generationService->dataset($filters);
        $meta = $this->generationService->typeMeta($filters['type']);

        $this->logActivity(
            actionKey: 'print',
            activity: sprintf(
                'Printed payroll other benefits report: type=%s, month=%02d, year=%d, schedule=%s, payroll_period=%s, branch=%s, department=%s, employee=%s, on_hold=%s, rows=%d, grand_total=%s.',
                $meta['label'],
                $filters['month'],
                $filters['year'],
                $filters['payroll_schedule_label'],
                $filters['payroll_period_label'],
                $this->branchAuditLabel($filters['branch_id']),
                $this->departmentAuditLabel($filters['department_id']),
                $this->employeeAuditLabel($filters['generate_employee_id']),
                $this->yesNoLabel((int) $filters['on_hold']),
                count($dataset['rows']),
                $dataset['grand_total_text']
            ),
            employeeId: $filters['generate_employee_id']
        );

        return view('pages.transaction.payroll.other_benefits_print', [
            'columns' => $dataset['columns'],
            'rows' => $dataset['rows'],
            'grandTotal' => $dataset['grand_total_text'],
            'filters' => $filters,
            'typeLabel' => $meta['label'],
        ]);
    }

    public function download(Request $request, string $type)
    {
        $filters = $this->validatedFilters($request, false);
        $dataset = $this->generationService->dataset($filters);
        $meta = $this->generationService->typeMeta($filters['type']);
        $downloadType = strtolower(trim($type));
        $filenameBase = sprintf(
            'other-benefits-%s-%04d-%02d-%s-%d',
            Str::slug($meta['label']),
            $filters['year'],
            $filters['month'],
            $filters['payroll_coverage_type'],
            $filters['cutoff']
        );

        if (!in_array($downloadType, ['csv', 'xls', 'word', 'pdf'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid download type.',
            ], 422);
        }

        $this->logActivity(
            actionKey: 'download',
            activity: sprintf(
                'Downloaded payroll other benefits report: type=%s, format=%s, month=%02d, year=%d, schedule=%s, payroll_period=%s, branch=%s, department=%s, employee=%s, on_hold=%s, rows=%d, grand_total=%s.',
                $meta['label'],
                strtoupper($downloadType),
                $filters['month'],
                $filters['year'],
                $filters['payroll_schedule_label'],
                $filters['payroll_period_label'],
                $this->branchAuditLabel($filters['branch_id']),
                $this->departmentAuditLabel($filters['department_id']),
                $this->employeeAuditLabel($filters['generate_employee_id']),
                $this->yesNoLabel((int) $filters['on_hold']),
                count($dataset['rows']),
                $dataset['grand_total_text']
            ),
            employeeId: $filters['generate_employee_id']
        );

        return match ($downloadType) {
            'csv' => $this->downloadCsv($dataset['columns'], $dataset['rows'], $dataset['grand_total_text'], $meta['label'], $filenameBase . '.csv'),
            'xls', 'word', 'pdf' => response()->view('pages.transaction.payroll.other_benefits_print', [
                'columns' => $dataset['columns'],
                'rows' => $dataset['rows'],
                'grandTotal' => $dataset['grand_total_text'],
                'filters' => $filters,
                'typeLabel' => $meta['label'],
                'downloadMode' => $downloadType,
            ], 200, $this->downloadHeaders($downloadType, $filenameBase . '.' . $this->extensionFor($downloadType))),
        };
    }

    private function validatedFilters(Request $request, bool $strict): array
    {
        $coverageType = (string) $request->input('payroll_coverage_type', 'cutoff');
        $allowedPeriods = $coverageType === 'weekly' ? [1, 2, 3, 4, 5] : [1, 2, 3];

        $validated = $request->validate([
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'month' => [$strict ? 'required' : 'nullable', 'integer', 'between:1,12'],
            'year' => [$strict ? 'required' : 'nullable', 'integer', 'min:2000', 'max:2100'],
            'type' => [$strict ? 'required' : 'nullable', 'string', 'in:bonus,13th,14th'],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly'],
            'cutoff' => [$strict ? 'required' : 'nullable', 'integer', Rule::in($allowedPeriods)],
            'on_hold' => ['nullable', 'integer', 'in:0,1'],
            'generate_employee_id' => ['nullable', 'integer'],
            'for_regular' => ['nullable', 'integer', 'in:0,1'],
            'for_probationary' => ['nullable', 'integer', 'in:0,1'],
            'base_on' => [$strict ? 'required' : 'nullable', 'string', 'in:full,half'],
            'benefit_amount_override' => ['nullable', 'numeric', 'min:0'],
            'bonus_enabled' => ['nullable', 'integer', 'in:0,1'],
            'bonus_amount' => ['nullable', 'numeric', 'min:0'],
            'with_tax' => ['nullable', 'integer', 'in:0,1'],
        ]);

        $month = (int) ($validated['month'] ?? date('n'));
        $year = (int) ($validated['year'] ?? date('Y'));
        $type = (string) ($validated['type'] ?? 'bonus');
        $coverageType = (string) ($validated['payroll_coverage_type'] ?? 'cutoff');
        $cutoff = (int) ($validated['cutoff'] ?? 1);
        $coverage = $this->coverageDates($year, $month, $coverageType, $cutoff);
        $meta = $this->generationService->typeMeta($type);
        $bonusAmount = round((float) ($validated['bonus_amount'] ?? 0), 2);
        if ($strict && $meta['key'] === 'bonus' && $bonusAmount <= 0) {
            throw ValidationException::withMessages([
                'bonus_amount' => 'Enter a bonus amount greater than zero. Salary is not added to this amount.',
            ]);
        }
        $generateEmployeeId = isset($validated['generate_employee_id']) && $validated['generate_employee_id'] !== null && $validated['generate_employee_id'] !== ''
            ? (int) $validated['generate_employee_id']
            : null;
        $benefitAmountOverride = isset($validated['benefit_amount_override']) && $validated['benefit_amount_override'] !== ''
            ? round((float) $validated['benefit_amount_override'], 2)
            : null;
        if ($strict && $generateEmployeeId && in_array($meta['key'], ['13th', '14th'], true) && $benefitAmountOverride === null) {
            throw ValidationException::withMessages([
                'benefit_amount_override' => 'Wait for the calculated amount, or enter an amount before generating.',
            ]);
        }
        $bonusEnabled = $meta['key'] === 'bonus' && $bonusAmount > 0 ? 1 : 0;

        return [
            'branch_id' => isset($validated['branch']) && $validated['branch'] !== null && $validated['branch'] !== ''
                ? (int) $validated['branch']
                : null,
            'department_id' => isset($validated['department']) && $validated['department'] !== null && $validated['department'] !== ''
                ? (int) $validated['department']
                : null,
            'month' => $month,
            'year' => $year,
            'type' => $type,
            'payroll_coverage_type' => $coverageType,
            'cutoff' => $cutoff,
            'base_date_from' => $coverage['from'],
            'base_date_to' => $coverage['to'],
            'payroll_schedule_label' => $coverageType === 'weekly' ? 'Weekly' : 'Regular Cut-Off',
            'payroll_period_label' => $this->payrollPeriodLabel($coverageType, $cutoff),
            'on_hold' => (int) ($validated['on_hold'] ?? 0),
            'run_type' => (int) $meta['run_type'],
            'generate_employee_id' => $generateEmployeeId,
            'for_regular' => (int) ($validated['for_regular'] ?? 1),
            'for_probationary' => (int) ($validated['for_probationary'] ?? 0),
            'base_on' => (string) ($validated['base_on'] ?? 'full'),
            'benefit_amount_override' => $benefitAmountOverride,
            'bonus_enabled' => $bonusEnabled,
            'bonus_amount' => $bonusEnabled === 1 ? $bonusAmount : 0.0,
            'with_tax' => (int) ($validated['with_tax'] ?? 0),
        ];
    }

    private function coverageDates(int $year, int $month, string $coverageType, int $period): array
    {
        $monthStart = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $daysInMonth = (int) $monthStart->format('t');

        if ($coverageType === 'weekly') {
            $startDay = (($period - 1) * 7) + 1;
            if ($startDay > $daysInMonth) {
                throw ValidationException::withMessages([
                    'cutoff' => 'The selected month does not have a 5th payroll week.',
                ]);
            }
            $endDay = min($startDay + 6, $daysInMonth);
        } elseif ($period === 1) {
            $startDay = 1;
            $endDay = 15;
        } elseif ($period === 2) {
            $startDay = 16;
            $endDay = $daysInMonth;
        } else {
            $startDay = 1;
            $endDay = $daysInMonth;
        }

        return [
            'from' => $monthStart->setDate($year, $month, $startDay)->format('Y-m-d'),
            'to' => $monthStart->setDate($year, $month, $endDay)->format('Y-m-d'),
        ];
    }

    private function payrollPeriodLabel(string $coverageType, int $period): string
    {
        if ($coverageType === 'weekly') {
            return match ($period) {
                1 => '1st Week',
                2 => '2nd Week',
                3 => '3rd Week',
                4 => '4th Week',
                5 => '5th Week',
                default => 'Unknown Week',
            };
        }

        return [
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
        ][$period] ?? 'Unknown Payroll Period';
    }

    private function downloadCsv(array $columns, array $rows, string $grandTotal, string $typeLabel, string $filename)
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return Response::stream(function () use ($columns, $rows, $grandTotal, $typeLabel): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [$typeLabel]);

            $header = ['No.', 'Name'];
            foreach ($columns as $column) {
                $header[] = $column['label'];
            }
            $header[] = 'Total';
            fputcsv($handle, $header);

            foreach ($rows as $row) {
                $csvRow = [
                    $row['no'],
                    $row['employee_name'],
                ];
                foreach ($columns as $column) {
                    $csvRow[] = number_format((float) ($row['cells'][$column['key']]['amount'] ?? 0), 2, '.', '');
                }
                $csvRow[] = number_format((float) $row['total'], 2, '.', '');
                fputcsv($handle, $csvRow);
            }

            $footer = ['', 'Grand Total'];
            foreach ($columns as $column) {
                $footer[] = '';
            }
            $footer[] = $grandTotal;
            fputcsv($handle, $footer);
            fclose($handle);
        }, 200, $headers);
    }

    private function downloadHeaders(string $type, string $filename): array
    {
        $contentType = match ($type) {
            'xls' => 'application/vnd.ms-excel; charset=UTF-8',
            'word' => 'application/msword; charset=UTF-8',
            'pdf' => 'application/pdf; charset=UTF-8',
            default => 'text/html; charset=UTF-8',
        };

        return [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];
    }

    private function extensionFor(string $type): string
    {
        return match ($type) {
            'xls' => 'xls',
            'word' => 'doc',
            'pdf' => 'pdf',
            default => 'html',
        };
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
        } catch (\Throwable $e) {
            // keep non-blocking logging behavior consistent with existing controller pattern
        }
    }

    private function branchAuditLabel(?int $branchId): string
    {
        if (!$branchId) {
            return 'all';
        }

        $branch = ComBranch::query()
            ->select('id', 'name')
            ->find($branchId);

        if (!$branch) {
            return 'id=' . $branchId . ', name=Unknown';
        }

        return sprintf(
            'id=%d, name=%s',
            (int) $branch->id,
            $branch->name ?: 'Unknown'
        );
    }

    private function departmentAuditLabel(?int $departmentId): string
    {
        if (!$departmentId) {
            return 'all';
        }

        $department = DepartmentModel::query()
            ->select('id', 'name')
            ->find($departmentId);

        if (!$department) {
            return 'id=' . $departmentId . ', name=Unknown';
        }

        return sprintf(
            'id=%d, name=%s',
            (int) $department->id,
            $department->name ?: 'Unknown'
        );
    }

    private function employeeAuditLabel(?int $employeeId): string
    {
        if (!$employeeId) {
            return 'batch';
        }

        $employee = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->find($employeeId);

        if (!$employee) {
            return 'id=' . $employeeId . ', emp_id=Unknown, name=Unknown';
        }

        $middle = trim((string) ($employee->mname ?? ''));
        $fullName = trim(
            (string) ($employee->lname ?? '') . ', ' .
            (string) ($employee->fname ?? '') .
            ($middle !== '' ? ' ' . $middle : '')
        );

        return sprintf(
            'id=%d, emp_id=%s, name=%s',
            (int) $employee->id,
            $employee->ecode ?: 'Unknown',
            $fullName !== '' ? $fullName : 'Unknown'
        );
    }

    private function yesNoLabel(int $value): string
    {
        return $value === 1 ? 'yes' : 'no';
    }
}
