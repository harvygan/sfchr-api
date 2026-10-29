<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Transactions\Payroll;

use App\Exceptions\ReleasedPayrollLockedException;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\Payroll\PayrollSalaryGenerationService;
use App\Services\System\ActivityLogger;
use App\Support\Payroll\AccountFilterScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollSalaryController extends Controller
{
    private const MODULE_KEY = 'payroll_salary';

    public function __construct(
        private readonly PayrollSalaryGenerationService $payrollSalaryGenerationService,
        private readonly ActivityLogger $activityLogger
    )
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $branches = ComBranch::query()->select('id', 'name', 'account_filter_enabled')->orderBy('name')->get();
        $departments = DepartmentModel::query()->select('id', 'name')->orderBy('name')->get();
        $accountGroups = AccountFilterScope::activeAccounts();

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed payroll salary generation page for generating, downloading, printing, and deleting generated salary payroll.'
        );

        return view('pages.transaction.payroll.salary', compact('branches', 'departments', 'accountGroups'));
    }

    public function load(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, false);
            $dataset = $this->payrollSalaryGenerationService->dataset($filters);

            return response()->json([
                'status' => true,
                'data' => [
                    'columns' => $dataset['columns'],
                    'list' => $dataset['rows'],
                    'grand_total' => $dataset['grand_total_text'],
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first() ?: 'Please check the salary filters.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary load failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to load salary rows.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function plan(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, true);
            $plan = $this->payrollSalaryGenerationService->generationPlan($filters);

            return response()->json([
                'status' => true,
                'data' => $plan,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first() ?: 'Please check the payroll generation filters.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary preflight failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Unable to check released payroll for this cutoff. Please retry or contact an administrator.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, true);
            $result = $this->payrollSalaryGenerationService->generate($filters);
            $filterSummary = $this->describePayrollFilters($filters);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Generated payroll salary: %s; generated employee count=%d.',
                    $filterSummary,
                    (int) ($result['employee_count'] ?? 0)
                ),
                employeeId: $filters['employee_id'] ?? null
            );

            return response()->json([
                'status' => true,
                'message' => sprintf(
                    'Payroll salary generated successfully for %d employee(s).',
                    (int) $result['employee_count']
                ),
                'generated_count' => (int) ($result['employee_count'] ?? 0),
                'skipped_count' => (int) ($result['skipped_count'] ?? 0),
            ]);
        } catch (ReleasedPayrollLockedException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 409);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first() ?: 'Please check the payroll generation filters.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\PDOException $e) {
            logger()->error('Payroll salary generation database error', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'A database error stopped payroll generation. Verify the required payroll migrations; technical details were logged.',
            ], 500);
        } catch (\LogicException|\RuntimeException $e) {
            logger()->warning('Payroll salary generation was blocked', [
                'message' => $e->getMessage(),
                'exception' => get_class($e),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => trim($e->getMessage()) !== ''
                    ? $e->getMessage()
                    : 'Payroll generation was blocked by a payroll requirement.',
            ], 422);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary generation failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'An unexpected server error stopped payroll generation. Technical details were logged.',
            ], 500);
        }
    }

    public function detail(Request $request): JsonResponse
    {
        $request->validate([
            'employee_id' => ['required', 'integer'],
            'column' => ['required', 'string'],
        ]);

        try {
            $filters = $this->validatedFilters($request, false);
            $filters['employee_id'] = (int) $request->employee_id;
            $column = (string) $request->column;

            $data = $this->payrollSalaryGenerationService->detail($filters, $column);

            return response()->json([
                'status' => true,
                'data' => $data,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first() ?: 'Please check the salary filters.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary detail failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Failed to load salary detail.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function breakdown(Request $request): JsonResponse
    {
        return $this->detail($request);
    }

    public function download(Request $request, string $type)
    {
        $filters = $this->validatedFilters($request, false);
        $payload = $this->buildViewPayload($filters);
        $safeType = strtolower($type);

        abort_unless(in_array($safeType, ['csv', 'xls', 'word', 'doc', 'pdf'], true), 404);

        $this->logActivity(
            actionKey: 'download',
            activity: sprintf(
                'Downloaded payroll salary report: format=%s; %s.',
                $safeType,
                $this->describePayrollFilters($filters)
            ),
            employeeId: $filters['employee_id'] ?? null
        );

        return match ($safeType) {
            'csv' => $this->downloadCsv($payload),
            'xls' => $this->downloadHtmlTable($payload, 'application/vnd.ms-excel', 'salary_' . $payload['file_stub'] . '.xls'),
            'word', 'doc' => $this->downloadHtmlTable($payload, 'application/msword', 'salary_' . $payload['file_stub'] . '.doc'),
            'pdf' => $this->downloadPdf($payload),
        };
    }

    public function print(Request $request)
    {
        $filters = $this->validatedFilters($request, false);
        $payload = $this->buildViewPayload($filters);

        $this->logActivity(
            actionKey: 'print',
            activity: sprintf(
                'Printed payroll salary report: %s.',
                $this->describePayrollFilters($filters)
            ),
            employeeId: $filters['employee_id'] ?? null
        );

        return view('pages.transaction.payroll.salary_print', $payload + [
                'download_mode' => false,
                'auto_print' => true,
            ]);
    }

    public function deleteBatch(Request $request): JsonResponse
    {
        try {
            $filters = $this->validatedFilters($request, false);
            $count = $this->payrollSalaryGenerationService->deleteGenerated($filters);
            $filterSummary = $this->describePayrollFilters($filters);

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted generated payroll salary rows: %s; deleted row count=%d.',
                    $filterSummary,
                    $count
                ),
                employeeId: $filters['employee_id'] ?? null
            );

            return response()->json([
                'status' => true,
                'message' => 'Generated salary rows deleted successfully.',
            ]);
        } catch (ReleasedPayrollLockedException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 409);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->validator->errors()->first() ?: 'Please check the salary filters.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            logger()->error('Payroll salary delete failed', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'status' => false,
                'message' => 'Delete failed.',
            ], 500);
        }
    }

    private function validatedFilters(Request $request, bool $includeBaseDates): array
    {
        $coverageType = $request->input('payroll_coverage_type', 'cutoff');
        $rules = [
            'branch' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'account_group' => ['nullable', 'string', 'max:20', Rule::exists('account_groups', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'employee_id' => ['nullable', 'integer'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
            'cutoff' => [
                'required',
                'integer',
                'in:' . ($coverageType === 'weekly' ? '1,2,3,4,5' : '1,2,3'),
            ],
            'payroll_coverage_type' => ['nullable', 'string', 'in:cutoff,weekly,custom'],
            'on_hold' => ['nullable', 'integer', 'in:0,1'],
        ];

        if ($includeBaseDates || in_array($coverageType, ['weekly', 'custom'], true)) {
            $rules['base_date_from'] = ['required', 'date'];
            $rules['base_date_to'] = ['required', 'date', 'after_or_equal:base_date_from'];
            $rules['generate_branch'] = ['nullable', 'integer'];
            $rules['generate_department'] = ['nullable', 'integer'];
            $rules['generate_employee_id'] = ['nullable', 'integer'];
            $rules['generate_employee_ids'] = ['nullable', 'array', 'max:10'];
            $rules['generate_employee_ids.*'] = ['required', 'integer', 'distinct'];
            $rules['skip_released'] = ['nullable', 'boolean'];
        } else {
            $rules['base_date_from'] = ['nullable', 'date'];
            $rules['base_date_to'] = ['nullable', 'date'];
            $rules['generate_branch'] = ['nullable', 'integer'];
            $rules['generate_department'] = ['nullable', 'integer'];
            $rules['generate_employee_id'] = ['nullable', 'integer'];
        }

        $validated = $request->validate($rules);
        $coverageType = $validated['payroll_coverage_type'] ?? 'cutoff';

        return [
            'branch_id' => !empty($validated['generate_branch'])
                ? (int) $validated['generate_branch']
                : (!empty($validated['branch']) ? (int) $validated['branch'] : null),
            'department_id' => !empty($validated['generate_department'])
                ? (int) $validated['generate_department']
                : (!empty($validated['department']) ? (int) $validated['department'] : null),
            'account_group' => AccountFilterScope::normalize(
                ! empty($validated['generate_branch'])
                    ? (int) $validated['generate_branch']
                    : (! empty($validated['branch']) ? (int) $validated['branch'] : null),
                $validated['account_group'] ?? null
            ),
            'employee_id' => !empty($validated['generate_employee_id'])
                ? (int) $validated['generate_employee_id']
                : (!empty($validated['employee_id']) ? (int) $validated['employee_id'] : null),
            'month' => (int) $validated['month'],
            'year' => (int) $validated['year'],
            'cutoff' => (int) $validated['cutoff'],
            'payroll_coverage_type' => $coverageType,
            'on_hold' => isset($validated['on_hold']) ? (int) $validated['on_hold'] : 0,
            'base_date_from' => $validated['base_date_from'] ?? null,
            'base_date_to' => $validated['base_date_to'] ?? null,
            'employee_ids' => isset($validated['generate_employee_ids'])
                ? array_values(array_map('intval', $validated['generate_employee_ids']))
                : null,
            'skip_released' => (bool) ($validated['skip_released'] ?? false),
        ];
    }

    private function buildViewPayload(array $filters): array
    {
        $dataset = $this->payrollSalaryGenerationService->dataset($filters);
        [$from, $to] = $this->payrollSalaryGenerationService->resolveRange(
            $filters['month'],
            $filters['year'],
            $filters['cutoff'],
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $filters['payroll_coverage_type'] ?? 'cutoff'
        );

        $branchName = $this->resolveBranchName($filters['branch_id'] ?? null);
        $departmentName = $this->resolveDepartmentName($filters['department_id'] ?? null);

        return [
            'columns' => $dataset['columns'],
            'rows' => $dataset['rows'],
            'grand_total' => $dataset['grand_total'],
            'grand_total_text' => $dataset['grand_total_text'],
            'month_label' => date('F', strtotime(sprintf('%04d-%02d-01', $filters['year'], $filters['month']))),
            'year' => $filters['year'],
            'cutoff' => $filters['cutoff'],
            'cutoff_label' => $this->cutoffLabel(
                $filters['cutoff'],
                $filters['payroll_coverage_type'] ?? 'cutoff'
            ),
            'coverage_type' => $filters['payroll_coverage_type'] ?? 'cutoff',
            'coverage_label' => $this->coverageLabel($filters['payroll_coverage_type'] ?? 'cutoff'),
            'range_from' => $from,
            'range_to' => $to,
            'branch_name' => $branchName,
            'department_name' => $departmentName,
            'on_hold' => $filters['on_hold'],
            'file_stub' => sprintf(
                '%04d_%02d_%s_%s_to_%s_cutoff_%d_hold_%d',
                $filters['year'],
                $filters['month'],
                $filters['payroll_coverage_type'] ?? 'cutoff',
                str_replace('-', '', $from),
                str_replace('-', '', $to),
                $filters['cutoff'],
                $filters['on_hold']
            ),
        ];
    }

    private function downloadCsv(array $payload)
    {
        $filename = 'salary_' . $payload['file_stub'] . '.csv';

        return response()->streamDownload(function () use ($payload) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['Generate Salary']);
            fputcsv($out, ['Branch', $payload['branch_name']]);
            fputcsv($out, ['Department', $payload['department_name']]);
            fputcsv($out, ['Month', $payload['month_label']]);
            fputcsv($out, ['Year', $payload['year']]);
            fputcsv($out, ['Cutoff', $payload['cutoff_label']]);
            fputcsv($out, ['Coverage Type', $payload['coverage_label']]);
            fputcsv($out, ['On Hold', $payload['on_hold'] ? 'Yes' : 'No']);
            fputcsv($out, ['Range', $payload['range_from'] . ' to ' . $payload['range_to']]);
            fputcsv($out, []);

            $header = ['No.', 'Name'];
            foreach ($payload['columns'] as $column) {
                $header[] = $column['label'];
            }
            $header[] = 'Total';
            fputcsv($out, $header);

            foreach ($payload['rows'] as $row) {
                $line = [$row['no'], $row['employee_name']];
                foreach ($payload['columns'] as $column) {
                    $line[] = number_format((float) ($row['amounts'][$column['key']] ?? 0), 2, '.', '');
                }
                $line[] = number_format((float) ($row['total'] ?? 0), 2, '.', '');
                fputcsv($out, $line);
            }

            $footer = array_fill(0, count($payload['columns']) + 1, '');
            $footer[0] = 'Grand Total';
            $footer[] = number_format((float) $payload['grand_total'], 2, '.', '');
            fputcsv($out, $footer);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function downloadHtmlTable(array $payload, string $contentType, string $filename)
    {
        $html = view('pages.transaction.payroll.salary_print', $payload + [
                'download_mode' => true,
                'auto_print' => false,
            ])->render();

        return response($html)
            ->header('Content-Type', $contentType . '; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }

    private function downloadPdf(array $payload)
    {
        if (class_exists('Dompdf\\Dompdf')) {
            $html = view('pages.transaction.payroll.salary_print', $payload + [
                    'download_mode' => true,
                    'auto_print' => false,
                ])->render();

            $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => true]);
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            return response($dompdf->output())
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="salary_' . $payload['file_stub'] . '.pdf"');
        }

        $html = view('pages.transaction.payroll.salary_print', $payload + [
                'download_mode' => true,
                'auto_print' => false,
            ])->render();

        return response($html)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="salary_' . $payload['file_stub'] . '.pdf"');
    }

    private function describePayrollFilters(array $filters): string
    {
        [$rangeFrom, $rangeTo] = $this->payrollSalaryGenerationService->resolveRange(
            (int) $filters['month'],
            (int) $filters['year'],
            (int) $filters['cutoff'],
            $filters['base_date_from'] ?? null,
            $filters['base_date_to'] ?? null,
            $filters['payroll_coverage_type'] ?? 'cutoff'
        );

        return sprintf(
            'period=%s %d, cutoff=%s, coverage=%s, range=%s to %s, branch=%s, department=%s, account=%s, employee=%s, on_hold=%s',
            date('F', strtotime(sprintf('%04d-%02d-01', (int) $filters['year'], (int) $filters['month']))),
            (int) $filters['year'],
            $this->cutoffLabel(
                (int) $filters['cutoff'],
                $filters['payroll_coverage_type'] ?? 'cutoff'
            ),
            $this->coverageLabel($filters['payroll_coverage_type'] ?? 'cutoff'),
            $rangeFrom,
            $rangeTo,
            $this->formatBranchReference($filters['branch_id'] ?? null),
            $this->formatDepartmentReference($filters['department_id'] ?? null),
            $filters['account_group'] ?? 'All Accounts',
            $this->formatEmployeeReference($filters['employee_id'] ?? null),
            ((int) ($filters['on_hold'] ?? 0) === 1) ? 'Yes' : 'No'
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

        return match ($cutoff) {
            1 => '15th of the Month',
            2 => '30th of the Month',
            3 => '15th & 30th of the Month',
            default => 'Unknown Cutoff',
        };
    }

    private function coverageLabel(string $coverageType): string
    {
        return match ($coverageType) {
            'weekly' => 'Weekly',
            'custom' => 'Custom Date Range',
            default => 'Regular Cut-Off',
        };
    }

    private function resolveBranchName(?int $branchId): string
    {
        if (empty($branchId)) {
            return 'All Branch';
        }

        return ComBranch::query()
            ->where('id', $branchId)
            ->value('name') ?? 'Unknown Branch';
    }

    private function resolveDepartmentName(?int $departmentId): string
    {
        if (empty($departmentId)) {
            return 'All Department';
        }

        return DepartmentModel::query()
            ->where('id', $departmentId)
            ->value('name') ?? 'Unknown Department';
    }

    private function formatBranchReference(?int $branchId): string
    {
        if (empty($branchId)) {
            return 'All Branch';
        }

        return sprintf(
            'id=%d, name=%s',
            $branchId,
            $this->formatAuditValue($this->resolveBranchName($branchId))
        );
    }

    private function formatDepartmentReference(?int $departmentId): string
    {
        if (empty($departmentId)) {
            return 'All Department';
        }

        return sprintf(
            'id=%d, name=%s',
            $departmentId,
            $this->formatAuditValue($this->resolveDepartmentName($departmentId))
        );
    }

    private function formatEmployeeReference(?int $employeeId): string
    {
        if (empty($employeeId)) {
            return 'All Employees';
        }

        $employee = EmployeeModel::query()
            ->select('id', 'ecode', 'lname', 'fname', 'mname')
            ->find($employeeId);

        if (! $employee) {
            return sprintf(
                'id=%d, ecode=Unknown, name=Unknown',
                $employeeId
            );
        }

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode),
            $this->formatAuditValue($this->buildEmployeeName($employee))
        );
    }

    private function buildEmployeeName(EmployeeModel $employee): string
    {
        $last = trim((string) $employee->lname);
        $first = trim((string) $employee->fname);
        $middle = trim((string) $employee->mname);

        $givenNames = trim($first . ' ' . $middle);

        if ($last !== '' && $givenNames !== '') {
            return $last . ', ' . $givenNames;
        }

        return trim($last . ' ' . $givenNames);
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
            // Keep logging non-blocking so payroll salary actions still work.
        }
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
