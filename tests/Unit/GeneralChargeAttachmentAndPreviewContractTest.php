<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class GeneralChargeAttachmentAndPreviewContractTest extends TestCase
{
    public function test_new_attachment_migration_is_forward_only_for_existing_request_data(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_09_29_000001_create_employee_charge_authorization_attachments.php'));

        self::assertIsString($migration);
        self::assertStringContainsString("Schema::create('employee_charge_authorization_attachments'", $migration);
        self::assertStringContainsString('$table->foreign(\'employee_charge_authorization_request_id\', \'ecaa_request_fk\')', $migration);
        self::assertStringContainsString('->cascadeOnDelete()', $migration);
        self::assertStringContainsString('$table->unique(\'employee_charge_authorization_request_id\', \'ecaa_request_unique\')', $migration);
        self::assertStringContainsString("Schema::dropIfExists('employee_charge_authorization_attachments')", $migration);
        self::assertStringNotContainsString('employee_charge_authorization_requests', trim(substr($migration, strpos($migration, 'public function down'))));
    }

    public function test_filing_ui_has_required_document_and_frequency_precedes_start(): void
    {
        $view = file_get_contents(resource_path('views/pages/transaction/general_charge_atd_filing.blade.php'));

        self::assertIsString($view);
        self::assertStringContainsString('id="gcSupportingDocument"', $view);
        self::assertStringContainsString('name="supporting_document"', $view);
        self::assertStringContainsString('required', substr($view, strpos($view, 'id="gcSupportingDocument"') - 40, 300));
        self::assertStringContainsString('Attach the supporting document for this Account Charge.', $view);
        self::assertStringContainsString('Reason / Description', $view);
        self::assertStringContainsString('id="gcDescription"', $view);
        self::assertStringNotContainsString('Filing remarks', $view);
        self::assertStringNotContainsString('gcFilingRemarks', $view);
        self::assertStringNotContainsString('name="filing_remarks"', $view);
        self::assertLessThan(strpos($view, 'Start of Deduction'), strpos($view, 'id="gcRegularFrequencyControls"'));
        self::assertLessThan(strpos($view, 'Schedule Preview'), strpos($view, 'Start of Deduction'));
    }

    public function test_preview_and_submission_validation_are_separate_and_upload_uses_multipart_form_data(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GeneralChargeAuthorizationController.php'));
        $service = file_get_contents(app_path('Services/GeneralChargeAuthorizationService.php'));
        $script = file_get_contents(public_path('js/transaction/general_charge_atd_filing.js'));

        self::assertIsString($controller);
        self::assertIsString($service);
        self::assertIsString($script);
        self::assertStringContainsString('previewRules()', $controller);
        self::assertStringContainsString("'description' => ['required', 'string', 'min:3', 'max:5000']", $controller);
        self::assertStringContainsString("'supporting_document' => \$this->attachments->validationRules()", $controller);
        self::assertStringContainsString('normalizeTerms($data, (int) ($data[\'employee_id\'] ?? 0), false)', $service);
        self::assertStringContainsString('new FormData($(\'#gcAccountChargeForm\')[0])', $script);
        self::assertStringContainsString("data.append('_token', CSRF)", $script);
        self::assertStringNotContainsString('filing_remarks:', $script);
        self::assertStringNotContainsString('gcFilingRemarks', $script);
        self::assertStringNotContainsString('!data.category', $script);
        self::assertStringContainsString('processData: false', $script);
        self::assertStringContainsString('contentType: false', $script);
    }

    public function test_approval_and_employee_authorization_remarks_remain_separate_from_filing_remarks(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Pages/Transactions/GeneralChargeAuthorizationController.php'));
        $service = file_get_contents(app_path('Services/GeneralChargeAuthorizationService.php'));
        $approvalScript = file_get_contents(public_path('js/employee_page/approval/account_charge_requests/account_charge_requests.js'));
        $employeeScript = file_get_contents(public_path('js/employee_page/retention/retention_approvals.js'));

        self::assertIsString($controller);
        self::assertIsString($service);
        self::assertIsString($approvalScript);
        self::assertIsString($employeeScript);
        self::assertStringContainsString("'remarks' => ['nullable', 'string', 'max:2000']", $controller);
        self::assertStringContainsString('department_approval_remarks', $service);
        self::assertStringContainsString('rejection_reason', $approvalScript);
        self::assertStringContainsString('generalChargeEmployeeRemarks', $employeeScript);
        self::assertStringContainsString('Optional remarks', $employeeScript);
    }

    public function test_attachment_policy_and_authorized_routes_are_present(): void
    {
        $service = file_get_contents(app_path('Services/GeneralChargeAttachmentService.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $approvalScript = file_get_contents(public_path('js/employee_page/approval/account_charge_requests/account_charge_requests.js'));

        self::assertIsString($service);
        self::assertIsString($routes);
        self::assertIsString($approvalScript);
        self::assertStringContainsString("'mimes:pdf,jpg,jpeg,png'", $service);
        self::assertStringContainsString('MAX_KILOBYTES = 10240', $service);
        self::assertStringContainsString('private/account-charges', $service);
        self::assertStringContainsString("Route::get('/management/{id}/attachment'", $routes);
        self::assertStringContainsString("Route::get('/{id}/attachment', 'departmentAttachment'", $routes);
        self::assertStringContainsString('View / Download Document', $approvalScript);
        self::assertStringContainsString('No supporting document', $approvalScript);
    }
}
