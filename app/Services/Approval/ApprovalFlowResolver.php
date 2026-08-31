<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\EmployeeModel;

class ApprovalFlowResolver
{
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

    public function managerOrGeneralManagerId(?int $fallbackEmployeeId = null): int
    {
        return (int) ($this->managerOrGeneralManager($fallbackEmployeeId)?->id ?? 0);
    }

}
