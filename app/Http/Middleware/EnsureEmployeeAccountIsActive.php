<?php

namespace App\Http\Middleware;

use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use App\Services\Memo\MemoRestrictionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmployeeAccountIsActive
{
    public function __construct(
        private readonly MemoRestrictionService $memoRestrictionService
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof UserModel, 403, 'Employee account context is invalid.');

        $employee = $user->employee instanceof EmployeeModel
            ? $user->employee
            : EmployeeModel::query()
                ->find($user->employee_id);

        abort_unless($employee, 403, 'Employee account linkage is invalid.');

        if (! $this->memoRestrictionService->employeeIsSuspended($employee)) {
            if ($this->memoRestrictionService->employeeNeedsAttention($employee)) {
                return redirect()->route('employee_page.memos.index');
            }

            return $next($request);
        }

        return redirect()->route('employee_page.account-restricted');
    }
}
