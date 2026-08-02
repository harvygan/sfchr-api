<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\EmployeeAccountCharge;
use Tests\TestCase;

final class CashAdvanceRelationshipTest extends TestCase
{
    public function test_cash_advance_belongs_to_relation_does_not_query_source_type_on_cash_advances(): void
    {
        $sql = (new EmployeeAccountCharge())->cashAdvance()->toSql();

        self::assertStringNotContainsString('source_type', $sql);
        self::assertStringContainsString('cash_advances', $sql);
    }
}
