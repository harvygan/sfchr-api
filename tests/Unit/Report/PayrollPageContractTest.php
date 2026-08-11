<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use Illuminate\Support\Collection;
use Tests\TestCase;

class PayrollPageContractTest extends TestCase
{
    public function test_payroll_page_contains_period_download_and_letter_settings_contract(): void
    {
        $html = view('pages.report.payroll', [
            'branches' => new Collection(),
            'departments' => new Collection(),
        ])->render();

        foreach ([
            'filterBranch',
            'filterDepartment',
            'filterMonth',
            'filterYear',
            'filterPeriod',
            'filterCoverageType',
            'filterCoverageRun',
            'filterCoverageFrom',
            'filterCoverageTo',
            'filterOnHold',
            'btnDownload',
            'btnDownloadUbReplenishment',
            'btnDownloadPayrollLetter',
            'btnDownloadPayrollLetterPdf',
            'btnPayrollLetterSettings',
            'payrollLetterSettingsModal',
        ] as $id) {
            self::assertSame(1, substr_count($html, 'id="'.$id.'"'), $id.' must be rendered exactly once.');
        }

        self::assertStringContainsString("periods:", $html);
        self::assertStringContainsString("downloadPayrollLetter:", $html);
        self::assertStringContainsString("downloadPayrollLetterPdf:", $html);
        self::assertStringContainsString("letterSettings:", $html);

        $script = file_get_contents(public_path('js/report/payroll.js'));
        self::assertIsString($script);
        self::assertStringContainsString("text: 'Manual Selection'", $script);
        self::assertStringContainsString("const manualSelection = $('#filterCoverageRun').val() === '';", $script);
        self::assertStringContainsString("Using the manually selected payroll coverage.", $script);
    }

    public function test_payroll_script_defines_the_letter_settings_entry_point_before_runtime_use(): void
    {
        $script = file_get_contents(public_path('js/report/payroll.js'));

        self::assertIsString($script);
        self::assertStringContainsString('function openPayrollLetterSettings()', $script);
        self::assertStringContainsString("$('#btnPayrollLetterSettings').on('click', openPayrollLetterSettings);", $script);
        self::assertStringContainsString('function loadPeriods()', $script);
        self::assertStringContainsString('function getPayrollReportFilters()', $script);
    }
}
