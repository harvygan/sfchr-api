<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EmployeeModel;
use App\Models\System\LogHistory;
use App\Models\UserManagement\UserModel;

final class FilingApproverAuditResolver
{
    public function latestActor(string $moduleKey, string $actionKey, string $activityPattern): ?EmployeeModel
    {
        $log = LogHistory::query()
            ->with('actorUser.employee.position')
            ->where('module_key', $moduleKey)
            ->where('action_key', $actionKey)
            ->where('activity', 'like', $activityPattern)
            ->orderByDesc('logid')
            ->first();

        return $this->employeeForUser($log?->actorUser);
    }

    public function employeeForUser(?UserModel $user): ?EmployeeModel
    {
        if (! $user) {
            return null;
        }

        if ($user->employee) {
            return $user->employee;
        }

        $accountNames = array_values(array_filter([
            trim((string) ($user->username ?? '')),
            trim((string) ($user->uname ?? '')),
        ]));

        if ($accountNames === []) {
            return null;
        }

        return EmployeeModel::query()
            ->with('position')
            ->whereIn('accname', $accountNames)
            ->first();
    }
}
