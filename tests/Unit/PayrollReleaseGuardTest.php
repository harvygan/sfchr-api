<?php

namespace Tests\Unit;

use App\Exceptions\ReleasedPayrollLockedException;
use App\Services\Payroll\PayrollReleaseGuard;
use PHPUnit\Framework\TestCase;

class PayrollReleaseGuardTest extends TestCase
{
    public function test_draft_payroll_can_be_changed(): void
    {
        $guard = new PayrollReleaseGuard();

        $guard->assertDraft([
            (object) ['emid' => 10, 'payrel' => 0],
            (object) ['emid' => 11, 'payrel' => null],
        ], 'regenerate');

        $this->addToAssertionCount(1);
    }

    public function test_released_payroll_cannot_be_regenerated(): void
    {
        $this->expectException(ReleasedPayrollLockedException::class);
        $this->expectExceptionMessage('Cannot regenerate payroll for this cutoff');

        (new PayrollReleaseGuard())->assertDraft([
            (object) ['emid' => 10, 'payrel' => 1],
        ], 'regenerate');
    }

    public function test_released_payroll_cannot_be_deleted_and_counts_unique_employees(): void
    {
        $this->expectException(ReleasedPayrollLockedException::class);
        $this->expectExceptionMessage('payroll has already been released for 2 selected employees');

        (new PayrollReleaseGuard())->assertDraft([
            (object) ['emid' => 10, 'payrel' => 1],
            (object) ['emid' => 10, 'payrel' => 1],
            (object) ['emid' => 11, 'payrel' => 1],
        ], 'delete');
    }
}
