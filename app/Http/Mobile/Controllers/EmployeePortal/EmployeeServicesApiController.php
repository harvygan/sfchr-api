<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Models\EvalTime;
use App\Models\UserManagement\UserModel;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Mobile adapters for employee self-service pages that already have web JSON
 * actions. The adapters bind those actions to the token employee, remove web
 * storage paths, and return a mobile-owned envelope.
 */
final class EmployeeServicesApiController
{
    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly EmployeePortalJsonResponder $responder,
        private readonly MemoRestrictionService $memoRestrictionService,
    ) {}

    public function pages(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $user = $this->contextResolver->requireUser($request);
            $this->contextResolver->requireEmployee($request);
            $accountAvailable = $this->employeeAccountIsAvailable($request);

            $canView = [
                // Match the employee ribbon's @can gates. Web routes may be
                // reachable by URL, but the employee menu only exposes these
                // services when their matching view permission is assigned.
                'announcements' => $accountAvailable
                    && $user->can('view employee announcements') === true,
                // Memos remain visible to employees whose account is under
                // restriction, just as the web memo route does; the page still
                // requires the employee-menu permission.
                'memos' => $user->can('view employee memos') === true,
                'issued-items' => $accountAvailable
                    && $user->can('view employee issued items') === true,
                'payables' => $accountAvailable && $user->can('view employee payables') === true,
                'government-loans' => $accountAvailable
                    && $user->can('employee government loan view') === true,
                'retention' => $accountAvailable && $user->can('view employee retention') === true,
                'authorization-to-deduct' => $accountAvailable && $this->hasAnyPermission($user, [
                    'employee retention approvals view',
                    'employee general charge approvals view',
                ]),
                // The source Employee Payslip page is permission-gated. Mobile
                // follows that same permission instead of requiring an API-only
                // feature flag that can hide an otherwise available service.
                'payslips' => $accountAvailable
                    && $user->can('employee payslip.view') === true,
                // Match employee_page/my-dtr's web permission gate.
                'mydtr' => $accountAvailable
                    && $user->can('employee_page.mydtr.view') === true,
            ];

            $titles = [
                'announcements' => 'Announcements',
                'memos' => 'Memos',
                'issued-items' => 'Issued Items',
                'payables' => 'Payables',
                'government-loans' => 'Government Loans',
                'retention' => 'Retention',
                'authorization-to-deduct' => 'Authorization to Deduct',
                'payslips' => 'Payslip',
                'mydtr' => 'MyDTR',
            ];
            $items = [];
            foreach ($titles as $service => $title) {
                if ($canView[$service] === true) {
                    $items[] = ['service' => $service, 'title' => $title];
                }
            }

            return ['items' => $items];
        });
    }

    /**
     * Authenticated employee dashboard data, calculated with the same salary
     * and late-evaluation rules as EmployeeDashboardController.
     */
    public function dashboard(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $employee = $this->contextResolver->requireEmployee($request);
            $validated = $request->validate([
                'weekly_period' => ['nullable', 'date_format:Y-m-d'],
                'monthly_month' => ['nullable', 'integer', 'min:1', 'max:12'],
                'yearly_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            ]);

            $employee->loadMissing(['department', 'branchDetail', 'position', 'salary.salaryGrade']);
            $now = now();
            $selectedMonth = (int) ($validated['monthly_month'] ?? $now->month);
            if ($selectedMonth < 1 || $selectedMonth > 12) $selectedMonth = $now->month;
            $monthDate = Carbon::create($now->year, $selectedMonth, 1)->startOfMonth();

            $evalDates = $employee->evalTimes()->orderByDesc('ddate')->get(['ddate'])
                ->map(fn (EvalTime $row): Carbon => Carbon::parse($row->ddate)->startOfDay())->values();
            $monthStart = $monthDate->copy()->startOfMonth();
            $firstWeekStart = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
            if ($firstWeekStart->lt($monthStart)) $firstWeekStart->addWeek();
            $lastWeekStart = $monthDate->copy()->endOfMonth()->startOfWeek(Carbon::MONDAY);
            $weeks = [];
            for ($weekStart = $firstWeekStart->copy(); $weekStart->lte($lastWeekStart); $weekStart->addWeek()) {
                $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
                $weeks[] = ['value' => $weekStart->toDateString(), 'label' => $weekStart->format('M d').' - '.$weekEnd->format('M d, Y')];
            }
            $weekValues = array_column($weeks, 'value');
            $selectedWeek = (string) ($validated['weekly_period'] ?? '');
            if (! in_array($selectedWeek, $weekValues, true)) {
                $currentWeek = $now->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
                $selectedWeek = in_array($currentWeek, $weekValues, true) ? $currentWeek : (string) ($weekValues[0] ?? '');
            }
            // The web dashboard parses its empty selection as "now" when a
            // selected month contains no complete Monday-to-Sunday week.
            $weekStart = Carbon::parse($selectedWeek !== '' ? $selectedWeek : $now->toDateString())->startOfDay();
            $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);

            $years = $evalDates->map(fn (Carbon $date): int => $date->year)->unique()->values()->all();
            if ($years === []) $years = [$now->year];
            $selectedYear = (int) ($validated['yearly_year'] ?? $years[0]);
            if (! in_array($selectedYear, $years, true)) $selectedYear = (int) $years[0];

            $lateRows = fn () => $employee->evalTimes()->where(function ($query): void {
                $query->where('nlateam', '>', 0)->orWhere('nlateoutam', '>', 0)
                    ->orWhere('nlatepm', '>', 0)->orWhere('nlateoutpm', '>', 0);
            });
            $summarize = function ($rows): array {
                $items = $rows->get(['nlateam', 'nlateoutam', 'nlatepm', 'nlateoutpm']);
                return ['count' => $items->count(), 'minutes' => (int) $items->sum(fn (EvalTime $row): int =>
                    (int) ($row->nlateam ?? 0) + (int) ($row->nlateoutam ?? 0) + (int) ($row->nlatepm ?? 0) + (int) ($row->nlateoutpm ?? 0))];
            };
            $weekly = $summarize($lateRows()->whereBetween('ddate', [$weekStart->toDateString(), $weekEnd->toDateString()]));
            $monthly = $summarize($lateRows()->whereMonth('ddate', $monthDate->month)->whereYear('ddate', $monthDate->year));
            $yearly = $summarize($lateRows()->whereYear('ddate', $selectedYear));

            $salaryGrade = $employee->salary?->salaryGrade;
            $salaryAmount = (float) ($salaryGrade?->sgamount ?? 0);
            $branch = $employee->branchDetail;
            $position = $employee->displayPositionTitle();

            return [
                'employee' => [
                    'position' => $position === '—' ? null : $position,
                    'branch' => $branch?->name,
                ],
                'salary' => [
                    'amount' => $salaryAmount,
                    'salary_grade_code' => $salaryGrade?->code,
                    'assigned' => $salaryAmount > 0,
                    'status' => $salaryAmount > 0 ? 'active' : 'pending',
                ],
                'late' => [
                    'weekly' => $weekly + ['period' => $weekStart?->toDateString(), 'label' => $weekStart ? $weekStart->format('M d').' - '.$weekEnd->format('M d, Y') : null],
                    'monthly' => $monthly + ['month' => $selectedMonth, 'year' => $now->year, 'label' => $monthDate->format('F Y')],
                    'yearly' => $yearly + ['year' => $selectedYear, 'label' => (string) $selectedYear],
                    'filters' => [
                        'weeks' => $weeks,
                        'months' => collect(range(1, 12))->map(fn (int $number): array => ['value' => $number, 'label' => Carbon::create($now->year, $number, 1)->format('F')])->all(),
                        'years' => array_map(fn (int $year): array => ['value' => $year, 'label' => (string) $year], $years),
                        'weekly_period' => $selectedWeek,
                        'monthly_month' => $selectedMonth,
                        'yearly_year' => $selectedYear,
                    ],
                ],
            ];
        });
    }

    /** Reuse SFCHR's authenticated employee profile-photo upload and storage rules. */
    public function updateProfilePhoto(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            // The source profile-photo route is protected by employee.context
            // only; it is intentionally available even when account services
            // are restricted, matching the web profile page.
            $this->contextResolver->requireEmployee($request);
            $body = $this->invokeBody(
                $request,
                \App\Http\Controllers\Employee_Pages\EmployeeProfileController::class,
                'updatePhoto',
            );

            return [
                'photo_url' => $body['photo_url'] ?? null,
                'message' => $body['message'] ?? 'Profile photo updated successfully.',
            ];
        });
    }

    public function announcements(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee announcements');
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeAnnouncementController::class, 'list');
            $rows = $payload['announcements'] ?? [];
            [$items, $pagination] = $this->paginate(is_array($rows) ? $rows : [], $request);

            return [
                'items' => array_map(fn (array $row): array => $this->announcementDto($row), $items),
                'has_unseen' => (bool) ($payload['has_unseen'] ?? false),
                'pagination' => $pagination,
            ];
        });
    }

    public function announcement(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee announcements');
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeAnnouncementController::class, 'show', ['id' => $id]);
            $row = $payload['announcement'] ?? null;
            if (! is_array($row)) throw new ModelNotFoundException();

            return ['item' => $this->announcementDto($row)];
        });
    }

    public function announcementAttachment(Request $request, int $announcement, int $attachment): Response
    {
        return $this->download($request, \App\Http\Controllers\Employee_Pages\EmployeeAnnouncementController::class, 'attachment', [
            'announcement' => $announcement,
            'attachment' => $attachment,
        ], permission: 'view employee announcements');
    }

    public function memos(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertPermission($request, 'view employee memos');
            $this->contextResolver->requireEmployee($request);
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeMemoController::class, 'list');
            $validated = $request->validate(['search' => ['nullable', 'string', 'max:180']]);
            $rows = is_array($payload['memos'] ?? null) ? $payload['memos'] : [];
            $search = trim((string) ($validated['search'] ?? ''));
            if ($search !== '') {
                $needle = function_exists('mb_strtolower') ? mb_strtolower($search) : strtolower($search);
                $rows = array_values(array_filter($rows, static function ($row) use ($needle): bool {
                    if (! is_array($row)) return false;
                    $text = implode(' ', array_map(
                        static fn ($value): string => is_scalar($value) ? (string) $value : '',
                        [
                            $row['title'] ?? '',
                            $row['description'] ?? '',
                            $row['severity_name'] ?? '',
                            $row['offense_category_name'] ?? '',
                            $row['assigned_by_name'] ?? '',
                            $row['effective_status'] ?? '',
                        ],
                    ));
                    $haystack = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
                    return str_contains($haystack, $needle);
                }));
            }
            [$items, $pagination] = $this->paginate($rows, $request);

            return [
                'items' => array_map(fn (array $row): array => $this->memoDto($row), $items),
                'pagination' => $pagination,
                'action_required_memo_id' => $payload['action_required_memo_id'] ?? null,
                'categories' => $this->pickRows($payload['categories'] ?? [], ['id', 'name']),
                'severity_levels' => $this->pickRows($payload['severity_levels'] ?? [], ['id', 'name', 'color']),
            ];
        });
    }

    public function memo(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermission($request, 'view employee memos');
            $this->contextResolver->requireEmployee($request);
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeMemoController::class, 'list');
            foreach (($payload['memos'] ?? []) as $row) {
                if (is_array($row) && (int) ($row['id'] ?? 0) === $id) {
                    return ['item' => $this->memoDto($row)];
                }
            }
            throw new ModelNotFoundException();
        });
    }

    public function acknowledgeMemo(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermission($request, 'view employee memos');
            $this->contextResolver->requireEmployee($request);
            $request->merge(['memo_id' => $id]);
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeMemoController::class, 'acknowledge');
            return ['message' => (string) ($payload['message'] ?? 'Memo acknowledged.')];
        });
    }

    public function respondToMemo(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermission($request, 'view employee memos');
            $this->contextResolver->requireEmployee($request);
            $request->merge(['memo_id' => $id]);
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeMemoController::class, 'respond');
            return ['message' => (string) ($payload['message'] ?? 'Memo response submitted.')];
        });
    }

    public function memoAttachment(Request $request, int $memo, int $attachment): Response
    {
        return $this->download($request, \App\Http\Controllers\Employee_Pages\EmployeeMemoController::class, 'attachment', [
            'memo' => $memo,
            'attachment' => $attachment,
        ], true, 'view employee memos');
    }

    public function memoResponseAttachment(Request $request, int $memo, int $attachment): Response
    {
        return $this->download($request, \App\Http\Controllers\Employee_Pages\EmployeeMemoController::class, 'responseAttachment', [
            'memo' => $memo,
            'attachment' => $attachment,
        ], true, 'view employee memos');
    }

    public function issuedItems(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee issued items');
            $request->validate(['search' => ['nullable', 'string', 'max:180']]);
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeIssuedItemsController::class, 'list');
            $keys = ['id', 'item_name', 'item_category', 'item_default_value', 'quantity', 'returned_quantity', 'lost_quantity', 'damaged_quantity', 'active_quantity', 'date_issued', 'issued_by_name', 'item_condition', 'remarks', 'status', 'date_returned', 'returned_by_name'];
            $rows = $this->filterRowsBySearch($this->pickRows($payload['list'] ?? [], $keys), $request, [
                'item_name', 'item_category', 'issued_by_name', 'item_condition', 'remarks', 'status', 'returned_by_name',
            ]);
            [$items, $pagination] = $this->paginate($rows, $request);

            return ['items' => array_values($items), 'pagination' => $pagination];
        });
    }

    public function issuedItemOptions(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee issued items');
            $payload = $this->invoke($request, \App\Http\Controllers\Employee_Pages\EmployeeIssuedItemsController::class, 'items');
            return ['items' => $this->pickRows($payload['list'] ?? [], ['id', 'item_name', 'category'])];
        });
    }

    public function payables(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee payables');
            $request->validate(['search' => ['nullable', 'string', 'max:180']]);
            $body = $this->invokeBody($request, \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'list');
            $rows = is_array($body['data'] ?? null) ? $body['data'] : [];
            $user = $this->contextResolver->requireUser($request);
            $canRequestCashAdvance = $user->can('employee cash advance additional deduction request') === true;
            $canRequestCompanyLoan = $user->can('employee company loan additional deduction request') === true;
            $rows = array_map(static function ($row) use ($canRequestCashAdvance, $canRequestCompanyLoan): array {
                if (! is_array($row)) return [];
                $source = (string) ($row['source_type'] ?? '');
                $status = strtolower((string) ($row['status'] ?? ''));
                $hasBalance = (float) ($row['remaining_balance'] ?? 0) > 0;
                $companyEligible = $source === 'company_loan'
                    && ($row['company_loan_additional_eligible'] ?? false) === true;
                $cashEligible = $source === 'cash_advance'
                    && in_array($status, ['approved', 'active', 'ongoing'], true)
                    && $hasBalance;

                return [
                    ...$row,
                    'can_request_additional_deduction' => ($cashEligible && $canRequestCashAdvance)
                        || ($companyEligible && $canRequestCompanyLoan),
                ];
            }, $rows);
            $rows = $this->filterRowsBySearch($rows, $request, [
                'deduction_name', 'source_label', 'reference_no', 'status', 'next_deduction_period', 'deduction_display',
            ]);
            [$items, $pagination] = $this->paginate($rows, $request);

            return [
                'summary' => is_array($body['summary'] ?? null) ? $body['summary'] : [],
                // The web controller builds explicit employee-facing DTOs for
                // charges and loans; it does not serialize Eloquent models.
                'items' => array_values($items),
                'pagination' => $pagination,
            ];
        });
    }

    public function mydtrDownload(Request $request): Response
    {
        // The mobile report uses the same employee DTR PDF action as the web
        // page. `cutoff` is kept as the mobile-facing query name and mapped to
        // the source controller's `type` parameter here.
        $request->query->set(
            'type',
            $request->query('type', $request->query('cutoff', 3))
        );

        return $this->download(
            $request,
            \App\Http\Controllers\Employee_Pages\EmployeeMyDTRController::class,
            'download',
            [],
            permission: 'employee_page.mydtr.view',
        );
    }

    public function payable(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'view employee payables', \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'show', ['id' => $id]);
    }

    public function payableGovernmentLoan(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'view employee payables', \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'showGovernmentLoan', ['id' => $id]);
    }

    public function companyLoan(Request $request, int $id): Response
    {
        return $this->run($request, function () use ($request, $id): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee payables');
            $body = $this->invokeBody($request, \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'showLoan', ['id' => $id]);
            $row = is_array($body['data'] ?? null) ? $body['data'] : [];
            $user = $this->contextResolver->requireUser($request);
            $row['can_request_additional_deduction'] = ($row['source_type'] ?? null) === 'company_loan'
                && ($row['company_loan_additional_eligible'] ?? false) === true
                && $user->can('employee company loan additional deduction request') === true;

            return ['item' => $row];
        });
    }

    public function governmentLoan(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee government loan view', \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'showGovernmentLoan', ['id' => $id]);
    }

    public function governmentLoans(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertAnyPermissionAndAccountAvailable($request, [
                'employee government loan view',
            ]);
            $body = $this->invokeBody($request, \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'list');
            $rows = array_values(array_filter(
                is_array($body['data'] ?? null) ? $body['data'] : [],
                static fn ($row): bool => is_array($row) && ($row['source_type'] ?? null) === 'government_loan',
            ));
            $request->validate(['search' => ['nullable', 'string', 'max:180']]);
            $rows = $this->filterRowsBySearch($rows, $request, [
                'deduction_name', 'source_label', 'agency', 'loan_type', 'status', 'next_deduction_period',
            ]);
            [$items, $pagination] = $this->paginate($rows, $request);
            return ['items' => array_values($items), 'pagination' => $pagination];
        });
    }

    public function additionalDeductionCutoffs(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee cash advance additional deduction request', \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'additionalDeductionCutoffs', ['id' => $id]);
    }

    public function requestAdditionalDeduction(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee cash advance additional deduction request', \App\Http\Controllers\Employee_Pages\EmployeePayablesController::class, 'requestAdditionalDeduction', ['id' => $id]);
    }

    public function companyLoanAdditionalDeductionPeriods(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee company loan additional deduction request', \App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanController::class, 'additionalDeductionCutoffs', ['id' => $id]);
    }

    public function requestCompanyLoanAdditionalDeduction(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee company loan additional deduction request', \App\Http\Controllers\Employee_Pages\EmployeeCompanyLoanController::class, 'requestAdditionalDeduction', ['id' => $id]);
    }

    public function retention(Request $request, string $action): Response
    {
        $allowed = ['summary', 'transactions', 'withdrawals', 'breakdown', 'authorizations'];
        if (! in_array($action, $allowed, true)) return $this->responder->error('', 404);

        if (! in_array($action, ['transactions', 'withdrawals', 'authorizations'], true)) {
            return $this->sourceAction($request, 'view employee retention', \App\Http\Controllers\Employee_Pages\EmployeeRetentionController::class, $action);
        }

        return $this->run($request, function () use ($request, $action): array {
            $this->assertPermissionAndAccountAvailable($request, 'view employee retention');
            $request->validate(['search' => ['nullable', 'string', 'max:180']]);
            $body = $this->invokeBody($request, \App\Http\Controllers\Employee_Pages\EmployeeRetentionController::class, $action);
            $rows = is_array($body['data'] ?? null) ? $body['data'] : [];
            if ($action === 'authorizations') {
                $canRequestStop = $this->contextResolver->requireUser($request)->can('employee retention stop filing') === true;
                $rows = array_map(static function ($row) use ($canRequestStop): array {
                    if (! is_array($row)) return [];
                    return [
                        ...$row,
                        'can_request_stop' => $canRequestStop
                            && strtolower((string) ($row['status'] ?? '')) === 'active'
                            && (int) ($row['setting_id'] ?? 0) > 0,
                    ];
                }, $rows);
            }
            $rows = $this->filterRowsBySearch($rows, $request, [
                'reference_no', 'reference', 'source_label', 'source', 'status', 'description',
                'deduction_display', 'transaction_type', 'payroll_period_label', 'date', 'created_at',
                'deduction_method', 'coverage_label', 'category_label',
            ]);
            [$items, $pagination] = $this->paginate($rows, $request);

            return ['items' => array_values($items), 'pagination' => $pagination];
        });
    }

    public function retentionAuthorization(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'view employee retention', \App\Http\Controllers\Employee_Pages\EmployeeRetentionController::class, 'authorizationDetails', ['id' => $id]);
    }

    public function retentionRequestAuthorization(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'view employee retention', \App\Http\Controllers\Employee_Pages\EmployeeRetentionController::class, 'requestAuthorizationDetails', ['id' => $id]);
    }

    public function stopRetention(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee retention stop filing', \App\Http\Controllers\Employee_Pages\EmployeeRetentionController::class, 'requestStop', ['id' => $id]);
    }

    public function chargeAuthorizations(Request $request): Response
    {
        $type = (string) $request->query('type', 'account_charge');
        if (! in_array($type, ['retention', 'account_charge'], true)) {
            return $this->responder->error('', 422);
        }
        if ($type === 'retention') return $this->retentionAuthorizations($request);

        return $this->run($request, function () use ($request): array {
            $this->assertPermissionAndAccountAvailable($request, 'employee general charge approvals view');
            $request->validate([
                'search' => ['nullable', 'string', 'max:180'],
                'status' => ['nullable', 'in:all,pending,approved,rejected,cancelled,completed'],
            ]);
            $body = $this->invokeBody($request, \App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController::class, 'list');
            $rows = array_map(fn (array $row): array => $this->chargeAuthorizationDto($row), $this->pickRows($body['data'] ?? [], [
                'id', 'source_type', 'source_label', 'reference_no', 'status', 'request_status', 'deduction_display',
                'category', 'category_label', 'number_of_installments', 'frequency_label', 'created_at', 'can_approve',
                'can_reject', 'department_approval_status', 'supporting_document',
            ]));
            $rows = $this->filterRowsBySearch($rows, $request, [
                'source_label', 'reference_no', 'status', 'category_label', 'frequency_label', 'deduction_display',
            ]);
            [$items, $pagination] = $this->paginate($rows, $request);
            return ['items' => array_values($items), 'pagination' => $pagination];
        });
    }

    private function retentionAuthorizations(Request $request): Response
    {
        return $this->run($request, function () use ($request): array {
            $this->assertPermissionAndAccountAvailable($request, 'employee retention approvals view');
            $request->validate([
                'search' => ['nullable', 'string', 'max:180'],
                'status' => ['nullable', 'in:all,pending,approved,rejected,cancelled,completed'],
            ]);
            $body = $this->invokeBody($request, \App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController::class, 'list');
            $rows = $this->pickRows($body['data'] ?? [], [
                'id', 'reference_no', 'deduction_amount', 'deduction_percentage', 'deduction_method', 'deduction_display',
                'category_label', 'number_of_installments', 'frequency_label', 'total_amount', 'status',
                'operations_manager_status', 'employee_acknowledgment_status', 'created_at', 'requested_by',
                'request_origin', 'request_source', 'can_approve', 'can_reject',
            ]);
            $rows = array_map(fn (array $row): array => ['source_type' => 'retention', ...$row], $rows);
            $rows = $this->filterRowsBySearch($rows, $request, [
                'reference_no', 'category_label', 'deduction_display', 'status', 'requested_by', 'request_source',
            ]);
            [$items, $pagination] = $this->paginate($rows, $request);

            return ['items' => array_values($items), 'pagination' => $pagination];
        });
    }

    public function retentionApprovalAuthorization(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee retention approvals view', \App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController::class, 'show', ['id' => $id]);
    }

    public function acknowledgeRetentionAuthorization(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee retention approvals approve', \App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController::class, 'approve', ['id' => $id]);
    }

    public function declineRetentionAuthorization(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee retention approvals reject', \App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController::class, 'reject', ['id' => $id]);
    }

    public function chargeAuthorization(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee general charge approvals view', \App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController::class, 'show', ['id' => $id]);
    }

    public function chargeAuthorizationAttachment(Request $request, int $id): Response
    {
        return $this->download($request, \App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController::class, 'attachment', ['id' => $id], permission: 'employee general charge approvals view');
    }

    public function authorizeCharge(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee general charge approvals approve', \App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController::class, 'authorizeRequest', ['id' => $id]);
    }

    public function declineCharge(Request $request, int $id): Response
    {
        return $this->sourceAction($request, 'employee general charge approvals reject', \App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController::class, 'decline', ['id' => $id]);
    }

    private function sourceAction(Request $request, ?string $permission, string $controller, string $action, array $parameters = [], array $anyPermissions = []): Response
    {
        return $this->run($request, function () use ($request, $permission, $controller, $action, $parameters, $anyPermissions): array {
            if ($anyPermissions !== []) $this->assertAnyPermissionAndAccountAvailable($request, $anyPermissions);
            elseif ($permission !== null) $this->assertPermissionAndAccountAvailable($request, $permission);
            else $this->assertEmployeeAccountAvailable($request);
            $body = $this->invokeBody($request, $controller, $action, $parameters);
            $data = $body['data'] ?? [];
            if ($controller === \App\Http\Controllers\Employee_Pages\EmployeeGeneralChargeAuthorizationController::class
                && $action === 'show'
                && is_array($data)) {
                $data = $this->chargeAuthorizationDto($data);
            }
            if ($controller === \App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController::class
                && $action === 'show'
                && is_array($data)) {
                $data = $this->retentionAuthorizationDto($data);
            }
            return is_array($data) ? ['item' => $data] : ['value' => $data];
        });
    }

    private function run(Request $request, callable $action): Response
    {
        try {
            $data = $action();
            return $this->responder->success($data);
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    /** @param list<array<string, mixed>> $rows @param list<string> $fields @return list<array<string, mixed>> */
    private function filterRowsBySearch(array $rows, Request $request, array $fields): array
    {
        $search = trim((string) $request->query('search', ''));
        if ($search === '') return array_values($rows);
        $needle = function_exists('mb_strtolower') ? mb_strtolower($search) : strtolower($search);

        return array_values(array_filter($rows, static function ($row) use ($fields, $needle): bool {
            if (! is_array($row)) return false;
            $text = implode(' ', array_map(
                static fn (string $field): string => is_scalar($row[$field] ?? null) ? (string) $row[$field] : '',
                $fields,
            ));
            $haystack = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
            return str_contains($haystack, $needle);
        }));
    }

    private function invoke(Request $request, string $controller, string $action, array $parameters = []): array
    {
        return $this->invokeBody($request, $controller, $action, $parameters)['data'] ?? [];
    }

    private function invokeBody(Request $request, string $controllerClass, string $action, array $parameters = []): array
    {
        $user = $this->contextResolver->requireUser($request);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $previousResolver = $request->getUserResolver();
        $guard->setUser($user);
        $request->setUserResolver(static fn () => $user);
        try {
            $controller = app($controllerClass);
            $source = app()->call([$controller, $action], array_merge(['request' => $request], $parameters));
        } finally {
            $request->setUserResolver($previousResolver);
            if ($previousUser) $guard->setUser($previousUser);
            elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
        }

        if (! $source instanceof JsonResponse) throw new \Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException();
        $body = $source->getData(true);
        if ($source->getStatusCode() >= 400) {
            if ($source->getStatusCode() === 422) {
                throw ValidationException::withMessages(is_array($body['errors'] ?? null) ? $body['errors'] : ['request' => ['invalid']]);
            }
            throw new \Symfony\Component\HttpKernel\Exception\HttpException($source->getStatusCode());
        }
        if (($body['status'] ?? true) === false) {
            throw new \Symfony\Component\HttpKernel\Exception\HttpException(403);
        }

        return is_array($body) ? $body : [];
    }

    private function download(
        Request $request,
        string $controller,
        string $action,
        array $parameters,
        bool $memoVisibleWhenRestricted = false,
        ?string $permission = null,
    ): Response
    {
        try {
            if ($permission !== null) $this->assertPermission($request, $permission);
            if (! $memoVisibleWhenRestricted) $this->assertEmployeeAccountAvailable($request);
            $response = $this->invokeRaw($request, $controller, $action, $parameters);
            if (! $response instanceof Response || $response instanceof RedirectResponse || $response->getStatusCode() >= 300) {
                return $this->responder->error('', 404);
            }
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Vary', 'Authorization');
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            return $response;
        } catch (Throwable $exception) {
            return $this->errorFrom($exception);
        }
    }

    private function invokeRaw(Request $request, string $controllerClass, string $action, array $parameters = []): mixed
    {
        $user = $this->contextResolver->requireUser($request);
        $guard = Auth::guard();
        $previousUser = $guard->user();
        $previousResolver = $request->getUserResolver();
        $guard->setUser($user);
        $request->setUserResolver(static fn () => $user);
        try {
            return app()->call([app($controllerClass), $action], array_merge(['request' => $request], $parameters));
        } finally {
            $request->setUserResolver($previousResolver);
            if ($previousUser) $guard->setUser($previousUser);
            elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
        }
    }

    private function assertEmployeeAccountAvailable(Request $request): void
    {
        if (! $this->employeeAccountIsAvailable($request)) throw new AuthorizationException();
    }

    private function assertPermission(Request $request, string $permission): void
    {
        if ($this->contextResolver->requireUser($request)->can($permission) !== true) {
            throw new AuthorizationException();
        }
    }

    private function employeeAccountIsAvailable(Request $request): bool
    {
        $employee = $this->contextResolver->requireEmployee($request);
        try {
            return ! $this->memoRestrictionService->employeeIsSuspended($employee)
                && ! $this->memoRestrictionService->employeeNeedsAttention($employee);
        } catch (Throwable) {
            throw new \Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException();
        }
    }

    private function assertPermissionAndAccountAvailable(Request $request, string $permission): void
    {
        $user = $this->contextResolver->requireUser($request);
        if ($user->can($permission) !== true) throw new AuthorizationException();
        $this->assertEmployeeAccountAvailable($request);
    }

    /** @param list<string> $permissions */
    private function assertAnyPermissionAndAccountAvailable(Request $request, array $permissions): void
    {
        $user = $this->contextResolver->requireUser($request);
        if (! $this->hasAnyPermission($user, $permissions)) throw new AuthorizationException();
        $this->assertEmployeeAccountAvailable($request);
    }

    /** @param list<string> $permissions */
    private function hasAnyPermission(UserModel $user, array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($user->can($permission) === true) return true;
        }

        return false;
    }

    private function announcementDto(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $attachments = $this->attachmentDtos($row['attachments'] ?? [], fn (int $index): string => "/api/me/announcements/{$id}/attachments/{$index}");

        return [
            'id' => $id,
            'title' => (string) ($row['title'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'posted_at' => $row['posted_at'] ?? null,
            'posted_at_label' => $row['posted_at_label'] ?? null,
            'posted_by_name' => $row['posted_by_name'] ?? null,
            'attachments' => $attachments,
            'is_seen' => (bool) ($row['is_seen'] ?? false),
            'seen_at_label' => $row['seen_at_label'] ?? null,
        ];
    }

    private function memoDto(array $row): array
    {
        $id = (int) ($row['id'] ?? 0);
        $attachments = $this->attachmentDtos($row['attachments'] ?? [], fn (int $index): string => "/api/me/memos/{$id}/attachments/{$index}");
        $responses = [];
        foreach (($row['responses'] ?? []) as $response) {
            if (! is_array($response)) continue;
            $responses[] = [
                'id' => $response['id'] ?? null,
                'response_text' => $response['response_text'] ?? null,
                'responded_at_label' => $response['responded_at_label'] ?? null,
                'responded_at_sort' => $response['responded_at_sort'] ?? null,
                'attachments' => $this->attachmentDtos($response['attachments'] ?? [], fn (int $index): string => "/api/me/memos/{$id}/response-attachments/{$index}"),
            ];
        }
        $response = is_array($row['response'] ?? null) ? $row['response'] : null;

        return [
            'id' => $id,
            'title' => $row['title'] ?? null,
            'description' => $row['description'] ?? null,
            'severity' => $row['severity'] ?? null,
            'severity_name' => $row['severity_name'] ?? null,
            'severity_color' => $row['severity_color'] ?? null,
            'offense_category_id' => $row['offense_category_id'] ?? null,
            'offense_category_name' => $row['offense_category_name'] ?? null,
            'attachments' => $attachments,
            'attachment_count' => count($attachments),
            'assigned_at' => $row['assigned_at'] ?? null,
            'assigned_at_label' => $row['assigned_at_label'] ?? null,
            'acknowledged_at' => $row['acknowledged_at'] ?? null,
            'is_unread' => empty($row['acknowledged_at']),
            'assigned_by_name' => $row['assigned_by_name'] ?? null,
            'response_status' => $row['response_status'] ?? null,
            'awaiting_hr_reply' => (bool) ($row['awaiting_hr_reply'] ?? false),
            'requires_response' => (bool) ($row['requires_response'] ?? false),
            'response' => $response ? [
                'response_text' => $response['response_text'] ?? null,
                'responded_at_label' => $response['responded_at_label'] ?? null,
                'attachments' => $this->attachmentDtos($response['attachments'] ?? [], fn (int $index): string => "/api/me/memos/{$id}/response-attachments/{$index}"),
            ] : null,
            'responses' => $responses,
            'response_count' => count($responses),
            'decision' => is_array($row['decision'] ?? null) ? $this->pick($row['decision'], ['decision_type', 'remarks', 'decided_at_label', 'suspension_range_label', 'decided_by_name']) : null,
            'decision_messages' => $this->pickRows($row['decision_messages'] ?? [], ['decision_type', 'remarks', 'decided_at_label', 'suspension_range_label', 'decided_by_name']),
            'effective_status' => $row['effective_status'] ?? null,
        ];
    }

    private function chargeAuthorizationDto(array $row): array
    {
        $safe = $this->pick($row, [
            'id', 'source_type', 'source_label', 'reference_no', 'status', 'request_status', 'deduction_display',
            'category', 'category_label', 'number_of_installments', 'frequency_label', 'created_at', 'can_approve',
            'can_reject', 'department_approval_status', 'description', 'incident_date', 'total_amount',
            'installment_amount', 'frequency', 'start_period', 'filed_at', 'filed_by', 'filing_remarks',
            'employee_remarks', 'employee_decided_at', 'department_approver', 'department_decided_at',
            'department_approval_remarks', 'authorization_statement', 'paid_amount', 'remaining_balance',
            'schedule', 'histories',
        ]);
        $document = $row['supporting_document'] ?? null;
        if (is_array($document)) {
            $id = (int) ($row['id'] ?? 0);
            $originalFilename = basename(str_replace('\\', '/', (string) ($document['original_filename'] ?? '')));
            $safe['supporting_document'] = [
                'name' => $originalFilename,
                'mime_type' => $document['mime_type'] ?? null,
                'size_bytes' => $document['size_bytes'] ?? null,
                'url' => "/api/me/authorization-to-deduct/{$id}/attachment",
            ];
        } else {
            $safe['supporting_document'] = null;
        }
        return $safe;
    }

    private function retentionAuthorizationDto(array $row): array
    {
        $safe = $this->pick($row, [
            'id', 'reference_no', 'deduction_amount', 'deduction_percentage', 'deduction_method', 'deduction_display',
            'category_label', 'number_of_installments', 'frequency_label', 'total_amount', 'status',
            'operations_manager_status', 'employee_acknowledgment_status', 'created_at', 'requested_by',
            'request_origin', 'request_source', 'can_approve', 'can_reject', 'deduction_type', 'deduction_frequency',
            'deduction_start_date', 'mode_of_payment', 'payment_schedule', 'start_month', 'start_year',
            'start_pay_period', 'end_month', 'end_year', 'end_pay_period', 'coverage_type', 'coverage_label',
            'selected_period_labels', 'deduction_weeks', 'deduction_period_label', 'deduction_start_label',
            'deduction_end_label', 'purpose', 'approval_statement', 'setting', 'histories',
        ]);
        $safe['source_type'] = 'retention';
        $approval = $row['approval'] ?? null;
        if (is_array($approval)) {
            $safe['approval'] = $this->pick($approval, [
                'approved_at', 'approved_by', 'approval_statement', 'rejected_at', 'rejection_reason',
                'cancelled_at', 'cancelled_by', 'cancelled_reason', 'completed_at',
            ]);
        }
        return $safe;
    }

    private function attachmentDtos(mixed $items, callable $url): array
    {
        if (! is_array($items)) return [];
        $safe = [];
        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) continue;
            $path = trim((string) ($item['path'] ?? ''));
            $sourceUrl = trim((string) ($item['url'] ?? ''));
            $sourcePath = parse_url($sourceUrl, PHP_URL_PATH);
            $sourcePath = is_string($sourcePath) ? $sourcePath : '';
            $routeIndex = $index;
            $hasSourceAttachmentRoute = preg_match(
                '~/((?:announcements|memos)/\d+/(?:attachments|response-attachments)/(\d+))$~',
                $sourcePath,
                $match,
            ) === 1;
            if ($hasSourceAttachmentRoute) {
                $routeIndex = (int) $match[2];
            }
            if ($path === '' && str_starts_with($sourcePath, '/storage/')) {
                $path = substr($sourcePath, strlen('/storage/'));
            }
            if ($path === '' && ! $hasSourceAttachmentRoute) continue;

            if ($path !== '') {
                if (preg_match('/\Ahttps?:\/\//i', $path) === 1) continue;
                $normalizedPath = $path;
                if (str_starts_with($normalizedPath, '/storage/')) {
                    $normalizedPath = substr($normalizedPath, strlen('/storage/'));
                } elseif (str_starts_with($normalizedPath, 'storage/')) {
                    $normalizedPath = substr($normalizedPath, strlen('storage/'));
                } elseif (str_starts_with($normalizedPath, '/')) {
                    continue;
                }
                if (in_array('..', preg_split('~[\\\\/]~', $normalizedPath) ?: [], true)) continue;
            }

            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') $name = $path !== '' ? basename(str_replace('\\', '/', $path)) : 'Attachment ' . ($index + 1);
            $name = basename(str_replace('\\', '/', $name));
            $safeName = function_exists('mb_substr') ? mb_substr($name, 0, 180) : substr($name, 0, 180);
            $attachment = ['name' => $safeName, 'url' => $url($routeIndex)];
            $extension = strtolower(trim((string) ($item['extension'] ?? pathinfo($name, PATHINFO_EXTENSION))));
            if (preg_match('/\A[a-z0-9]{1,12}\z/', $extension) === 1) {
                $attachment['extension'] = $extension;
            }
            if (array_key_exists('is_image', $item)) $attachment['is_image'] = (bool) $item['is_image'];
            if (array_key_exists('is_video', $item)) $attachment['is_video'] = (bool) $item['is_video'];
            $mimeType = trim((string) ($item['mime_type'] ?? $item['mime'] ?? $item['type'] ?? ''));
            if (preg_match('~\A[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+\z~i', $mimeType) === 1) {
                $attachment['mime_type'] = $mimeType;
            } else {
                $inferredMime = match ($extension) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'bmp' => 'image/bmp',
                    'mp4', 'm4v' => 'video/mp4',
                    'mov' => 'video/quicktime',
                    'webm' => 'video/webm',
                    'pdf' => 'application/pdf',
                    default => null,
                };
                if ($inferredMime !== null) $attachment['mime_type'] = $inferredMime;
            }
            $size = $item['size_bytes'] ?? $item['size'] ?? null;
            if (is_numeric($size) && (float) $size >= 0) {
                $attachment['size_bytes'] = (int) $size;
            }
            $safe[] = $attachment;
        }
        return $safe;
    }

    private function pickRows(mixed $rows, array $keys): array
    {
        if (! is_array($rows)) return [];
        return array_values(array_map(fn ($row): array => is_array($row) ? $this->pick($row, $keys) : [], $rows));
    }

    private function pick(array $row, array $keys): array
    {
        $safe = [];
        foreach ($keys as $key) if (array_key_exists($key, $row)) $safe[$key] = $row[$key];
        return $safe;
    }

    /** @return array{0: array, 1: array} */
    private function paginate(array $rows, Request $request): array
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 20);
        $total = count($rows);
        $items = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return [$items, ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))]];
    }

    private function errorFrom(Throwable $exception): Response
    {
        if ($exception instanceof AuthenticationException) return $this->responder->error('', 401);
        if ($exception instanceof AuthorizationException) return $this->responder->error('', 403);
        if ($exception instanceof ValidationException) return $this->responder->validation($exception->errors());
        if ($exception instanceof ModelNotFoundException) return $this->responder->error('', 404);
        if ($exception instanceof QueryException) return $this->responder->error('', 503);
        if ($exception instanceof HttpExceptionInterface) return $this->responder->error('', $exception->getStatusCode());
        return $this->responder->error('', 500);
    }
}
