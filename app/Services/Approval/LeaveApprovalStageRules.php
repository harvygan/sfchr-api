<?php

declare(strict_types=1);

namespace App\Services\Approval;

use DomainException;

final class LeaveApprovalStageRules
{
    public const TIMEKEEPER_HEAD_HR = 'timekeeper_head_hr';
    public const HEAD_HR = 'head_hr';

    public function initial(string $profile): string
    {
        return match ($profile) {
            self::TIMEKEEPER_HEAD_HR => 'pending_timekeeper',
            self::HEAD_HR => 'pending_head',
            default => throw new DomainException('Unsupported leave approval profile.'),
        };
    }

    public function next(string $profile, string $state, string $action): string
    {
        $transitions = [
            'pending_timekeeper:review' => 'pending_head',
            'pending_head:approve' => 'pending_hr',
            'pending_hr:finalize' => 'finally_approved',
            'pending_timekeeper:reject' => 'rejected',
            'pending_head:reject' => 'rejected',
            'pending_hr:reject' => 'rejected',
            'pending_timekeeper:cancel' => 'cancelled',
            'pending_head:cancel' => 'cancelled',
            'pending_hr:cancel' => 'cancelled',
        ];
        $this->initial($profile);
        if ($profile === self::HEAD_HR && $state === 'pending_timekeeper') {
            throw new DomainException('The legacy approval profile does not have a Timekeeper stage.');
        }

        return $transitions[$state.':'.$action]
            ?? throw new DomainException('This leave approval action is out of order or already completed.');
    }

    public function stage(string $state): string
    {
        return match ($state) {
            'pending_timekeeper' => 'timekeeper',
            'pending_head' => 'department_head',
            'pending_hr' => 'hr_final',
            default => throw new DomainException('No approval stage is pending.'),
        };
    }
}
