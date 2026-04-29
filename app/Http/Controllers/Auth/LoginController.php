<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use App\Services\Memo\MemoRestrictionService;
use App\Models\UserManagement\UserModel;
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
        private readonly MemoRestrictionService $memoRestrictionService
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
            'redirect' => $this->resolveRedirectRoute($user, $employee),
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

        $accountName = trim((string) ($user->username ?? $user->uname ?? ''));

        if ($accountName === '') {
            return null;
        }

        return EmployeeModel::query()
            ->select(['id', 'ecode', 'fname', 'mname', 'lname', 'accname'])
            ->where('accname', $accountName)
            ->first();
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

    private function resolveRedirectRoute(UserModel $user, ?EmployeeModel $employee): string
    {
        if ($user->hasRole('employee')) {
            if ($this->memoRestrictionService->employeeIsSuspended($employee)) {
                return route('employee_page.account-restricted');
            }

            if ($this->memoRestrictionService->employeeHasPendingMemoResponse($employee)) {
                return route('employee_page.memos.index');
            }

            return route('employee_page.dashboard');
        }

        return route('dashboard');
    }
}
