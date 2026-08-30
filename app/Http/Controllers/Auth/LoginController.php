<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\AuthorizationContextNotReadyException;
use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use App\Services\Memo\MemoRestrictionService;
use App\Models\UserManagement\UserModel;
use App\Services\Authorization\AccountContextService;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MODULE_KEY = 'authentication';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MemoRestrictionService $memoRestrictionService,
        private readonly AccountContextService $accountContext,
        private readonly DepartmentApproverResolver $departmentApprovers
    ) {
    }

    public function viewLogin(): View
    {
        return view('pages.login.index');
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = UserModel::where('username', trim($request->username))->first();

        if (!$user || empty($user->spassword)) {
            return response()->json([
                'status' => 401,
                'success' => false,
                'message' => 'Invalid credentials',
            ], 401);
        }

        if (!Hash::check($request->password, $user->spassword)) {
            return response()->json([
                'status' => 401,
                'success' => false,
                'message' => 'Invalid credentials',
            ], 401);
        }

        $dedicatedApprover = false;
        try {
            $context = $this->accountContext->validate($user);
            if ($context !== AccountContextService::EMPLOYEE && $this->departmentApprovers->isUsableDepartmentApproverAccount($user)) {
                $context = AccountContextService::EMPLOYEE;
                $dedicatedApprover = true;
            }
        } catch (AuthorizationContextNotReadyException $exception) {
            report($exception);

            return response()->json([
                'status' => 503,
                'success' => false,
                'message' => 'The application is temporarily unavailable while access configuration is being completed. Please try again later.',
            ], 503);
        } catch (\Throwable $exception) {
            if ($this->departmentApprovers->isUsableDepartmentApproverAccount($user)) {
                $context = AccountContextService::EMPLOYEE;
                $dedicatedApprover = true;
            } else {
                $roleSummary = $user->roles()
                    ->get(['roles.id', 'roles.name', 'roles.guard_name'])
                    ->map(fn ($role) => sprintf('%d:%s[%s]', $role->id, $role->name, $role->guard_name))
                    ->implode(', ');

                $this->logActivity(
                    'login_denied',
                    sprintf(
                        'Login denied for invalid account context: user_id=%d, employee_id=%s, roles=%s, reason=%s.',
                        (int) $user->id,
                        $this->formatAuditValue($user->employee_id),
                        $roleSummary !== '' ? $roleSummary : '(none)',
                        $exception->getMessage()
                    ),
                    $user->employee_id ? (int) $user->employee_id : null
                );

                return response()->json([
                    'status' => 403,
                    'success' => false,
                    'message' => 'This account is not configured for this application area. Please contact an administrator.',
                ], 403);
            }
        }

        Auth::login($user);
        $request->session()->regenerate();

        $employee = $this->resolveEmployeeForUser($user);

        $this->logActivity(
            'login',
            sprintf(
                'User logged in: user_id=%d, username=%s, employee=%s.',
                (int) $user->id,
                $this->formatAuditValue($user->username),
                $this->formatEmployeeReference($employee)
            ),
            $employee?->id
        );

        return response()->json([
            'status' => 200,
            'success' => true,
            'message' => 'Login successful',
            'redirect' => $dedicatedApprover
                ? route('employee_page.approval.leave.index')
                : $this->resolveRedirectRoute($context, $employee),
        ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            $employee = $user instanceof UserModel
                ? $this->resolveEmployeeForUser($user)
                : null;

            $this->logActivity(
                'logout',
                sprintf(
                    'User logged out: user_id=%d, username=%s, employee=%s.',
                    (int) $user->id,
                    $this->formatAuditValue($user->username ?? null),
                    $this->formatEmployeeReference($employee)
                ),
                $employee?->id
            );
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('dashboard');
    }

    private function resolveEmployeeForUser(UserModel $user): ?EmployeeModel
    {
        if ($user->relationLoaded('employee') && $user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()
                ->select(['id', 'ecode', 'fname', 'mname', 'lname', 'accname'])
                ->find((int) $user->employee_id);

            if ($employee) {
                return $employee;
            }
        }

        return null;
    }

    private function formatEmployeeReference(?EmployeeModel $employee): string
    {
        if (!$employee) {
            return 'id=null, ecode=null, name=Unknown';
        }

        return sprintf(
            'id=%d, ecode=%s, name=%s',
            (int) $employee->id,
            $this->formatAuditValue($employee->ecode ?? null),
            $this->formatAuditValue($employee->full_name ?? null)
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
        } catch (\Throwable $e) {
            // keep authentication flow non-blocking if logging fails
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

    private function resolveRedirectRoute(string $context, ?EmployeeModel $employee): string
    {
        if ($context === AccountContextService::EMPLOYEE) {
            if ($this->memoRestrictionService->employeeIsSuspended($employee)) {
                return route('employee_page.account-restricted');
            }

            if ($this->memoRestrictionService->employeeNeedsAttention($employee)) {
                return route('employee_page.memos.index');
            }

            return route('employee_page.dashboard');
        }

        return route('dashboard');
    }
}
