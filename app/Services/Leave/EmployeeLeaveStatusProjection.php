<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\EmployeeModel;
use App\Models\LeaveFile;

/**
 * Shared status mapping used by the employee Leave website and mobile API.
 * It deliberately does not expose approval records or administrative fields.
 */
final class EmployeeLeaveStatusProjection
{
    private const FOR_DEPARTMENT_CHECK = 'For checking of Department Approver';

    public function websiteLabel(LeaveFile $leave): string
    {
        // Preserve the established employee website fallback for legacy rows.
        return $this->knownLabel($leave) ?? self::FOR_DEPARTMENT_CHECK;
    }

    /** @return array{id:int,availability:'known'|'unknown',status:?string} */
    public function mobileProjection(LeaveFile $leave): array
    {
        $legacyStatus = $this->knownLabel($leave);
        $effective = $legacyStatus === null
            ? null
            : app(LeaveEffectiveStatusResolver::class)->resolve($leave);
        $status = $effective['status_label'] ?? null;

        return [
            'id' => (int) $leave->getKey(),
            'availability' => $status === null ? 'unknown' : 'known',
            'status' => $status,
        ];
    }

    /** @return array{id:int,availability:'known'|'unknown',status:?string,department_approver:string,hr_approver:string} */
    public function mobileDetailProjection(LeaveFile $leave): array
    {
        return $this->mobileProjection($leave) + [
            // The HRMIS employee Details response already exposes these two
            // display names under view employee leave and owner scope.
            'department_approver' => $this->employeeName($leave->headApprover),
            'hr_approver' => $this->employeeName($leave->hrApprover),
        ];
    }

    private function knownLabel(LeaveFile $leave): ?string
    {
        // Keep the exact precedence and labels from EmployeeLeaveController's
        // existing source mapping. Null flags have historically been cast to 0.
        $department = (int) ($leave->apprec ?? 0);
        $hr = (int) ($leave->hrrev ?? 0);

        if (! in_array($department, [0, 1, 2], true)
            || ! in_array($hr, [0, 1, 2], true)) {
            return null;
        }

        if ($department === 2) {
            return 'Disapproved by Department Approver';
        }

        if ($hr === 2) {
            return 'Disapproved';
        }

        if ($hr === 1) {
            return 'Approved';
        }

        if ($department === 1) {
            return 'Checked by Department Approver';
        }

        return self::FOR_DEPARTMENT_CHECK;
    }

    private function employeeName(mixed $employee): string
    {
        if (! $employee instanceof EmployeeModel) {
            return '';
        }

        return trim(
            ($employee->lname ?? '') . ', ' .
            ($employee->fname ?? '') .
            (! empty($employee->mname) ? ' ' . $employee->mname : ''),
        );
    }
}
