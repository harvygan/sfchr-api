<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class LeavePrintTemplateContractTest extends TestCase
{
    public function test_leave_print_settings_use_dynamic_signatory_labels(): void
    {
        $modal = $this->read('resources/views/pages/partials/leave/leave_print_settings_modal.blade.php');
        $javascript = $this->read('public/js/leave/leave_print.js');

        self::assertStringNotContainsString('name="approved_by_name"', $modal);
        self::assertStringNotContainsString('leaveApprovedByName', $modal . $javascript);

        foreach ([
            'approved_by_label',
            'approved_by_signature_label',
            'president_name',
            'president_label',
            'president_signature_label',
        ] as $field) {
            self::assertStringContainsString('name="' . $field . '"', $modal);
        }

        self::assertStringContainsString('settings.approved_by_label', $javascript);
        self::assertStringContainsString('settings.president_signature_label', $javascript);
    }

    public function test_leave_print_uses_editable_captions_without_date_and_time(): void
    {
        $view = $this->read('resources/views/pages/employee_page/filling/leave/leave_request_print.blade.php');
        $service = $this->read('app/Services/LeavePrintService.php');

        self::assertStringContainsString('{{ $signatories[\'operations_manager_label\'] }}', $view);
        self::assertStringContainsString('{{ $signatories[\'operations_manager_signature_label\'] }}', $view);
        self::assertStringContainsString('{{ $signatories[\'president_label\'] }}', $view);
        self::assertStringContainsString('{{ $signatories[\'president_signature_label\'] }}', $view);
        self::assertStringNotContainsString('Date &amp; Time', $view);
        self::assertStringNotContainsString('approved_by_name', $service);
    }

    private function read(string $relative): string
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
    }
}
