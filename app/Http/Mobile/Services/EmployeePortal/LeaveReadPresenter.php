<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services\EmployeePortal;

use App\Models\LeaveFile;
use App\Services\Leave\LeaveDurationService;
use DateTimeInterface;
use UnexpectedValueException;

/**
 * Builds the deliberately minimal, source-backed Leave mobile DTO.
 *
 * Leave type and approval status remain outside this base DTO. Employee-visible
 * workflow status is available through the separate owner-scoped batch status
 * projection backed by EmployeeLeaveStatusProjection.
 */
final class LeaveReadPresenter
{
    public function __construct(
        private readonly LeaveDurationService $durationService,
    ) {
    }

    /**
     * @return array{
     *     id:int,
     *     filing_date:?string,
     *     inclusive_from:?string,
     *     inclusive_to:?string,
     *     number_of_working_days:float,
     *     leave_days:float,
     *     duration_type:string,
     *     duration_label:string
     * }
     */
    public function present(LeaveFile $leave): array
    {
        $id = $leave->getKey();
        if (! is_int($id) && (! is_string($id) || ! ctype_digit($id))) {
            throw new UnexpectedValueException('Leave record has no valid key.');
        }

        $id = (int) $id;
        if ($id < 1) {
            throw new UnexpectedValueException('Leave record has no valid key.');
        }

        $duration = $this->durationService->displayForLeave($leave);

        return [
            'id' => $id,
            'filing_date' => $this->dateString($leave->filingdate),
            'inclusive_from' => $this->dateString($leave->dincfdate),
            'inclusive_to' => $this->dateString($leave->dinctdate),
            'number_of_working_days' => $this->requiredNumber(
                $leave->getAttribute('noworkday'),
                'noworkday',
            ),
            'leave_days' => $this->requiredNumber(
                $leave->getAttribute('leavenoday'),
                'leavenoday',
            ),
            'duration_type' => $duration['duration_type'],
            'duration_label' => $duration['duration_label'],
        ];
    }

    private function dateString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! $value instanceof DateTimeInterface) {
            throw new UnexpectedValueException('Leave date is not in the expected model format.');
        }

        return $value->format('Y-m-d');
    }

    private function requiredNumber(mixed $value, string $field): float
    {
        if (! is_numeric($value)) {
            throw new UnexpectedValueException('Required Leave value is unavailable: '.$field);
        }

        $number = (float) $value;
        if (! is_finite($number)) {
            throw new UnexpectedValueException('Required Leave value is invalid: '.$field);
        }

        return $number;
    }
}
