<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DtrOperationProgressContractTest extends TestCase
{
    public function test_import_and_evaluation_use_the_progress_lifecycle(): void
    {
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');

        self::assertStringContainsString('function startDtrOperationProgress(title, message, controls)', $script);
        self::assertStringContainsString('function updateDtrOperationProgress(percent, message)', $script);
        self::assertStringContainsString('function finishDtrOperationProgress(title, message)', $script);
        self::assertStringContainsString("'Importing Raw Machine Logs'", $script);
        self::assertStringContainsString("'Evaluating Raw Logs'", $script);
        self::assertStringContainsString("finishDtrOperationProgress('Import successful!'", $script);
        self::assertStringContainsString("finishDtrOperationProgress('Evaluation successful!'", $script);
        self::assertStringNotContainsString('complete: function() {\n            Swal.close();', $script);
    }

    public function test_import_reports_real_upload_progress(): void
    {
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');

        self::assertStringContainsString("xhr.upload.addEventListener('progress'", $script);
        self::assertStringContainsString('event.lengthComputable', $script);
        self::assertStringContainsString('uploadedPercent', $script);
    }

    public function test_progress_is_accessible_and_respects_reduced_motion(): void
    {
        $script = $this->source('public/js/transaction/daily_time_record/dtr_record.js');
        $view = $this->source('resources/views/pages/transaction/daily_time_record/dtr_record.blade.php');

        self::assertStringContainsString('role="progressbar"', $script);
        self::assertStringContainsString('aria-valuenow="6"', $script);
        self::assertStringContainsString('@keyframes dtr-progress-shimmer', $view);
        self::assertStringContainsString('@media (prefers-reduced-motion:reduce)', $view);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
