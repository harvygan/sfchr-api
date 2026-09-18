<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeModel;
use App\Models\EmployeePositionModel;
use PHPUnit\Framework\TestCase;

final class EmployeePositionPresentationTest extends TestCase
{
    public function test_relationship_title_takes_priority_over_numeric_legacy_designation(): void
    {
        $employee = new EmployeeModel(['designation' => '36']);
        $employee->setRelation('position', new EmployeePositionModel(['title' => 'Payroll Officer']));

        self::assertSame('Payroll Officer', $employee->displayPositionTitle());
    }

    public function test_meaningful_legacy_designation_is_used_when_position_is_missing(): void
    {
        $employee = new EmployeeModel(['designation' => 'Senior Supervisor']);
        $employee->setRelation('position', null);

        self::assertSame('Senior Supervisor', $employee->displayPositionTitle());
    }

    public function test_numeric_legacy_designation_is_never_presented(): void
    {
        $employee = new EmployeeModel(['designation' => '36']);
        $employee->setRelation('position', null);

        self::assertSame('—', $employee->displayPositionTitle());
    }

    public function test_missing_position_and_designation_use_neutral_fallback(): void
    {
        $employee = new EmployeeModel();
        $employee->setRelation('position', null);

        self::assertSame('—', $employee->displayPositionTitle());
    }

    public function test_numeric_historical_snapshot_is_normalized_without_mutating_it(): void
    {
        $storedSnapshot = '36';

        self::assertSame('—', EmployeeModel::displayPositionValue($storedSnapshot));
        self::assertSame('36', $storedSnapshot);
    }
}
