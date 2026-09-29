<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\EnsureBackOfficeContext;
use App\Http\Middleware\EnsureEmployeeAccountIsActive;
use App\Http\Middleware\EnsureEmployeeContext;
use App\Http\Middleware\MarkBackOfficeNotificationRead;
use App\Models\EmployeeAccountCharge;
use App\Models\EmployeeAccountChargeSchedule;
use App\Models\EmployeeChargeAuthorizationRequest;
use App\Models\UserManagement\UserModel;
use App\Services\GeneralChargeAuthorizationService;
use App\Services\Payroll\EmployeeAccountChargeDeductionService;
use App\Services\Payroll\PayrollProtectedDeductionFinalizationService;
use App\Services\Payroll\PayrollProtectedDeductionOrchestrator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class GeneralChargeAuthorizationLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('General Charge lifecycle tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->baselineSchema();
        $migration = require database_path('migrations/2026_09_27_000001_create_general_charge_authorization_workflow.php');
        $migration->up();
        $v2Migration = require database_path('migrations/2026_09_27_000002_upgrade_general_charge_to_v2.php');
        $v2Migration->up();
        $attachmentMigration = require database_path('migrations/2026_09_29_000001_create_employee_charge_authorization_attachments.php');
        $attachmentMigration->up();

    }

    public function test_filing_is_frozen_and_creates_no_financial_charge_until_employee_authorizes(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);
        $request = $service->file($this->terms(), 7);

        self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT, $request->status);
        self::assertSame(EmployeeChargeAuthorizationRequest::STAGE_DEPARTMENT_APPROVAL, $request->workflow_stage);
        self::assertSame('pending', $request->department_approval_status);
        self::assertSame(0, DB::table('employee_account_charges')->count());
        self::assertSame(0, DB::table('employee_account_charge_schedules')->count());
        self::assertSame('ATD-CHG-2026-000001', $request->reference_no);
        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('event', 'filed')->count());
    }

    public function test_historical_filing_remarks_remain_readable_without_being_part_of_new_form_submission(): void
    {
        $request = app(GeneralChargeAuthorizationService::class)->file($this->terms([
            'filing_remarks' => 'Historical filing note retained for audit.',
        ]), 7);

        self::assertSame('Historical filing note retained for audit.', $request->fresh()->filing_remarks);
        self::assertSame('Historical filing note retained for audit.', EmployeeChargeAuthorizationRequest::query()->findOrFail($request->id)->filing_remarks);
    }

    public function test_authorization_activates_once_with_terms_evidence_and_canonical_schedules(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);
        $request = $service->file($this->terms(), 7);
        $this->approve($request);
        $authorized = $service->authorize((int) $request->id, 11, 11, '192.0.2.10', 'Synthetic test client/1.0', 'Reviewed the schedule.');
        $retry = $service->authorize((int) $request->id, 11, 11, '192.0.2.10', 'Synthetic test client/1.0', 'Reviewed the schedule.');

        self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED, $authorized->status);
        self::assertSame($authorized->employee_account_charge_id, $retry->employee_account_charge_id);
        self::assertSame(1, DB::table('employee_account_charges')->where('source_type', 'general_charge')->count());
        self::assertSame(4, DB::table('employee_account_charge_schedules')->count());
        self::assertSame('1000.01', (string) DB::table('employee_account_charges')->value('remaining_balance'));
        self::assertSame('authorized', DB::table('employee_account_charges')->value('source_type') === 'general_charge' ? 'authorized' : 'wrong-source');
        self::assertSame(11, (int) $authorized->employee_decision_user_id);
        self::assertSame('192.0.2.10', $authorized->employee_decision_ip);
        self::assertSame('Synthetic test client/1.0', $authorized->employee_decision_user_agent);
        self::assertSame('Reviewed the schedule.', $authorized->employee_remarks);
        self::assertSame(EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT_VERSION, $authorized->authorization_statement_version);
        self::assertSame('employee_authorized', DB::table('employee_charge_authorization_histories')->where('event', 'employee_authorized')->value('event'));
        self::assertSame('general_charge_activated', DB::table('employee_account_charge_histories')->where('action', 'general_charge_activated')->value('action'));
        self::assertSame(3, DB::table('employee_charge_authorization_histories')->count());
        self::assertSame(['250.00', '250.00', '250.00', '250.01'], DB::table('employee_account_charge_schedules')->orderBy('installment_sequence')->pluck('scheduled_amount')->map(fn ($value) => (string) $value)->all());
    }

    public function test_wrong_employee_cannot_authorize_and_decline_or_cancel_never_create_a_charge(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);
        $wrongOwnerRequest = $service->file($this->terms(), 7);
        $this->approve($wrongOwnerRequest);
        try {
            $service->authorize((int) $wrongOwnerRequest->id, 12, 12, null, null);
            self::fail('An employee other than the request owner was allowed to authorize it.');
        } catch (NotFoundHttpException) {
            self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_PENDING, $wrongOwnerRequest->fresh()->status);
        }

        $declined = $service->file($this->terms(['total_amount' => '50.00', 'number_of_installments' => 1]), 7);
        $this->approve($declined);
        $service->decline((int) $declined->id, 11, 11, 'I disagree with this charge.', '192.0.2.11', 'Synthetic test client/1.0');
        $cancelled = $service->file($this->terms(['total_amount' => '25.00', 'number_of_installments' => 1]), 7);
        $service->cancel((int) $cancelled->id, 7, 'Filed in error; superseded by a corrected request.', '192.0.2.12', 'Synthetic test client/1.0');

        self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_DECLINED, $declined->fresh()->status);
        self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_CANCELLED, $cancelled->fresh()->status);
        self::assertSame(0, DB::table('employee_account_charges')->count());
        self::assertSame(0, DB::table('employee_account_charge_schedules')->count());
        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('event', 'employee_declined')->count());
        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('event', 'cancelled')->count());
    }

    public function test_stale_terminal_operations_are_serialized_and_cancellation_is_single_transition(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);

        $authorizeWins = $service->file($this->terms(['total_amount' => '60.00', 'number_of_installments' => 1]), 7);
        $this->approve($authorizeWins);
        $service->authorize((int) $authorizeWins->id, 11, 11, '192.0.2.30', 'race-test');
        try {
            $service->cancel((int) $authorizeWins->id, 7, 'Stale cancellation', '192.0.2.31', 'race-test');
            self::fail('Cancellation after authorization should be rejected.');
        } catch (ValidationException) {
            self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED, $authorizeWins->fresh()->status);
            self::assertSame(1, DB::table('employee_account_charges')->where('source_type', 'general_charge')->count());
        }

        $cancelWins = $service->file($this->terms(['total_amount' => '40.00', 'number_of_installments' => 1]), 7);
        $service->cancel((int) $cancelWins->id, 7, 'Cancellation won first', '192.0.2.32', 'race-test');
        try {
            $service->authorize((int) $cancelWins->id, 11, 11, '192.0.2.33', 'race-test');
            self::fail('Authorization after cancellation should be rejected.');
        } catch (ValidationException) {
            self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_CANCELLED, $cancelWins->fresh()->status);
            self::assertNull($cancelWins->fresh()->employee_account_charge_id);
        }

        $declineWins = $service->file($this->terms(['total_amount' => '30.00', 'number_of_installments' => 1]), 7);
        $this->approve($declineWins);
        $service->decline((int) $declineWins->id, 11, 11, 'Declined first', '192.0.2.34', 'race-test');
        try {
            $service->cancel((int) $declineWins->id, 7, 'Stale cancellation after decline', '192.0.2.35', 'race-test');
            self::fail('Cancellation after decline should be rejected.');
        } catch (ValidationException) {
            self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_DECLINED, $declineWins->fresh()->status);
        }

        $cancelThenDecline = $service->file($this->terms(['total_amount' => '20.00', 'number_of_installments' => 1]), 7);
        $service->cancel((int) $cancelThenDecline->id, 7, 'Cancelled first', '192.0.2.36', 'race-test');
        try {
            $service->decline((int) $cancelThenDecline->id, 11, 11, 'Stale decline', '192.0.2.37', 'race-test');
            self::fail('Decline after cancellation should be rejected.');
        } catch (ValidationException) {
            self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_CANCELLED, $cancelThenDecline->fresh()->status);
        }

        $doubleCancel = $service->file($this->terms(['total_amount' => '10.00', 'number_of_installments' => 1]), 7);
        $service->cancel((int) $doubleCancel->id, 7, 'First cancellation', '192.0.2.38', 'race-test');
        try {
            $service->cancel((int) $doubleCancel->id, 7, 'Duplicate cancellation', '192.0.2.39', 'race-test');
            self::fail('A duplicate cancellation should not create another transition.');
        } catch (ValidationException) {
            self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_CANCELLED, $doubleCancel->fresh()->status);
            self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('request_id', $doubleCancel->id)->where('event', 'cancelled')->count());
        }

        self::assertSame(1, DB::table('employee_account_charges')->where('source_type', 'general_charge')->count());
        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('request_id', $authorizeWins->id)->where('event', 'employee_authorized')->count());
        foreach ([$cancelWins, $declineWins, $cancelThenDecline, $doubleCancel] as $nonAuthorized) {
            self::assertNull($nonAuthorized->fresh()->employee_account_charge_id);
        }
    }

    public function test_report_keeps_records_visible_when_optional_filters_are_null(): void
    {
        app(GeneralChargeAuthorizationService::class)->file($this->terms(), 7);
        $request = Request::create('/report/account-charges/list', 'GET', [
            'category' => null,
            'search' => null,
            'department_status' => null,
            'employee_status' => null,
            'financial_status' => null,
        ]);

        $response = app(\App\Http\Controllers\Pages\Transactions\EmployeeAccountChargeController::class)->reportList($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $response->getData(true)['data']);
        self::assertSame('not_activated', $response->getData(true)['data'][0]['financial_status']);
        self::assertNull($response->getData(true)['data'][0]['paid_amount']);
        self::assertNull($response->getData(true)['data'][0]['remaining_balance']);
    }

    public function test_filing_employee_search_http_payload_and_store_accept_the_selected_active_employee(): void
    {
        $this->withoutMiddleware([
            EnsureBackOfficeContext::class,
            EnsureEmployeeAccountIsActive::class,
            EnsureEmployeeContext::class,
            MarkBackOfficeNotificationRead::class,
        ]);
        DB::table('employee')->insert([
            'id' => 13, 'ecode' => 'SYN-013', 'fname' => 'Inactive', 'lname' => 'Employee',
            'dept' => 1, 'branch' => 1, 'emrem' => 0,
        ]);
        $this->grantDirectPermission(7, 'transaction general charge atd file');
        $filer = UserModel::query()->findOrFail(7);

        $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.employees', ['q' => 'SYN-011']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', 11)
            ->assertJsonPath('results.0.text', 'SYN-011 - Test Employee')
            ->assertJsonPath('results.0.employee_code', 'SYN-011')
            ->assertJsonPath('results.0.employee_name', 'Test Employee');

        $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.employees', ['q' => 'Other']))
            ->assertOk()
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', 12);

        $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.employees', ['q' => 'SYN-013']))
            ->assertOk()
            ->assertJsonCount(0, 'results');

        $this->actingAs($filer)
            ->postJson(route('approval.department-approver-preview'), [
                'employee_id' => 11,
                'filing_type' => 'general_charge',
                'from' => '2026-09-25',
                'to' => '2026-09-25',
            ])
            ->assertOk()
            ->assertJsonPath('data.automatic_approver.employee_id', 12);

        $regularBrowserPayload = $this->terms([
            'employee_id' => 11,
            'total_amount' => '1000.00',
            'number_of_installments' => 4,
            'start_period' => '2026-09',
            'start_cutoff' => '2',
        ]);
        $this->actingAs($filer)
            ->postJson(route('transaction.account_charge.preview'), $regularBrowserPayload)
            ->assertOk()
            ->assertJsonPath('data.0.label', 'September 2026 — 30th Cut-off')
            ->assertJsonPath('data.0.amount', '250.00');

        $weeklyBrowserPayload = $this->terms([
            'employee_id' => 11,
            'total_amount' => '1000.00',
            'number_of_installments' => 4,
            'frequency' => EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY,
            'start_period' => '2026-09',
            'start_week' => '2',
            'start_cutoff' => '2', // A stale hidden Regular value is ignored for Weekly.
        ]);
        $this->actingAs($filer)
            ->postJson(route('transaction.account_charge.preview'), $weeklyBrowserPayload)
            ->assertOk()
            ->assertJsonPath('data.0.label', 'September 2026 — 2nd Week')
            ->assertJsonPath('data.0.payroll_period', 5)
            ->assertJsonPath('data.0.amount', '250.00');

        $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.weekly-periods', ['start_period' => '2026-02']))
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.week', 1)
            ->assertJsonPath('data.0.payroll_period', 4)
            ->assertJsonPath('data.0.key', '2026-02-1');

        $this->actingAs($filer)
            ->post(route('transaction.account_charge.store'), [...$regularBrowserPayload, 'description' => 'A valid charge description.', 'supporting_document' => UploadedFile::fake()->create('supporting-document.pdf', 20, 'application/pdf')])
            ->assertCreated()
            ->assertJsonPath('data.id', 1);
        self::assertSame(11, (int) DB::table('employee_charge_authorization_requests')->value('employee_id'));

        $employeeAccount = UserModel::query()->findOrFail(11);
        $this->actingAs($employeeAccount)
            ->getJson(route('transaction.account_charge.employees'))
            ->assertForbidden();
    }

    public function test_preview_does_not_require_description_or_attachment_but_filing_does(): void
    {
        $this->withoutMiddleware([EnsureBackOfficeContext::class, MarkBackOfficeNotificationRead::class]);
        $this->grantDirectPermission(7, 'transaction general charge atd file');
        $filer = UserModel::query()->findOrFail(7);
        $payload = $this->terms([
            'description' => '',
            'total_amount' => '1000.00',
            'number_of_installments' => 2,
            'regular_periods' => [1, 2],
            'auto_start_period' => 1,
            'start_period' => '2026-09',
            'start_pay_period' => 1,
        ]);

        $this->actingAs($filer)
            ->postJson(route('transaction.account_charge.preview'), $payload)
            ->assertOk()
            ->assertJsonPath('data.0.amount', '500.00')
            ->assertJsonPath('data.1.amount', '500.00');

        $this->actingAs($filer)
            ->postJson(route('transaction.account_charge.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['description', 'supporting_document']);

        Storage::fake('local');
        $complete = array_replace($payload, [
            'description' => 'A valid charge description.',
            'supporting_document' => UploadedFile::fake()->create('supporting-document.pdf', 20, 'application/pdf'),
        ]);
        $this->actingAs($filer)
            ->post(route('transaction.account_charge.store'), $complete)
            ->assertCreated();

        $attachment = DB::table('employee_charge_authorization_attachments')->first();
        self::assertNotNull($attachment);
        self::assertSame('supporting-document.pdf', $attachment->original_filename);
        self::assertTrue(Storage::disk('local')->exists($attachment->storage_path));
    }

    public function test_attachment_migration_enforces_one_document_and_rolls_back_without_touching_requests(): void
    {
        $request = app(GeneralChargeAuthorizationService::class)->file($this->terms(), 7);
        $metadata = [
            'employee_charge_authorization_request_id' => $request->id,
            'storage_path' => 'private/account-charges/1/checksum.pdf',
            'original_filename' => 'supporting-document.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'checksum_sha256' => str_repeat('a', 64),
            'uploaded_by_user_id' => 7,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('employee_charge_authorization_attachments')->insert($metadata);
        self::assertSame(1, DB::table('employee_charge_authorization_attachments')->count());

        try {
            DB::table('employee_charge_authorization_attachments')->insert($metadata);
            self::fail('A second supporting document was accepted for one Account Charge request.');
        } catch (\Throwable) {
            self::assertSame(1, DB::table('employee_charge_authorization_attachments')->count());
        }

        $migration = require database_path('migrations/2026_09_29_000001_create_employee_charge_authorization_attachments.php');
        $migration->down();

        self::assertFalse(Schema::hasTable('employee_charge_authorization_attachments'));
        self::assertTrue(Schema::hasTable('employee_charge_authorization_requests'));
        self::assertSame(1, DB::table('employee_charge_authorization_requests')->where('id', $request->id)->count());

        $migration->up();
        self::assertTrue(Schema::hasTable('employee_charge_authorization_attachments'));
    }

    public function test_new_filing_attachment_policy_accepts_supported_images_and_rejects_invalid_or_oversized_files(): void
    {
        $this->withoutMiddleware([EnsureBackOfficeContext::class, MarkBackOfficeNotificationRead::class]);
        $this->grantDirectPermission(7, 'transaction general charge atd file');
        Storage::fake('local');
        $filer = UserModel::query()->findOrFail(7);

        foreach ([
            ['supporting-document.jpg', 'image/jpeg'],
            ['supporting-document.jpeg', 'image/jpeg'],
            ['supporting-document.png', 'image/png'],
        ] as [$name, $mime]) {
            $response = $this->actingAs($filer)->post(route('transaction.account_charge.store'), [
                ...$this->terms(['description' => 'Supported image document.']),
                'supporting_document' => UploadedFile::fake()->create($name, 20, $mime),
            ]);

            $response->assertCreated();
        }

        $this->actingAs($filer)
            ->post(route('transaction.account_charge.store'), [
                ...$this->terms(['description' => 'Invalid document type.']),
                'supporting_document' => UploadedFile::fake()->create('unsupported.txt', 20, 'text/plain'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('supporting_document');

        $this->actingAs($filer)
            ->post(route('transaction.account_charge.store'), [
                ...$this->terms(['description' => 'Oversized document.']),
                'supporting_document' => UploadedFile::fake()->create('oversized.pdf', 10241, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('supporting_document');

        self::assertSame(3, DB::table('employee_charge_authorization_requests')->count());
        self::assertSame(3, DB::table('employee_charge_authorization_attachments')->count());
    }

    public function test_attachment_download_is_available_to_filer_and_department_approver_but_not_unauthorized_user(): void
    {
        $this->withoutMiddleware([
            EnsureBackOfficeContext::class,
            EnsureEmployeeAccountIsActive::class,
            EnsureEmployeeContext::class,
            MarkBackOfficeNotificationRead::class,
        ]);
        $this->grantDirectPermission(7, 'transaction general charge atd file');
        Storage::fake('local');
        $request = app(GeneralChargeAuthorizationService::class)->file([
            ...$this->terms(),
            'supporting_document' => UploadedFile::fake()->create('review-document.pdf', 20, 'application/pdf'),
        ], 7);

        $this->actingAs(UserModel::query()->findOrFail(7))
            ->get(route('transaction.account_charge.management.attachment', ['id' => $request->id]))
            ->assertOk();

        $this->actingAs(UserModel::query()->findOrFail(12))
            ->get(route('employee_page.approval.account_charge_requests.attachment', ['id' => $request->id]))
            ->assertOk();

        $this->actingAs(UserModel::query()->findOrFail(11))
            ->get(route('transaction.account_charge.management.attachment', ['id' => $request->id]))
            ->assertForbidden();
    }

    public function test_retention_style_frequency_selection_and_automatic_start_drive_account_charge_periods(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);

        $regular = $this->terms([
            'employee_id' => 11,
            'total_amount' => '1000.00',
            'number_of_installments' => 3,
            'auto_start_period' => 1,
            'regular_periods' => [2],
        ]);
        $regularRows = $service->preview($regular);

        self::assertCount(3, $regularRows);
        self::assertSame(['333.33', '333.33', '333.34'], array_column($regularRows, 'amount'));
        self::assertTrue(collect($regularRows)->every(fn (array $row): bool => (int) $row['cutoff'] === 2));
        self::assertSame('automatic', $service->file($regular, 7)->frozen_terms['start_period_mode']);

        $weekly = $this->terms([
            'employee_id' => 11,
            'total_amount' => '1000.00',
            'number_of_installments' => 4,
            'frequency' => EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY,
            'auto_start_period' => 1,
            'weekly_periods' => [2, 4],
        ]);
        $weeklyRows = $service->preview($weekly);

        self::assertCount(4, $weeklyRows);
        self::assertTrue(collect($weeklyRows)->every(fn (array $row): bool => in_array((int) $row['week'], [2, 4], true)));
        self::assertSame(['250.00', '250.00', '250.00', '250.00'], array_column($weeklyRows, 'amount'));
    }

    public function test_new_schedule_rejects_missing_frequency_selection_and_ineligible_manual_start(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);

        try {
            $service->preview($this->terms([
                'auto_start_period' => 1,
                'regular_periods' => [],
            ]));
            self::fail('A regular schedule without a selected cutoff must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('regular_periods', $exception->errors());
        }

        try {
            $this->invokeWithoutRegularSelectionField($service);
            self::fail('A new-style regular schedule without a frequency field must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('regular_periods', $exception->errors());
        }

        try {
            $service->preview($this->terms([
                'auto_start_period' => 0,
                'start_month' => '2020-01',
                'start_pay_period' => 1,
                'regular_periods' => [1],
            ]));
            self::fail('A manual start before the employee eligibility window must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('start_month', $exception->errors());
        }
    }

    private function invokeWithoutRegularSelectionField(GeneralChargeAuthorizationService $service): array
    {
        $terms = $this->terms(['auto_start_period' => 1]);
        unset($terms['regular_periods']);

        return $service->preview($terms);
    }

    public function test_category_http_source_shares_active_filing_and_all_setup_rows(): void
    {
        $this->withoutMiddleware([EnsureBackOfficeContext::class, MarkBackOfficeNotificationRead::class]);
        DB::table('employee_charge_categories')->where('code', 'other')->update(['is_active' => false]);
        DB::table('muser')->insert(['id' => 8, 'fullname' => 'Synthetic Setup User', 'username' => 'setup']);
        $this->grantDirectPermission(7, 'transaction general charge atd file');
        $this->grantDirectPermission(8, 'transaction general charge setup manage');
        $filer = UserModel::query()->findOrFail(7);
        $setupUser = UserModel::query()->findOrFail(8);

        $filingRows = $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.categories.list'))
            ->assertOk()
            ->json('data');
        self::assertNotEmpty($filingRows);
        self::assertNotContains('other', array_column($filingRows, 'code'));
        self::assertArrayHasKey('sort_order', $filingRows[0]);

        $setupRows = $this->actingAs($setupUser)
            ->getJson(route('transaction.account_charge.categories.list'))
            ->assertOk()
            ->json('data');
        self::assertContains('other', array_column($setupRows, 'code'));
        self::assertFalse((bool) $setupRows[array_search('other', array_column($setupRows, 'code'), true)]['is_active']);

        $created = $this->actingAs($setupUser)
            ->postJson(route('transaction.account_charge.categories.store'), [
                'code' => 'ui_test_category', 'label' => 'UI Test Category', 'sort_order' => 75, 'is_active' => 1,
            ])->assertCreated()->json('data');
        self::assertSame('ui_test_category', $created['code']);

        $this->actingAs($setupUser)
            ->postJson(route('transaction.account_charge.categories.store'), [
                'code' => 'ui_test_category', 'label' => 'Duplicate', 'sort_order' => 76, 'is_active' => 1,
            ])->assertUnprocessable();

        $this->actingAs($setupUser)
            ->putJson(route('transaction.account_charge.categories.update', ['id' => $created['id']]), [
                'code' => 'ui_test_category', 'label' => 'Renamed UI Test Category', 'sort_order' => 80, 'is_active' => 0,
            ])->assertOk();

        $inactiveSetupRows = $this->actingAs($setupUser)
            ->getJson(route('transaction.account_charge.categories.list'))->assertOk()->json('data');
        $inactive = collect($inactiveSetupRows)->firstWhere('code', 'ui_test_category');
        self::assertSame('Renamed UI Test Category', $inactive['label']);
        self::assertSame(80, (int) $inactive['sort_order']);
        self::assertFalse((bool) $inactive['is_active']);

        $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.categories.list'))
            ->assertOk()
            ->assertJsonMissing(['code' => 'ui_test_category']);

        $this->actingAs($setupUser)
            ->putJson(route('transaction.account_charge.categories.update', ['id' => $created['id']]), [
                'code' => 'ui_test_category', 'label' => 'Renamed UI Test Category', 'sort_order' => 80, 'is_active' => 1,
            ])->assertOk();
        $this->actingAs($filer)
            ->getJson(route('transaction.account_charge.categories.list'))
            ->assertOk()
            ->assertJsonFragment(['code' => 'ui_test_category', 'label' => 'Renamed UI Test Category']);
    }

    private function grantDirectPermission(int $userId, string $name): void
    {
        $permissionId = DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->value('id');
        self::assertNotNull($permissionId, "Missing test permission {$name}.");
        DB::table('model_has_permissions')->insertOrIgnore([
            'permission_id' => (int) $permissionId,
            'model_type' => UserModel::class,
            'model_id' => $userId,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_general_charge_generation_is_provisional_and_release_posts_once(): void
    {
        $service = app(GeneralChargeAuthorizationService::class);
        $request = $service->file($this->terms([
            'total_amount' => '100.00',
            'number_of_installments' => 1,
        ]), 7);
        $this->approve($request);
        $request = $service->authorize((int) $request->id, 11, 11, '192.0.2.20', 'Synthetic payroll test/1.0');
        $charge = $request->accountCharge;
        $schedule = $charge->schedules->firstOrFail();

        $accountChargeDeductions = app(EmployeeAccountChargeDeductionService::class);
        $currentRows = $accountChargeDeductions->dueRowsForEmployee(
            employeeId: 11,
            month: 9,
            year: 2026,
            period: 1,
            coverageType: 'cutoff',
            coverageFrom: '2026-09-01',
            coverageTo: '2026-09-15',
            payrollRunKey: 'synthetic-general-charge-run',
        );
        self::assertCount(1, $currentRows);
        self::assertSame(EmployeeAccountCharge::SOURCE_GENERAL_CHARGE, $currentRows->first()->charge_source_type);

        $plan = app(PayrollProtectedDeductionOrchestrator::class)->process(
            employeeId: 11,
            month: 9,
            year: 2026,
            period: 1,
            netBeforeProtectedCents: 200000,
            payrollRunKey: 'synthetic-general-charge-run',
            coverageType: 'cutoff',
            coverageFrom: '2026-09-01',
            coverageTo: '2026-09-15',
            currentCashAdvanceRows: $currentRows,
            currentRetentionRows: [],
        );

        self::assertCount(1, $plan['rows']);
        self::assertSame('general_charge', $plan['rows'][0]['protected_snapshot_actions'][0]['domain']);
        self::assertSame(100.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(EmployeeAccountChargeSchedule::STATUS_PENDING, $schedule->fresh()->status);
        self::assertSame(0, DB::table('employee_account_charge_deductions')->count());

        DB::table('payrelease')->insert([
            'emid' => 11,
            'payid' => (int) $plan['rows'][0]['payid'],
            'paytype' => (int) $plan['rows'][0]['paytype'],
            'lmnth' => 9,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => 0,
            'onhold' => 0,
            'eeamt' => $plan['rows'][0]['amount'],
            'payroll_coverage_type' => 'cutoff',
            'payroll_coverage_from' => '2026-09-01',
            'payroll_coverage_to' => '2026-09-15',
            'employee_account_charge_id' => (int) $charge->id,
            'employee_account_charge_schedule_id' => (int) $schedule->id,
            'charge_source_type' => EmployeeAccountCharge::SOURCE_GENERAL_CHARGE,
            'payroll_run_key' => 'synthetic-general-charge-run',
            'protected_deduction_snapshot' => json_encode([
                'version' => 1,
                'actions' => $plan['rows'][0]['protected_snapshot_actions'],
            ], JSON_THROW_ON_ERROR),
        ]);
        $scope = ['month' => 9, 'year' => 2026, 'cutoff' => 1, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff'];

        $finalizer = app(PayrollProtectedDeductionFinalizationService::class);
        self::assertSame(['row_count' => 1, 'already_released' => false], $finalizer->releaseEmployeeScope(11, $scope));
        self::assertSame(['row_count' => 1, 'already_released' => true], $finalizer->releaseEmployeeScope(11, $scope));

        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('status', 'posted')->count());
        self::assertSame(100.0, (float) $charge->fresh()->paid_amount);
        self::assertSame(0.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(EmployeeAccountCharge::STATUS_FULLY_PAID, $charge->fresh()->status);
        self::assertSame(EmployeeAccountChargeSchedule::STATUS_DEDUCTED, $schedule->fresh()->status);
        self::assertSame(EmployeeChargeAuthorizationRequest::STATUS_COMPLETED, $request->fresh()->status);
        self::assertSame(1, (int) DB::table('payrelease')->value('payrel'));
    }

    private function baselineSchema(): void
    {
        Schema::create('employee', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('ecode')->nullable();
            $table->string('fname')->nullable();
            $table->string('mname')->nullable();
            $table->string('lname')->nullable();
            $table->unsignedInteger('dept')->nullable();
            $table->unsignedInteger('branch')->nullable();
            $table->unsignedInteger('empos')->nullable();
            $table->string('designation')->nullable();
            $table->date('entrydate')->nullable();
            $table->date('dateperma')->nullable();
            $table->date('dateeffect')->nullable();
            $table->boolean('emrem')->default(true);
            $table->date('inactive_date')->nullable();
        });
        Schema::create('comoffice', function (Blueprint $table): void { $table->increments('id'); $table->string('name')->nullable(); });
        Schema::create('combranch', function (Blueprint $table): void { $table->increments('id'); $table->string('name')->nullable(); });
        Schema::create('department', function (Blueprint $table): void { $table->increments('id'); $table->string('name')->nullable(); });
        Schema::create('muser', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('fullname')->nullable();
            $table->string('username')->nullable();
            $table->unsignedInteger('employee_id')->nullable();
            $table->string('account_context', 20)->nullable();
        });
        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('document_type', 50);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['document_type', 'year'], 'doc_seq_type_year_unique');
        });
        Schema::create('employee_account_charges', function (Blueprint $table): void {
            $table->id();
            foreach ([
                'employee_id' => fn () => $table->unsignedInteger('employee_id'),
                'source_type' => fn () => $table->string('source_type', 50),
                'source_id' => fn () => $table->unsignedBigInteger('source_id')->nullable(),
                'deduction_id' => fn () => $table->unsignedInteger('deduction_id')->nullable(),
                'original_amount' => fn () => $table->decimal('original_amount', 12, 2),
                'approved_amount' => fn () => $table->decimal('approved_amount', 12, 2),
                'paid_amount' => fn () => $table->decimal('paid_amount', 12, 2),
                'remaining_balance' => fn () => $table->decimal('remaining_balance', 12, 2),
                'deduction_per_payroll' => fn () => $table->decimal('deduction_per_payroll', 12, 2),
                'amortization_basis' => fn () => $table->string('amortization_basis', 30)->nullable(),
                'number_of_payments' => fn () => $table->unsignedSmallInteger('number_of_payments')->default(0),
                'successful_deduction_count' => fn () => $table->unsignedSmallInteger('successful_deduction_count')->default(0),
                'skipped_payroll_count' => fn () => $table->unsignedSmallInteger('skipped_payroll_count')->default(0),
                'additional_recurring_deduction' => fn () => $table->decimal('additional_recurring_deduction', 12, 2)->default(0),
                'carryover_amount' => fn () => $table->decimal('carryover_amount', 12, 2)->default(0),
                'last_successful_deduction_date' => fn () => $table->date('last_successful_deduction_date')->nullable(),
                'deduction_interval_days' => fn () => $table->unsignedSmallInteger('deduction_interval_days')->nullable(),
                'deduction_frequency' => fn () => $table->string('deduction_frequency', 40)->nullable(),
                'schedule_mode' => fn () => $table->string('schedule_mode', 30)->nullable(),
                'start_month' => fn () => $table->unsignedTinyInteger('start_month')->nullable(),
                'start_year' => fn () => $table->unsignedSmallInteger('start_year')->nullable(),
                'start_pay_period' => fn () => $table->unsignedTinyInteger('start_pay_period')->nullable(),
                'end_month' => fn () => $table->unsignedTinyInteger('end_month')->nullable(),
                'end_year' => fn () => $table->unsignedSmallInteger('end_year')->nullable(),
                'end_pay_period' => fn () => $table->unsignedTinyInteger('end_pay_period')->nullable(),
                'status' => fn () => $table->string('status', 30),
                'authorized_for_deduction' => fn () => $table->boolean('authorized_for_deduction')->default(false),
                'authorized_at' => fn () => $table->dateTime('authorized_at')->nullable(),
                'authorized_by_user_id' => fn () => $table->unsignedInteger('authorized_by_user_id')->nullable(),
                'approved_at' => fn () => $table->dateTime('approved_at')->nullable(),
                'remarks' => fn () => $table->text('remarks')->nullable(),
                'created_by' => fn () => $table->unsignedInteger('created_by')->nullable(),
                'updated_by' => fn () => $table->unsignedInteger('updated_by')->nullable(),
            ] as $column) { $column(); }
            $table->timestamps();
        });
        Schema::create('employee_account_charge_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id');
            $table->unsignedSmallInteger('installment_sequence');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_period');
            $table->string('payroll_coverage_type', 30)->nullable();
            $table->decimal('scheduled_amount', 12, 2);
            $table->decimal('normal_amount', 12, 2);
            $table->decimal('deducted_amount', 12, 2);
            $table->decimal('remaining_after', 12, 2);
            $table->string('status', 30);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_account_charge_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id')->nullable();
            $table->unsignedBigInteger('cash_advance_id')->nullable();
            $table->unsignedInteger('employee_id')->nullable();
            $table->string('action', 60);
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->unsignedInteger('actor_user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('deduction', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->string('obliga')->nullable();
            $table->string('deductype')->nullable();
            $table->string('contritype')->nullable();
            $table->string('groupto')->nullable();
            $table->string('taxable')->nullable();
            $table->integer('ssscon')->default(0);
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->string('permission_context', 16)->nullable();
            $table->string('fname')->nullable();
            $table->string('sub_name')->nullable();
            $table->string('group')->nullable();
            $table->string('sub_group')->nullable();
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('guard_name'); $table->boolean('is_employee_role')->default(false); $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->string('model_type'); $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id'); $table->string('model_type'); $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id'); $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('department_approver_assignments', function (Blueprint $table): void {
            $table->id(); $table->unsignedInteger('branch_id'); $table->unsignedInteger('department_id');
            $table->unsignedInteger('approver_employee_id'); $table->unsignedTinyInteger('priority');
            $table->date('effective_from'); $table->date('effective_to')->nullable(); $table->dateTime('deactivated_at')->nullable();
        });
        Schema::create('emposition', function (Blueprint $table): void { $table->increments('id'); $table->string('title')->nullable(); });
        Schema::create('leavefile', function (Blueprint $table): void {
            $table->increments('id'); $table->unsignedInteger('emid'); $table->date('dincfdate')->nullable(); $table->date('dinctdate')->nullable();
            $table->boolean('apprec')->default(false); $table->boolean('hrrev')->default(false);
        });
        Schema::create('leavehrapp', function (Blueprint $table): void { $table->increments('id'); $table->unsignedInteger('leavefile'); $table->boolean('rem')->default(false); });
        Schema::create('cash_advance_additional_deduction_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id');
            $table->unsignedInteger('employee_id');
            $table->decimal('requested_amount', 12, 2);
            $table->decimal('approved_amount', 12, 2)->nullable();
            $table->date('requested_effective_date');
            $table->date('approved_effective_date')->nullable();
            $table->boolean('authorization_confirmed')->default(false);
            $table->text('employee_reason')->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestamps();
        });
        Schema::create('employee_account_charge_deductions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id');
            $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable();
            $table->unsignedInteger('employee_id');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_period');
            $table->unsignedInteger('deduction_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('base_due_amount', 12, 2)->default(0);
            $table->decimal('additional_due_amount', 12, 2)->default(0);
            $table->decimal('carryover_amount', 12, 2)->default(0);
            $table->decimal('attempted_amount', 12, 2)->default(0);
            $table->unsignedInteger('payrelease_emid')->nullable();
            $table->unsignedInteger('payrelease_payid')->nullable();
            $table->unsignedTinyInteger('payrelease_paytype')->nullable();
            $table->string('payroll_run_key', 180)->nullable();
            $table->string('payroll_coverage_type', 30)->nullable();
            $table->date('payroll_coverage_from')->nullable();
            $table->date('payroll_coverage_to')->nullable();
            $table->string('status', 30)->default('posted');
            $table->dateTime('posted_at')->nullable();
            $table->dateTime('reversed_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['employee_account_charge_id', 'employee_account_charge_schedule_id', 'payroll_run_key'], 'eac_deduction_schedule_run_unique');
        });
        Schema::create('payroll_deduction_arrears', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('employee_id');
            $table->string('source_type', 30);
            $table->unsignedBigInteger('employee_retention_schedule_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable();
            $table->unsignedBigInteger('government_loan_id')->nullable();
            $table->unsignedBigInteger('government_loan_schedule_id')->nullable();
            $table->unsignedSmallInteger('original_year');
            $table->unsignedTinyInteger('original_month');
            $table->unsignedTinyInteger('original_cutoff');
            $table->decimal('amount_deferred', 12, 2);
            $table->decimal('amount_resolved', 12, 2)->default(0);
            $table->decimal('remaining_amount', 12, 2);
            $table->string('reason_code', 50);
            $table->string('status', 20)->default('open');
            $table->string('created_payroll_run_key', 180);
            $table->string('resolved_payroll_run_key', 180)->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT pda_exactly_one_source_chk CHECK (source_type IN ('retention', 'cash_advance', 'government_loan'))");
        Schema::create('payroll_deduction_arrear_resolutions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('payroll_deduction_arrear_id');
            $table->string('payroll_run_key', 180);
            $table->decimal('amount', 12, 2);
            $table->string('status', 20)->default('applied');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->unique(['payroll_deduction_arrear_id', 'payroll_run_key'], 'pdar_arrear_run_unique');
        });
        Schema::create('payrelease', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('emid');
            $table->unsignedInteger('payid')->default(1);
            $table->unsignedInteger('paytype')->default(1);
            $table->unsignedTinyInteger('lmnth');
            $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('payprd');
            $table->boolean('payrel')->default(false);
            $table->boolean('onhold')->default(false);
            $table->decimal('eeamt', 12, 2)->default(0);
            $table->string('payroll_coverage_type', 30)->nullable();
            $table->date('payroll_coverage_from')->nullable();
            $table->date('payroll_coverage_to')->nullable();
            $table->unsignedBigInteger('employee_account_charge_id')->nullable();
            $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable();
            $table->string('charge_source_type', 50)->nullable();
            $table->string('payroll_run_key', 180)->nullable();
            $table->json('protected_deduction_snapshot')->nullable();
            $table->unsignedBigInteger('government_loan_transaction_id')->nullable();
        });

        DB::table('employee')->insert([
            ['id' => 11, 'ecode' => 'SYN-011', 'fname' => 'Test', 'lname' => 'Employee', 'dept' => 1, 'branch' => 1, 'emrem' => 1],
            ['id' => 12, 'ecode' => 'SYN-012', 'fname' => 'Other', 'lname' => 'Employee', 'dept' => 1, 'branch' => 1, 'emrem' => 1],
        ]);
        DB::table('muser')->insert(['id' => 7, 'fullname' => 'Synthetic Filer', 'username' => 'filer']);
        DB::table('muser')->insert(['id' => 11, 'fullname' => 'Synthetic Employee', 'username' => 'employee', 'employee_id' => 11, 'account_context' => 'employee']);
        DB::table('muser')->insert(['id' => 12, 'fullname' => 'Synthetic Department Approver', 'username' => 'approver', 'employee_id' => 12, 'account_context' => 'employee']);
        DB::table('roles')->insert(['id' => 1, 'name' => 'Synthetic Employee Approver', 'guard_name' => 'web', 'is_employee_role' => true]);
        DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => \App\Models\UserManagement\UserModel::class, 'model_id' => 12]);
        $permissionIds = [];
        foreach (['approval', 'employee general charge approvals approve', 'employee general charge approvals view'] as $permissionName) {
            DB::table('permissions')->insertOrIgnore([
                'name' => $permissionName, 'guard_name' => 'web', 'permission_context' => 'employee',
                'fname' => $permissionName, 'sub_name' => 'Account Charge Approvals', 'group' => 'approval', 'sub_group' => 'Permission',
            ]);
            $permissionIds[] = (int) DB::table('permissions')->where('name', $permissionName)->where('guard_name', 'web')->value('id');
        }
        self::assertNotContains(0, $permissionIds);
        DB::table('role_has_permissions')->insert(array_map(static fn (int $permissionId): array => ['permission_id' => $permissionId, 'role_id' => 1], $permissionIds));
        DB::table('department_approver_assignments')->insert([
            'branch_id' => 1, 'department_id' => 1, 'approver_employee_id' => 12,
            'priority' => 1, 'effective_from' => '2020-01-01',
        ]);
        DB::table('deduction')->insert(['id' => 1, 'code' => 'GENERAL_EMPLOYEE_CHARGE', 'name' => 'General Employee Charge', 'obliga' => '0', 'deductype' => '0', 'contritype' => '2', 'groupto' => '0', 'taxable' => '0', 'ssscon' => 0]);
    }

    private function terms(array $overrides = []): array
    {
        return array_replace([
            'employee_id' => 11,
            'category' => EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic property damage',
            'incident_date' => '2026-09-10',
            'total_amount' => '1000.01',
            'number_of_installments' => 4,
            'frequency' => EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-09',
            'start_cutoff' => 1,
        ], $overrides);
    }

    private function approve(EmployeeChargeAuthorizationRequest $request): void
    {
        app(GeneralChargeAuthorizationService::class)->approveDepartment(
            (int) $request->id,
            12,
            11,
            'Synthetic Department approval.',
            '192.0.2.12',
            'Synthetic V2 lifecycle test/1.0',
        );
    }
}
