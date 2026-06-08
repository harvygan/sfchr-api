<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;

class ApprovalFlowResolver
{
    public function checkedByDepartmentHead(EmployeeModel $employee): ?EmployeeModel
    {
        $department = DepartmentModel::query()
            ->select(['id', 'headid'])
            ->find((int) ($employee->dept ?? 0));

        if ($department && (int) ($department->headid ?? 0) > 0) {
            $head = $this->employeeFromUserId((int) $department->headid);

            if ($head) {
                return $head;
            }
        }

        if ((int) ($employee->superid ?? 0) > 0) {
            return EmployeeModel::query()
                ->select(['id', 'ecode', 'fname', 'mname', 'lname'])
                ->find((int) $employee->superid);
        }

        return null;
    }

    public function managerOrGeneralManager(?int $fallbackEmployeeId = null): ?EmployeeModel
    {
        $manager = EmployeeModel::query()
            ->leftJoin('emposition as p', 'p.id', '=', 'employee.empos')
            ->select('employee.*')
            ->where(function ($query) {
                $query->whereRaw('LOWER(COALESCE(p.title, "")) LIKE ?', ['%general manager%'])
                    ->orWhereRaw('LOWER(COALESCE(p.title, "")) = ?', ['gm'])
                    ->orWhereRaw('LOWER(COALESCE(p.title, "")) LIKE ?', ['%manager%'])
                    ->orWhereRaw('LOWER(COALESCE(employee.designation, "")) LIKE ?', ['%general manager%'])
                    ->orWhereRaw('LOWER(COALESCE(employee.designation, "")) = ?', ['gm'])
                    ->orWhereRaw('LOWER(COALESCE(employee.designation, "")) LIKE ?', ['%manager%']);
            })
            ->orderByRaw('CASE WHEN LOWER(COALESCE(p.title, employee.designation, "")) LIKE ? THEN 0 WHEN LOWER(COALESCE(p.title, employee.designation, "")) = ? THEN 1 ELSE 2 END', ['%general manager%', 'gm'])
            ->orderBy('employee.lname')
            ->orderBy('employee.fname')
            ->first();

        if ($manager) {
            return $manager;
        }

        if ($fallbackEmployeeId && $fallbackEmployeeId > 0) {
            return EmployeeModel::query()
                ->select(['id', 'ecode', 'fname', 'mname', 'lname'])
                ->find($fallbackEmployeeId);
        }

        return null;
    }

    public function checkedByDepartmentHeadId(EmployeeModel $employee): int
    {
        return (int) ($this->checkedByDepartmentHead($employee)?->id ?? 0);
    }

    public function managerOrGeneralManagerId(?int $fallbackEmployeeId = null): int
    {
        return (int) ($this->managerOrGeneralManager($fallbackEmployeeId)?->id ?? 0);
    }

    private function employeeFromUserId(int $userId): ?EmployeeModel
    {
        $user = UserModel::query()->find($userId);

        if (! $user) {
            return null;
        }

        if ((int) ($user->employee_id ?? 0) > 0) {
            $employee = EmployeeModel::query()
                ->select(['id', 'ecode', 'fname', 'mname', 'lname'])
                ->find((int) $user->employee_id);

            if ($employee) {
                return $employee;
            }
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null]) as $accountName) {
            $employee = EmployeeModel::query()
                ->select(['id', 'ecode', 'fname', 'mname', 'lname'])
                ->where('accname', $accountName)
                ->first();

            if ($employee) {
                return $employee;
            }
        }

        return null;
    }
}
