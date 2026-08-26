<?php

declare(strict_types=1);

namespace App\Services\Approval;

use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\LeaveFile;
use App\Models\UserManagement\UserModel;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class DepartmentApproverResolver
{
    public const MODE_AUTO_HEAD = 'AUTO_HEAD';
    public const MODE_AUTO_SUBSTITUTE = 'AUTO_SUBSTITUTE';
    public const MODE_MANUAL_REQUIRED = 'MANUAL_DEPARTMENT_HEAD_REQUIRED';
    public const SOURCE_HEAD = 'head';
    public const SOURCE_SUBSTITUTE = 'substitute';
    public const SOURCE_MANUAL = 'manual_department_head';

    private const PERMISSIONS = [
        'leave' => ['employee approval leave', 'view approval leave'],
        'official_business' => ['employee approval official business', 'view approval official business'],
        'travel_pass' => ['employee travel pass approvals approve', 'employee travel pass approvals view'],
        'travel_order' => ['employee approval travel order', 'view approval travel order'],
        'overtime_request' => ['employee approval overtime request', 'view approval overtime request'],
        // Employee-filed Retention requests use the existing Operations
        // Manager approval queue as their single Department approver stage.
        'retention' => ['operations manager retention approvals approve', 'operations manager retention approvals view'],
        'retention_withdrawal' => ['operations manager retention withdrawal approvals approve', 'operations manager retention withdrawal approvals view'],
        'cash_advance' => ['operations manager cash advance approvals approve', 'operations manager cash advance approvals view'],
    ];

    public function departmentSetupCandidates(): Collection
    {
        return EmployeeModel::query()
            ->with('position')
            ->where('emrem', 1)
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->filter(fn (EmployeeModel $employee) => $this->hasUsableEmployeeApprover($employee))
            ->values();
    }

    public function resolve(
        EmployeeModel $filingEmployee,
        string $filingType,
        CarbonInterface|string $from,
        CarbonInterface|string|null $to = null
    ): DepartmentApproverResolution {
        $fromDate = Carbon::parse($from)->startOfDay();
        $toDate = Carbon::parse($to ?: $from)->startOfDay();
        $department = DepartmentModel::query()
            ->with(['departmentHead.position', 'substituteHead.position'])
            ->find((int) ($filingEmployee->dept ?? 0));

        if (! $department) {
            return new DepartmentApproverResolution(
                self::MODE_MANUAL_REQUIRED,
                self::REASON_NO_DEPARTMENT,
                null,
                null,
                null,
                []
            );
        }

        $head = $department->departmentHead;
        $substitute = $department->substituteHead;
        $headSelf = $head && (int) $head->id === (int) $filingEmployee->id;
        $headEligible = $this->hasUsableEmployeeApprover($head, $filingType);
        $headOnApprovedLeave = $headEligible
            && $this->isOnApprovedLeave($head, $fromDate, $toDate);
        $headAvailable = $headEligible && ! $headOnApprovedLeave;

        if ($headAvailable && ! $headSelf) {
            return new DepartmentApproverResolution(
                self::MODE_AUTO_HEAD,
                self::REASON_HEAD_AVAILABLE,
                (int) $department->id,
                $head,
                self::SOURCE_HEAD
            );
        }

        if ($headSelf) {
            return $this->manual($filingEmployee, $department, $filingType, $fromDate, $toDate, self::REASON_HEAD_IS_FILING_EMPLOYEE);
        }

        // The configured Substitute is the automatic second level only when
        // the otherwise eligible Department Head is unavailable because of
        // effective approved Leave. Invalid/inactive/unusable Head data must
        // be resolved through the explicit manual fallback instead.
        if (! $headOnApprovedLeave) {
            return $this->manual($filingEmployee, $department, $filingType, $fromDate, $toDate, self::REASON_HEAD_AND_SUBSTITUTE_UNAVAILABLE);
        }

        $substituteSelf = $substitute && (int) $substitute->id === (int) $filingEmployee->id;
        $substituteAvailable = ! $substituteSelf
            && $this->isEligible($substitute, $filingType, $fromDate, $toDate)
            && ! $this->isOnApprovedLeave($substitute, $fromDate, $toDate);

        if ($substituteAvailable) {
            return new DepartmentApproverResolution(
                self::MODE_AUTO_SUBSTITUTE,
                self::REASON_HEAD_ON_APPROVED_LEAVE,
                (int) $department->id,
                $substitute,
                self::SOURCE_SUBSTITUTE
            );
        }

        $reason = $substituteSelf
            ? self::REASON_SUBSTITUTE_IS_FILING_EMPLOYEE
            : self::REASON_HEAD_AND_SUBSTITUTE_UNAVAILABLE;

        return $this->manual($filingEmployee, $department, $filingType, $fromDate, $toDate, $reason);
    }

    public function validateManualSelection(
        EmployeeModel $filingEmployee,
        string $filingType,
        CarbonInterface|string $from,
        CarbonInterface|string|null $to,
        int $candidateId
    ): EmployeeModel {
        $resolution = $this->resolve($filingEmployee, $filingType, $from, $to);
        if ($resolution->mode !== self::MODE_MANUAL_REQUIRED) {
            throw new \InvalidArgumentException('A manual Department Head is not permitted for the current filing state.');
        }

        foreach ($resolution->fallbackCandidates as $candidate) {
            if ((int) $candidate->id === $candidateId) {
                return $candidate;
            }
        }

        throw new \InvalidArgumentException('The selected Department Head is no longer eligible. Refresh the approver list and try again.');
    }

    public function hasUsableEmployeeApprover(?EmployeeModel $employee, ?string $filingType = null): bool
    {
        if (! $employee || (int) $employee->emrem !== 1) {
            return false;
        }

        $accounts = UserModel::query()
            ->where('employee_id', (int) $employee->id)
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE)
            ->get();

        foreach ($accounts as $account) {
            if ($account->roles()->where('is_employee_role', true)->exists()) {
                if ($filingType === null) {
                    return true;
                }

                foreach (self::PERMISSIONS[$filingType] ?? [] as $permission) {
                    if ($account->can($permission)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function isOnApprovedLeave(EmployeeModel $employee, CarbonInterface $from, CarbonInterface $to): bool
    {
        return LeaveFile::query()
            ->where('emid', (int) $employee->id)
            ->whereDate('dincfdate', '<=', $to->toDateString())
            ->whereDate('dinctdate', '>=', $from->toDateString())
            ->where('apprec', 1)
            ->where('hrrev', 1)
            ->whereHas('hrApprovalRecord', fn ($query) => $query->where('rem', 1))
            ->exists();
    }

    private function isEligible(?EmployeeModel $employee, string $filingType, CarbonInterface $from, CarbonInterface $to): bool
    {
        return $this->hasUsableEmployeeApprover($employee, $filingType)
            && ! $this->isOnApprovedLeave($employee, $from, $to);
    }

    private function manual(
        EmployeeModel $filingEmployee,
        ?DepartmentModel $department,
        string $filingType,
        CarbonInterface $from,
        CarbonInterface $to,
        string $reason
    ): DepartmentApproverResolution {
        $substituteId = (int) ($department?->substitute_head_employee_id ?? 0);
        $candidates = EmployeeModel::query()
            ->with('position')
            ->where('emrem', 1)
            ->whereIn('id', DepartmentModel::query()->whereNotNull('department_head_employee_id')->pluck('department_head_employee_id'))
            ->where('id', '!=', (int) $filingEmployee->id)
            ->when($substituteId > 0, fn ($query) => $query->where('id', '!=', $substituteId))
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->unique('id')
            ->filter(fn (EmployeeModel $candidate) => $this->hasUsableEmployeeApprover($candidate, $filingType))
            ->reject(fn (EmployeeModel $candidate) => $this->isOnApprovedLeave($candidate, $from, $to))
            ->values()
            ->all();

        if ($candidates === []) {
            $reason = self::REASON_NO_ELIGIBLE_FALLBACK;
        }

        return new DepartmentApproverResolution(
            self::MODE_MANUAL_REQUIRED,
            $reason,
            $department ? (int) $department->id : null,
            null,
            null,
            $candidates
        );
    }

    private const REASON_HEAD_AVAILABLE = 'HEAD_AVAILABLE';
    private const REASON_HEAD_ON_APPROVED_LEAVE = 'HEAD_ON_APPROVED_LEAVE';
    private const REASON_HEAD_IS_FILING_EMPLOYEE = 'HEAD_IS_FILING_EMPLOYEE';
    private const REASON_SUBSTITUTE_IS_FILING_EMPLOYEE = 'SUBSTITUTE_IS_FILING_EMPLOYEE';
    private const REASON_HEAD_AND_SUBSTITUTE_UNAVAILABLE = 'HEAD_AND_SUBSTITUTE_UNAVAILABLE';
    private const REASON_NO_ELIGIBLE_FALLBACK = 'NO_ELIGIBLE_FALLBACK_HEAD';
    private const REASON_NO_DEPARTMENT = 'NO_DEPARTMENT';
}
