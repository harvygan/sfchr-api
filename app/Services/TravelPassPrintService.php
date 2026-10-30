<?php
namespace App\Services;
use App\Models\TravelPass;
use App\Models\TravelPassPrintSetting;
class TravelPassPrintService {
    private const DEFAULTS = [
        'template_type' => 'template_a',
        'company_name' => 'A&D GROUP INC.',
        'show_logo' => true,
        'verified_by_name' => 'ANABEL A. GABRIEL',
        'verified_by_position' => 'EXECUTIVE SECRETARY',
        'approved_by_position' => 'OPERATIONS MANAGER',
        'noted_by_name' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
        'noted_by_position' => 'PRESIDENT / VICE PRESIDENT',
    ];

    public function settings(int $branchId): TravelPassPrintSetting {
        return TravelPassPrintSetting::firstOrCreate(
            ['branch_id' => $branchId],
            self::DEFAULTS
        );
    }

    public function save(int $branchId, array $data, ?int $userId): TravelPassPrintSetting {
        $existing = TravelPassPrintSetting::where('branch_id', $branchId)->first();
        return TravelPassPrintSetting::updateOrCreate(
            ['branch_id' => $branchId],
            array_merge($data, [
                'updated_by' => $userId,
                'created_by' => $existing?->created_by ?: $userId,
            ])
        );
    }

    public function payload(TravelPass $pass): array {
        $pass->load(['employee.position', 'employee.branchDetail', 'branch', 'operationsManager.position', 'departmentApprover.position', 'actionUser.employee.position', 'passengers']);
        $s = $this->settings((int) $pass->branch_id);
        $approver = $pass->status === 'approved'
            ? (app(FilingApproverAuditResolver::class)->employeeForUser($pass->actionUser) ?: $pass->departmentApprover ?: $pass->operationsManager)
            : ($pass->departmentApprover ?: $pass->operationsManager);
        $approvedByPosition = PrintApproverPosition::label(
            $approver,
            $s->approved_by_position ?: 'OPERATIONS MANAGER'
        );
        $rows = $pass->passengers->values();
        while ($rows->count() < 5) {
            $rows->push(null);
        }
        return compact('pass', 's', 'rows', 'approvedByPosition', 'approver');
    }
}
