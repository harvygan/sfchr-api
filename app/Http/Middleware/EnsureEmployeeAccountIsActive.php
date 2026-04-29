<?php

namespace App\Http\Middleware;

use App\Models\EmployeeModel;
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

        if (! $user || ! $user->hasRole('employee')) {
            return $next($request);
        }

        $employee = $user->employee instanceof EmployeeModel
            ? $user->employee
            : EmployeeModel::query()
                ->where('id', $user->employee_id ?? 0)
                ->orWhere('accname', $user->username ?? '')
                ->first();

        if (! $this->memoRestrictionService->employeeIsSuspended($employee)) {
            if ($this->memoRestrictionService->employeeHasPendingMemoResponse($employee)) {
                return redirect()->route('employee_page.memos.index');
            }

            return $next($request);
        }

        return redirect()->route('employee_page.account-restricted');
    }
}
