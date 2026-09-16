<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DtrLatePostCoverageContractTest extends TestCase
{
    public function test_posted_late_status_is_scoped_to_the_selected_coverage_dates(): void
    {
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');

        self::assertGreaterThanOrEqual(3, substr_count($controller, "->whereDate('basedatefr',"));
        self::assertGreaterThanOrEqual(3, substr_count($controller, "->whereDate('basedateto',"));
        self::assertStringContainsString("'basedatefr' => \$basefrom", $controller);
        self::assertStringContainsString("'basedateto' => \$baseto", $controller);
    }

    public function test_history_requests_and_deletes_include_the_active_coverage(): void
    {
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');

        self::assertStringContainsString('base_from: f.base_from', $script);
        self::assertStringContainsString('base_to: f.base_to', $script);
        self::assertStringContainsString('function deleteLatePosted(dtrid, recmon, recyr, rtype, crtype, baseFrom, baseTo)', $script);
        self::assertStringContainsString('base_from: baseFrom', $script);
        self::assertStringContainsString('base_to: baseTo', $script);
    }

    public function test_migration_preserves_existing_salary_posts_and_backfills_their_coverage(): void
    {
        $migration = $this->source('database/migrations/2026_08_19_000010_add_coverage_dates_to_late_record_posts.php');

        self::assertStringContainsString("\$table->date('basedatefr')->nullable()", $migration);
        self::assertStringContainsString("\$table->date('basedateto')->nullable()", $migration);
        self::assertStringContainsString("DB::table('emlatededuc')", $migration);
        self::assertStringContainsString("DB::table('laterecordpost')->where('id', \$post->id)->update", $migration);
    }

    public function test_legacy_dtr_posting_accepts_weekly_post_periods(): void
    {
        $lateController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrLateRecordController.php');
        $overtimeController = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrOvertimeController.php');
        $lateView = $this->source('resources/views/pages/transaction/daily_time_record/late_record.blade.php');
        $overtimeView = $this->source('resources/views/pages/transaction/daily_time_record/overtime_record.blade.php');

        foreach (['1st Week', '2nd Week', '3rd Week', '4th Week', '5th Week'] as $label) {
            self::assertStringContainsString($label, $lateView);
            self::assertStringContainsString($label, $overtimeView);
        }

        self::assertStringContainsString("'post_cutoff' => ['required', 'string', 'in:1,2,3,4,5,6,7,8,15,30,1530']", $lateController);
        self::assertStringContainsString("'post_cutoff'  => ['required', 'string', 'in:15,30,1530,1,2,3,4,5,6,7,8']", $overtimeController);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
