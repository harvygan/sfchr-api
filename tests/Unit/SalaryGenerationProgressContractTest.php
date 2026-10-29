<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class SalaryGenerationProgressContractTest extends TestCase
{
    public function test_salary_generation_modal_contains_accessible_progress_feedback(): void
    {
        $view = $this->source('resources/views/pages/transaction/payroll/salary.blade.php');

        foreach ([
            'salaryGenerationProgress',
            'salaryGenerationProgressTitle',
            'salaryGenerationProgressMessage',
            'salaryGenerationElapsed',
        ] as $id) {
            self::assertSame(1, substr_count($view, 'id="' . $id . '"'));
        }

        self::assertStringContainsString('role="status" aria-live="polite" hidden', $view);
        self::assertStringContainsString("md5_file(public_path('js/transaction/payroll/salary.js'))", $view);
    }

    public function test_generation_request_controls_progress_lifecycle_and_prevents_double_submission(): void
    {
        $script = $this->source('public/js/transaction/payroll/salary.js');

        self::assertStringContainsString('function startSalaryGenerationProgress()', $script);
        self::assertStringContainsString('function updateSalaryGenerationProgress()', $script);
        self::assertStringContainsString('function finishSalaryGenerationProgress(success, errorMessage = \'\', successMessage = \'\')', $script);
        self::assertStringContainsString("\$modal.find('input, select, button').prop('disabled', true);", $script);
        self::assertStringContainsString('salaryGenerationTimer = window.setInterval(updateSalaryGenerationProgress, 1000);', $script);
        self::assertStringContainsString("finishSalaryGenerationProgress(true, '', successMessage);", $script);
        self::assertStringContainsString('finishSalaryGenerationProgress(false, partialMessage);', $script);
    }

    public function test_progress_animation_has_success_error_and_reduced_motion_states(): void
    {
        $styles = $this->source('public/assets/css/transaction/payroll/salary.css');

        self::assertStringContainsString('@keyframes salary-progress-spin', $styles);
        self::assertStringContainsString('@keyframes salary-progress-slide', $styles);
        self::assertStringContainsString('.salary-generation-progress.is-complete', $styles);
        self::assertStringContainsString('.salary-generation-progress.is-error', $styles);
        self::assertStringContainsString('@media (prefers-reduced-motion: reduce)', $styles);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));

        self::assertIsString($source);

        return $source;
    }
}
