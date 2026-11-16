<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Services\EmployeePortal\LeaveReadPresenter;
use App\Models\LeaveFile;
use App\Services\Leave\LeaveDurationService;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class EmployeeLeaveReadPresenterTest extends TestCase
{
    public function test_presenter_uses_duration_service_and_emits_only_source_backed_fields(): void
    {
        $dto = (new LeaveReadPresenter(new LeaveDurationService()))
            ->present($this->leave([
                'modleave' => 2,
                'modname' => 'Sensitive leave type detail',
                'spentname' => 'Sensitive reason',
                'purpose' => 'Sensitive purpose',
                'apprec' => 0,
                'hrrev' => 0,
            ]));

        self::assertSame([
            'id',
            'filing_date',
            'inclusive_from',
            'inclusive_to',
            'number_of_working_days',
            'leave_days',
            'duration_type',
            'duration_label',
        ], array_keys($dto));
        self::assertSame(17, $dto['id']);
        self::assertSame('2026-03-05', $dto['filing_date']);
        self::assertSame('2026-03-10', $dto['inclusive_from']);
        self::assertSame('2026-03-10', $dto['inclusive_to']);
        self::assertSame(0.5, $dto['number_of_working_days']);
        self::assertSame(0.5, $dto['leave_days']);
        self::assertSame('first_half', $dto['duration_type']);
        self::assertSame('Half Day - First Half (AM)', $dto['duration_label']);
        self::assertArrayNotHasKey('leave_type', $dto);
        self::assertArrayNotHasKey('status', $dto);
        self::assertArrayNotHasKey('emid', $dto);
        self::assertArrayNotHasKey('purpose', $dto);
        self::assertArrayNotHasKey('modname', $dto);
        self::assertArrayNotHasKey('spentname', $dto);
    }

    public function test_presenter_rejects_missing_required_day_values_instead_of_substituting_zero(): void
    {
        $leave = $this->leave(['noworkday' => null]);

        $this->expectException(UnexpectedValueException::class);
        (new LeaveReadPresenter(new LeaveDurationService()))->present($leave);
    }

    private function leave(array $overrides = []): TestPresenterLeaveFile
    {
        return new TestPresenterLeaveFile(array_replace([
            'id' => 17,
            'emid' => 41,
            'filingdate' => new \DateTimeImmutable('2026-03-05'),
            'dincfdate' => new \DateTimeImmutable('2026-03-10'),
            'dinctdate' => new \DateTimeImmutable('2026-03-10'),
            'noworkday' => 0.5,
            'leavenoday' => 0.5,
            'duration_type' => 'first_half',
        ], $overrides));
    }
}

/**
 * Raw synthetic attributes avoid Eloquent connection/cast setup in unit tests.
 */
final class TestPresenterLeaveFile extends LeaveFile
{
    public function __construct(private readonly array $fixture)
    {
    }

    public function getKey()
    {
        return $this->fixture['id'] ?? null;
    }

    public function getAttribute($key)
    {
        return $this->fixture[$key] ?? null;
    }
}
