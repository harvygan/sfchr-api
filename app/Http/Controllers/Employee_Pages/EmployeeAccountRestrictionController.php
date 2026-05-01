<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Services\Memo\MemoRestrictionService;
use Illuminate\Support\Facades\Auth;

class EmployeeAccountRestrictionController extends Controller
{
    public function __construct(
        private readonly MemoRestrictionService $memoRestrictionService
    ) {
        $this->middleware(['auth', 'role:employee']);
    }

    public function index()
    {
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404);

        $decision = $this->memoRestrictionService->activeSuspensionForEmployee($employee->id);

        if (! $decision) {
            return redirect()->route('employee_page.dashboard');
        }

        return view('pages.employee_page.account_restricted.index', [
            'employee' => $employee,
            'decision' => $decision,
            'memo' => $decision->memo,
        ]);
    }

    private function resolveEmployee(): ?EmployeeModel
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        if ($user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? '')
            ->first();
    }
}
