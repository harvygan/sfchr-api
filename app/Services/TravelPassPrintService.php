<?php
namespace App\Services;
use App\Models\TravelPass;
use App\Models\TravelPassPrintSetting;
use App\Support\DisplayHumanName;
class TravelPassPrintService {
    private const DEFAULTS = [
        'template_type' => 'template_a',
        'company_name' => 'St. Ferdinand College',
        'show_logo' => true,
        'verified_by_name' => 'ANABEL A. GABRIEL',
        'verified_by_position' => 'EXECUTIVE SECRETARY',
        'approved_by_position' => 'OPERATIONS MANAGER',
        'noted_by_name' => 'AR. ARMANDO S. TAN / EDINA L. TAN',
        'noted_by_position' => 'PRESIDENT / VICE PRESIDENT',
    ];

    public function settings(int $branchId): TravelPassPrintSetting {
        return TravelPassPrintSetting::query()->where('branch_id', $branchId)->first()
            ?? (new TravelPassPrintSetting())->forceFill(['branch_id' => $branchId, ...self::DEFAULTS]);
    }

    public function settingsForPdfDownload(int $branchId): TravelPassPrintSetting
    {
        return $this->settings($branchId);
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

    public function payload(TravelPass $pass, ?TravelPassPrintSetting $settings = null): array {
        $pass->load([
            'employee.position', 'employee.branchDetail', 'branch',
            'operationsManager.position', 'departmentApprover.position',
            'presidentApprover.position', 'actionUser.employee.position', 'passengers',
            'tripOutGuard.position', 'tripInGuard.position',
        ]);
        $s = $settings ?? $this->settings((int) $pass->branch_id);
        $s->loadMissing(['approver.position', 'president.position']);
        $actorEmployee = $pass->actionUser?->employee;
        $designatedApprover = $pass->departmentApprover ?: $s->approver ?: $pass->operationsManager;
        $approvedBy = $pass->two_stage_approval
            ? ($pass->presidentApprover ?: $s->president)
            : ($pass->status === 'approved' ? ($actorEmployee ?: $designatedApprover) : $designatedApprover);
        $approvalHeading = 'APPROVED BY:';
        $approvalStatusLabel = match ($pass->status) {
            'pending' => 'For approval',
            'approved' => 'Approved' . ($pass->approved_at ? ' - ' . $pass->approved_at->format('F j, Y') : ''),
            'rejected' => 'Disapproved',
            default => ucfirst((string) $pass->status),
        };
        if ($pass->status === 'pending') {
            $approvalHeading = 'FOR APPROVAL BY:';
        }
        $approver = $approvedBy;
        $approvedByPosition = $pass->two_stage_approval
            ? 'President'
            : ($approvedBy?->position?->title ?: ($s->approved_by_position ?: 'President'));
        $rows = $pass->passengers->values();
        while ($rows->count() < 5) {
            $rows->push(null);
        }
        $nameFormatter = app(DisplayHumanName::class);
        $passengerDisplayNames = $rows->map(
            fn ($row): string => $nameFormatter->format($row?->name)
        )->all();
        $driverDisplayName = $nameFormatter->format($pass->driver);
        $approvedByDisplayName = $nameFormatter->format($approvedBy?->full_name);
        $verifiedByDisplayName = $nameFormatter->format($s->verified_by_name);
        $notedByDisplayName = $nameFormatter->format($s->noted_by_name);
        $branding = app(BranchBrandingService::class)->resolveForBranchId((int) $pass->branch_id);
        $logoExists = (bool) $s->show_logo && $branding['logo_exists'];
        $logoDataUri = $logoExists ? $branding['logo_data_uri'] : '';

        $passengers = $pass->passengers->values();
        $passengerRows = [];
        $rowCount = max(1, (int) ceil($passengers->count() / 2));
        for ($index = 0; $index < $rowCount; $index++) {
            $passengerRows[] = [
                'left' => $nameFormatter->format($passengers->get($index * 2)?->name),
                'right' => $nameFormatter->format($passengers->get($index * 2 + 1)?->name),
            ];
        }

        $vehicleType = trim((string) $pass->vehicle_plate);
        $plateNumber = '';
        if (preg_match('/^(.+?)\\s+[-\\x{2013}\\x{2014}]\\s+(.+)$/u', $vehicleType, $match)) {
            $vehicleType = trim($match[1]);
            $plateNumber = trim($match[2]);
        }

        $travelDate = $pass->travel_date ?: $pass->created_at;
        $year = (int) $travelDate?->format('Y');
        $month = (int) $travelDate?->format('n');
        $schoolYear = $year > 0
            ? ($month >= 6 ? $year . '-' . ($year + 1) : ($year - 1) . '-' . $year)
            : '';
        $origin = $pass->destination_from
            ?: ($s->company_address ?: ($pass->branch?->address ?: $pass->branch?->name));
        $approverDisplayName = $approvedByDisplayName;
        $recommendingName = $nameFormatter->format(
            $pass->two_stage_approval ? $designatedApprover?->full_name : $s->noted_by_name
        );
        $recommendingPosition = $pass->two_stage_approval
            ? 'Vice President for Administration'
            : ($s->noted_by_position ?: 'Vice President for Administration');
        $outGuardName = $nameFormatter->format($pass->tripOutGuard?->full_name);
        $inGuardName = $nameFormatter->format($pass->tripInGuard?->full_name);

        return compact(
            'pass',
            's',
            'rows',
            'passengerRows',
            'vehicleType',
            'plateNumber',
            'approvedByPosition',
            'approver',
            'approverDisplayName',
            'approvalHeading',
            'approvalStatusLabel',
            'passengerDisplayNames',
            'driverDisplayName',
            'approvedByDisplayName',
            'recommendingName',
            'recommendingPosition',
            'verifiedByDisplayName',
            'notedByDisplayName',
            'logoExists',
            'logoDataUri',
            'origin',
            'schoolYear',
            'outGuardName',
            'inGuardName',
        );
    }
}
