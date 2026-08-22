<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DtrDateStatePersistenceContractTest extends TestCase
{
    public function test_dtr_date_range_is_saved_and_restored_from_browser_storage(): void
    {
        $script = file_get_contents(
            dirname(__DIR__, 2).'/public/js/transaction/daily_time_record/dtr_record.js'
        );

        self::assertIsString($script);
        self::assertStringContainsString(
            "const DTR_DATE_STATE_KEY = 'hrmis.dtr-record.date-state.v1';",
            $script
        );
        self::assertStringContainsString('function restoreDtrDateState()', $script);
        self::assertStringContainsString('window.localStorage.getItem(DTR_DATE_STATE_KEY)', $script);
        self::assertStringContainsString('function saveDtrDateState()', $script);
        self::assertStringContainsString('window.localStorage.setItem(DTR_DATE_STATE_KEY', $script);
        self::assertStringContainsString(
            "$('#baseDateFrom, #baseDateTo').on('change', function () {",
            $script
        );
        self::assertStringContainsString('initializeBaseDateState();', $script);
    }
}
