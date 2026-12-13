<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Http\Mobile\Services\EmployeePortal\LeaveReadPresenter;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Services\Leave\EmployeeLeaveStatusProjection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Throwable;

/**
 * Employee-owned Leave read adapter.
 *
 * The controller relies on attributes installed by mobile.auth and applies
 * the same Leave permission and employee-link checks as the SFCHR web page.
 */
class EmployeeLeaveApiController
{
    private const READ_PERMISSION = 'view employee leave';
    private const LEAVE_COLUMNS = [
        'id',
        'filingdate',
        'dincfdate',
        'dinctdate',
        'noworkday',
        'leavenoday',
        'duration_type',
    ];

    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly EmployeePortalAccessPolicy $accessPolicy,
        private readonly EmployeePortalJsonResponder $jsonResponder,
        private readonly LeaveReadPresenter $presenter,
    ) {
    }

    /**
     * Future contract: GET /api/me/leave
     */
    public function index(Request $request): Response
    {
        try {
            $employee = $this->authorizedEmployee($request);
            if ($employee instanceof Response) {
                return $employee;
            }

            $filters = $this->validatedListQuery($request);
            if ($filters instanceof Response) {
                return $filters;
            }

            $query = $this->leaveQuery()
                ->where('emid', $employee->getKey());

            if ($filters['from'] !== null) {
                $query->whereDate('filingdate', '>=', $filters['from']);
            }

            if ($filters['to'] !== null) {
                $query->whereDate('filingdate', '<=', $filters['to']);
            }

            $paginator = $query
                ->orderByDesc('id')
                ->paginate($filters['per_page'], self::LEAVE_COLUMNS, 'page', $filters['page']);

            $items = array_map(
                fn (LeaveFile $leave): array => $this->presenter->present($leave),
                $paginator->items(),
            );

            return $this->jsonResponder->success([
                'items' => array_values($items),
                'pagination' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                ],
            ]);
        } catch (Throwable) {
            return $this->jsonResponder->error('', 500);
        }
    }

    /**
     * Future contract: GET /api/me/leave/{id}
     */
    public function show(Request $request, int $id): Response
    {
        try {
            $employee = $this->authorizedEmployee($request);
            if ($employee instanceof Response) {
                return $employee;
            }

            $unsupported = $this->rejectUnsupportedQuery($request, []);
            if ($unsupported instanceof Response) {
                return $unsupported;
            }

            if ($id < 1) {
                return $this->jsonResponder->validation([
                    'id' => ['The supplied value is invalid.'],
                ]);
            }

            // Keep both predicates in the database query; never load by ID
            // first and check ownership afterward.
            $leave = $this->leaveQuery()
                ->where('id', $id)
                ->where('emid', $employee->getKey())
                ->first();

            if (! $leave instanceof LeaveFile) {
                return $this->jsonResponder->error('', 404);
            }

            // Reuse the SFCHR employee details action for authoritative
            // funding, status, schedule, and approver projections.
            $user = $this->contextResolver->requireUser($request);
            $guard = \Illuminate\Support\Facades\Auth::guard();
            $previousUser = $guard->user();
            $previousResolver = $request->getUserResolver();
            $guard->setUser($user);
            $request->setUserResolver(static fn () => $user);
            try {
                $source = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->details($leave);
            } finally {
                $request->setUserResolver($previousResolver);
                if ($previousUser) $guard->setUser($previousUser);
                elseif (method_exists($guard, 'forgetUser')) $guard->forgetUser();
            }
            if (! $source instanceof \Illuminate\Http\JsonResponse || $source->getStatusCode() >= 300) {
                return $this->jsonResponder->error('', $source instanceof Response ? $source->getStatusCode() : 503);
            }

            $sourceData = $source->getData(true)['data'] ?? [];
            if (! is_array($sourceData)) return $this->jsonResponder->error('', 503);
            $apprec = (int) ($leave->apprec ?? 0);
            $hrrev = (int) ($leave->hrrev ?? 0);
            $departmentApprover = trim((string) ($sourceData['department_approver'] ?? ''));
            $hrApprover = trim((string) ($sourceData['hr_approver'] ?? ''));
            $approvalPath = [
                [
                    'label' => 'Department Approver',
                    'approver' => $departmentApprover !== '' ? $departmentApprover : null,
                    'state' => $apprec === 1 ? 'completed' : ($apprec === 2 ? 'rejected' : 'current'),
                ],
                [
                    'label' => 'HR/Payroll',
                    'approver' => $hrApprover !== '' ? $hrApprover : null,
                    'state' => $hrrev === 1
                        ? 'completed'
                        : ($hrrev === 2
                            ? 'rejected'
                            : ($apprec === 2 ? 'skipped' : ($apprec === 1 ? 'current' : 'upcoming'))),
                ],
            ];
            $approvalHistory = [];
            if (in_array($apprec, [1, 2], true)) {
                $approvalHistory[] = [
                    'stage' => 'Department Approver',
                    'action' => $apprec === 1 ? 'Reviewed' : 'Rejected',
                    'actor_name' => $departmentApprover !== '' ? $departmentApprover : null,
                    'acted_at_display' => null,
                ];
            }
            if (in_array($hrrev, [1, 2], true)) {
                $approvalHistory[] = [
                    'stage' => 'HR/Payroll',
                    'action' => $hrrev === 1 ? 'Approved' : 'Rejected',
                    'actor_name' => $hrApprover !== '' ? $hrApprover : null,
                    'acted_at_display' => null,
                ];
            }

            return $this->jsonResponder->success(array_merge(
                $this->presenter->present($leave),
                [
                    'leave_type' => $sourceData['leave_type'] ?? null,
                    'leave_type_other' => $sourceData['leave_type_other'] ?? null,
                    'status' => $sourceData['status'] ?? null,
                    'status_code' => $sourceData['status_code'] ?? null,
                    'approval_status' => $sourceData['approval_status'] ?? null,
                    'inclusive_from' => $sourceData['inclusive_from'] ?? null,
                    'inclusive_to' => $sourceData['inclusive_to'] ?? null,
                    'number_of_working_days' => $sourceData['number_of_working_days'] ?? null,
                    'duration_label' => $sourceData['duration_label'] ?? null,
                    'purpose' => $sourceData['purpose'] ?? null,
                    'funding' => $sourceData['primary_funding'] ?? $sourceData['funding_display']['requested'] ?? [],
                    'funding_display' => $sourceData['funding_display'] ?? [],
                    'approval_path' => $approvalPath,
                    'approval_history' => $approvalHistory,
                    'documents' => [],
                    'approval_history_message' => $approvalHistory === [] ? 'Awaiting first review' : null,
                    'documents_message' => 'None submitted',
                ],
            ));
        } catch (Throwable) {
            return $this->jsonResponder->error('', 500);
        }
    }

    /**
     * Return only the employee-facing status already shown by the SFCHR
     * employee Leave page. The base History DTO remains unchanged.
     * GET /api/me/leave/statuses?ids=12,13
     */
    public function statuses(Request $request): Response
    {
        try {
            $employee = $this->authorizedEmployee($request);
            if ($employee instanceof Response) {
                return $employee;
            }

            $unsupported = $this->rejectUnsupportedQuery($request, ['ids']);
            if ($unsupported instanceof Response) {
                return $unsupported;
            }

            $rawIds = $request->query('ids');
            $validator = Validator::make(
                ['ids' => is_string($rawIds) ? explode(',', $rawIds) : null],
                [
                    'ids' => ['required', 'array', 'min:1', 'max:50'],
                    'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
                ],
            );
            if ($validator->fails()) {
                return $this->jsonResponder->validation([
                    'ids' => ['The supplied status selection is invalid.'],
                ]);
            }

            $ids = array_map('intval', $validator->validated()['ids']);
            $records = $this->leaveQuery()
                ->select(['id', 'emid', 'apprec', 'hrrev'])
                ->where('emid', $employee->getKey())
                ->whereIn('id', $ids)
                ->get()
                ->keyBy(fn (LeaveFile $leave): int => (int) $leave->getKey());

            // Foreign and missing IDs intentionally share the same response.
            if ($records->count() !== count($ids)) {
                return $this->jsonResponder->error('', 404);
            }

            $projection = app(EmployeeLeaveStatusProjection::class);
            $items = array_map(
                fn (int $id): array => $projection->mobileProjection($records->get($id)),
                $ids,
            );

            return $this->jsonResponder->success(['items' => $items]);
        } catch (Throwable) {
            return $this->jsonResponder->error('', 500);
        }
    }

    /**
     * Return the current employee-visible status and the approver display
     * names already included by the SFCHR employee Leave Details action.
     * GET /api/me/leave/{id}/status
     */
    public function statusDetail(Request $request, int $id): Response
    {
        try {
            $employee = $this->authorizedEmployee($request);
            if ($employee instanceof Response) {
                return $employee;
            }

            $unsupported = $this->rejectUnsupportedQuery($request, []);
            if ($unsupported instanceof Response) {
                return $unsupported;
            }

            if ($id < 1) {
                return $this->jsonResponder->validation([
                    'id' => ['The supplied value is invalid.'],
                ]);
            }

            $leave = $this->leaveQuery()
                ->select(['id', 'emid', 'apprec', 'hrrev', 'headapp', 'hrapp'])
                ->with([
                    'headApprover:id,fname,mname,lname',
                    'hrApprover:id,fname,mname,lname',
                ])
                ->where('id', $id)
                ->where('emid', $employee->getKey())
                ->first();

            if (! $leave instanceof LeaveFile) {
                return $this->jsonResponder->error('', 404);
            }

            return $this->jsonResponder->success(
                app(EmployeeLeaveStatusProjection::class)->mobileDetailProjection($leave),
            );
        } catch (Throwable) {
            return $this->jsonResponder->error('', 500);
        }
    }

    /** Return the employee linked to the authenticated token after SFCHR policy and Leave permission checks. */
    private function authorizedEmployee(Request $request): EmployeeModel|Response
    {
        try {
            $this->accessPolicy->assertEmployeeAccess($request, self::READ_PERMISSION);
            return $this->contextResolver->requireEmployee($request);
        } catch (AuthenticationException) {
            return $this->jsonResponder->error('', 401);
        } catch (AuthorizationException) {
            return $this->jsonResponder->error('', 403);
        } catch (HttpExceptionInterface $exception) {
            return $this->jsonResponder->error('', $exception->getStatusCode());
        } catch (Throwable) {
            return $this->jsonResponder->error('', 500);
        }
    }

    /**
     * @return array{page:int,per_page:int,from:?string,to:?string}|Response
     */
    private function validatedListQuery(Request $request): array|Response
    {
        $unsupported = $this->rejectUnsupportedQuery(
            $request,
            ['page', 'per_page', 'from', 'to'],
        );
        if ($unsupported instanceof Response) {
            return $unsupported;
        }

        $query = $request->query->all();
        $validator = Validator::make($query, [
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:50'],
            'from' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'required', 'date_format:Y-m-d'],
        ]);

        $validator->after(function ($validator) use ($query): void {
            if ($validator->errors()->has('from') || $validator->errors()->has('to')) {
                return;
            }

            if (isset($query['from'], $query['to'])
                && strcmp((string) $query['to'], (string) $query['from']) < 0) {
                $validator->errors()->add('to', 'The supplied value is invalid.');
            }
        });

        if ($validator->fails()) {
            return $this->jsonResponder->validation(
                $validator->errors()->toArray(),
            );
        }

        $validated = $validator->validated();

        return [
            'page' => (int) ($validated['page'] ?? 1),
            'per_page' => (int) ($validated['per_page'] ?? 20),
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];
    }

    /**
     * Reject unsupported selectors and filters without reflecting query values.
     *
     * @param list<string> $allowed
     */
    private function rejectUnsupportedQuery(Request $request, array $allowed): ?Response
    {
        // AuthenticateMobileToken injects these server-owned identity keys into GET input.
        // It rejects any client-supplied mismatch before controller dispatch.
        $allowed = array_merge($allowed, ['emid', 'ecode', 'dtrid']);


        $unsupported = array_diff(
            array_keys($request->query->all()),
            $allowed,
        );

        if ($unsupported === []) {
            return null;
        }

        return $this->jsonResponder->validation([
            'query' => ['The supplied query parameters are invalid.'],
        ]);
    }

    /**
     * Isolated query factory for unit tests. The public actions keep all
     * ownership predicates and ordering fixed.
     */
    protected function leaveQuery(): Builder
    {
        return LeaveFile::query();
    }
}
