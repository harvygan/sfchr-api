<?php

declare(strict_types=1);

namespace Tests\Feature\DepartmentApprover;

use App\Http\Controllers\Approval\DepartmentApproverPreviewController;
use App\Http\Controllers\Employee_Pages\EmployeeCashAdvanceController;
use App\Models\CashAdvance;
use App\Models\CashAdvanceAdditionalDeductionRequest;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Schema\Blueprint;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

/**
 * Executable MariaDB integration coverage for the Department Approver feature.
 * The runner supplies AUTH_CTX_MARIADB_TEST and a strictly disposable schema.
 */
final class DepartmentApproverIntegrationTest extends TestCase
{
    private DepartmentApproverResolver $resolver;
    private EmployeeModel $head;
    private EmployeeModel $substitute;
    private EmployeeModel $fallbackHead;
    private EmployeeModel $filer;
    private DepartmentModel $department;
    private UserModel $filerAccount;
    private UserModel $backOfficeAccount;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Department Approver integration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();
        $this->seedFixtures();
        $this->resolver = app(DepartmentApproverResolver::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_preview_endpoint_returns_filtered_server_backed_resolution(): void
    {
        $request = Request::create('/approval/department-approver-preview', 'POST', [
            'employee_id' => $this->filer->id,
            'filing_type' => 'cash_advance',
            'from' => '2026-08-25',
            'to' => '2026-08-25',
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);

        $response = app(DepartmentApproverPreviewController::class)($request);
        $payload = $response->getData(true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(DepartmentApproverResolver::MODE_PRIMARY_SELECTED, $payload['data']['mode']);
        self::assertArrayNotHasKey('muser_id', $payload['data']['automatic_approver'] ?? []);
    }

    public function test_official_business_employee_store_uses_primary_assignment_and_ignores_manipulated_approver(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $ob->department_approver_source);
        self::assertSame(1, (int) $ob->noteapp);
    }

    public function test_official_business_pending_and_disapproved_leave_do_not_displace_primary(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail()->noteid);
        DB::table('leavefile')->where('emid', $this->head->id)->update(['apprec' => 2]);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail()->noteid);
    }

    public function test_travel_pass_store_uses_primary_assignment_and_ignores_legacy_operations_manager(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $pass = \App\Models\TravelPass::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $pass->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $pass->department_approver_source);
        self::assertNull($pass->operations_manager_employee_id);
    }

    public function test_travel_pass_filer_can_be_selected_as_driver(): void
    {
        Auth::login($this->filerAccount);

        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)
            ->store($this->travelPassRequest(null, null, $this->filerAccount, $this->filer->id));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->filer->full_name, \App\Models\TravelPass::query()->latest('id')->firstOrFail()->driver);
    }

    public function test_selected_travel_passenger_can_see_and_print_the_filing(): void
    {
        Auth::login($this->filerAccount);

        $request = $this->travelPassRequest();
        $request->request->set('passengers', [[
            'employee_id' => $this->head->id,
            'name' => $this->head->full_name,
        ]]);

        $controller = app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class);
        self::assertSame(200, $controller->store($request)->getStatusCode());

        $pass = \App\Models\TravelPass::query()->latest('id')->firstOrFail();
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);

        $list = $controller->list()->getData(true);
        self::assertContains($pass->id, collect($list['data'])->pluck('id')->all());
        $print = $controller->print($pass->id);
        self::assertInstanceOf(\Illuminate\View\View::class, $print);
        self::assertSame('pages.employee_page.filling.travel_pass.print', $print->name());
    }

    public function test_travel_pass_pending_and_disapproved_leave_do_not_displace_primary(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\TravelPass::query()->latest('id')->firstOrFail()->department_approver_employee_id);
        DB::table('leavefile')->where('emid', $this->head->id)->update(['apprec' => 2]);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\TravelPass::query()->latest('id')->firstOrFail()->department_approver_employee_id);
    }

    public function test_travel_pass_historical_operations_manager_assignment_is_preserved(): void
    {
        $legacyId = DB::table('travel_passes')->insertGetId(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->substitute->id, 'travel_date' => now()->addDay()->toDateString(), 'status' => 'pending']);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $legacy = DB::table('travel_passes')->where('id', $legacyId)->first();
        self::assertSame($this->substitute->id, (int) $legacy->operations_manager_employee_id);
        self::assertNull($legacy->department_approver_employee_id);
    }

    public function test_travel_pass_corrective_migration_preserves_legacy_rows_and_supports_rollback_reapply(): void
    {
        $legacyId = DB::table('travel_passes')->insertGetId([
            'employee_id' => $this->filer->id,
            'operations_manager_employee_id' => $this->substitute->id,
            'driver' => 'Legacy Driver',
            'vehicle_plate' => 'LEGACY',
            'time_out' => '08:00:00',
            'time_in' => '17:00:00',
            'purpose' => 'Legacy Travel Pass',
            'status' => 'pending',
        ]);
        $migration = require database_path('migrations/2026_08_24_000014_make_travel_pass_operations_manager_nullable.php');

        $migration->down();
        self::assertFalse($this->travelPassManagerColumnIsNullable());
        self::assertSame($this->substitute->id, (int) DB::table('travel_passes')->where('id', $legacyId)->value('operations_manager_employee_id'));

        $migration->up();
        self::assertTrue($this->travelPassManagerColumnIsNullable());
        self::assertSame($this->substitute->id, (int) DB::table('travel_passes')->where('id', $legacyId)->value('operations_manager_employee_id'));

        DB::table('travel_passes')->insert([
            'employee_id' => $this->filer->id,
            'operations_manager_employee_id' => null,
            'department_approver_employee_id' => $this->head->id,
            'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT,
            'driver' => 'New Driver',
            'vehicle_plate' => 'NEW',
            'time_out' => '08:00:00',
            'time_in' => '17:00:00',
            'purpose' => 'New Department Approver Travel Pass',
            'status' => 'pending',
        ]);
        self::assertNull(DB::table('travel_passes')->orderByDesc('id')->value('operations_manager_employee_id'));
        self::assertSame($this->substitute->id, (int) DB::table('travel_passes')->where('id', $legacyId)->value('operations_manager_employee_id'));
    }

    public function test_travel_order_employee_store_uses_primary_assignment_and_preserves_manager_stage(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);
        self::assertSame($this->fallbackHead->id, $row->approvid);
        self::assertSame(1, (int) $row->noteapp);
    }

    public function test_travel_order_pending_and_disapproved_leave_do_not_displace_primary(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail()->noteid);
        DB::table('leavefile')->where('emid', $this->head->id)->update(['apprec' => 2]);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail()->noteid);
    }

    public function test_overtime_request_store_uses_primary_assignment_as_the_only_employee_side_approver(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->notedby);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);
        self::assertNull($row->hrhead);
        self::assertNull($row->appro);
        self::assertSame(0, (int) ($row->appnoted ?? 0));
    }

    public function test_overtime_claim_reuses_original_request_snapshot_after_department_change(): void
    {
        Auth::login($this->filerAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null))->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        $original = (int) $row->notedby;
        self::assertNull($row->appro);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $row->update(['appnoted' => 1, 'apphead' => 1, 'appreq' => 1, 'hrrec' => 1]);
        $claim = Request::create('/employee/overtime-claim/'.$row->id.'/claim', 'POST', [
            'filing_date' => now()->toDateString(),
            'accomplishment' => 'Completed overtime work',
        ]);
        $claim->setUserResolver(fn () => $this->filerAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimController::class)->claimOvertime($claim, (int) $row->id)->getStatusCode());
        $fresh = $row->fresh();
        self::assertSame($original, (int) $fresh->notedby);
        self::assertNotSame($this->fallbackHead->id, (int) $fresh->notedby);
        self::assertNull($fresh->appro);
        self::assertSame('2', (string) $fresh->reqclaim);

        $fallbackAccount = UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($fallbackAccount);
        self::assertSame(404, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimApprovalController::class)->approve((int) $row->id)->getStatusCode());

        $originalAccount = UserModel::query()->where('employee_id', $original)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($originalAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeClaimApprovalController::class)->approve((int) $row->id)->getStatusCode());
        self::assertSame('1', (string) $row->fresh()->hrrecclaim);
    }

    public function test_overtime_request_does_not_require_or_trust_a_legacy_final_approver(): void
    {
        Auth::login($this->filerAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest($this->substitute->id))->getStatusCode());
        $withoutLegacyApprover = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, (int) $withoutLegacyApprover->notedby);
        self::assertNull($withoutLegacyApprover->appro);

        $manipulated = $this->overtimeRequest($this->substitute->id, null, null, $this->fallbackHead->id, $this->substitute->id);
        $manipulated->request->set('approved_by_id', 'not-an-employee');
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($manipulated)->getStatusCode());
        $withManipulatedLegacyApprovers = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, (int) $withManipulatedLegacyApprovers->notedby);
        self::assertNull($withManipulatedLegacyApprovers->hrhead);
        self::assertNull($withManipulatedLegacyApprovers->appro);
    }

    public function test_overtime_primary_and_backup_can_approve_before_admin_processes_it(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null, $date))->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $notificationService = app(\App\Services\Employee\ApprovalNotificationService::class);

        self::assertSame(1, $notificationService->pendingApprovalCounts($headAccount)['overtime_request']);
        self::assertSame(1, $notificationService->pendingApprovalCounts($substituteAccount)['overtime_request']);

        Auth::login($substituteAccount);
        $approval = Request::create('/employee/overtime-request/approval/'.$row->id.'/approve', 'POST', [
            'approved_payable_segments' => [['start' => $date.' 18:00:00', 'end' => $date.' 20:00:00']],
        ]);
        $approval->setUserResolver(fn () => $substituteAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->approve($approval, (int) $row->id)->getStatusCode());

        Auth::login($headAccount);
        $approval->setUserResolver(fn () => $headAccount);
        self::assertSame(422, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->approve($approval, (int) $row->id)->getStatusCode());
        $approved = $row->fresh();
        self::assertSame('1', (string) $approved->appnoted);
        self::assertSame('1', (string) $approved->apphead);
        self::assertSame('1', (string) $approved->appreq);
        self::assertSame((int) $this->substitute->id, (int) $approved->appro);
        self::assertSame(0, $notificationService->pendingApprovalCounts($headAccount)['overtime_request']);
        self::assertSame(0, $notificationService->pendingApprovalCounts($substituteAccount)['overtime_request']);

        $admin = app(\App\Http\Controllers\Pages\Transactions\DtrFilling\OvertimeRequestController::class);
        self::assertSame($row->id, $admin->load(Request::create('/overtime-request/load', 'GET'))->getData(true)['data']['list'][0]['id']);

        $benefitId = DB::table('benefit')->insertGetId(['code' => 'OT', 'name' => 'Overtime', 'typebeni' => 2]);
        $process = Request::create('/overtime-request/'.$row->id.'/process', 'POST', [
            'benefit_id' => $benefitId,
            'rate_per_hour' => 100,
            'date_from' => $date,
            'date_to' => $date,
            'approved_payable_segments' => [['start' => $date.' 18:00:00', 'end' => $date.' 20:00:00']],
        ]);
        $process->setUserResolver(fn () => $this->backOfficeAccount);
        Auth::login($this->backOfficeAccount);
        self::assertSame(200, $admin->process($process, (int) $row->id)->getStatusCode());
        self::assertSame('1', (string) $row->fresh()->hrrec);
        self::assertSame(1, DB::table('ovtime')->where('otreq', $row->id)->count());
        self::assertSame(1, DB::table('ovtimerec')->where('otreq', $row->id)->count());
    }

    public function test_historical_overtime_approvers_are_preserved(): void
    {
        $id = DB::table('ovtimereq')->insertGetId(['emid' => $this->filer->id, 'emdtrid' => $this->filer->dtrid, 'notedby' => $this->substitute->id, 'hrhead' => $this->head->id, 'appro' => $this->fallbackHead->id, 'department_approver_source' => null]);
        $this->department->update(['department_head_employee_id' => $this->filer->id]);
        $old = DB::table('ovtimereq')->where('id', $id)->first();
        self::assertSame($this->substitute->id, (int) $old->notedby);
        self::assertSame($this->head->id, (int) $old->hrhead);
        self::assertSame($this->fallbackHead->id, (int) $old->appro);

        $fallbackAccount = UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($fallbackAccount);
        $visible = app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->list(Request::create('/employee/overtime-request/approval/list', 'GET'))->getData(true)['data'];
        self::assertSame([$id], array_column($visible, 'id'));

        Auth::login($this->filerAccount);
        $notTransferred = app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->list(Request::create('/employee/overtime-request/approval/list', 'GET'))->getData(true)['data'];
        self::assertSame([], array_column($notTransferred, 'id'));
    }

    public function test_overtime_print_uses_the_stored_department_snapshot_and_preserves_legacy_signatory(): void
    {
        Auth::login($this->filerAccount);
        app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest());
        $new = \App\Models\Ovtimereq::query()->with(['notedBy', 'approvedBy'])->latest('id')->firstOrFail();
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $settings = (object) ['request_copy_count' => 1, 'show_logo' => false, 'auto_print' => false, 'company_name' => 'Test Company', 'company_address' => '', 'company_contact' => '', 'company_email' => '', 'footer_notes' => null];
        $newHtml = view('pages.print.overtime_request_template_a', ['request' => $new, 'employee' => $this->filer, 'settings' => $settings, 'rows' => []])->render();
        self::assertStringContainsString($this->head->full_name, $newHtml);
        self::assertStringContainsString('DEPARTMENT APPROVER', $newHtml);
        self::assertStringNotContainsString($this->fallbackHead->full_name, $newHtml);

        $legacyId = DB::table('ovtimereq')->insertGetId(['emid' => $this->filer->id, 'emdtrid' => $this->filer->dtrid, 'datefiling' => now()->toDateString(), 'appro' => $this->fallbackHead->id, 'department_approver_source' => null]);
        $legacy = \App\Models\Ovtimereq::query()->with(['notedBy', 'approvedBy'])->findOrFail($legacyId);
        $legacyHtml = view('pages.print.overtime_request_template_a', ['request' => $legacy, 'employee' => $this->filer, 'settings' => $settings, 'rows' => []])->render();
        self::assertStringContainsString($this->fallbackHead->full_name, $legacyHtml);
        self::assertStringContainsString('GENERAL MANAGER', $legacyHtml);
    }

    public function test_retention_employee_store_uses_primary_assignment_and_ignores_manager_input(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->operations_manager_employee_id);
        self::assertSame($this->head->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);
        self::assertSame('pending', $row->operations_manager_status);
        self::assertNull($row->employee_acknowledged_at);
    }

    public function test_retention_employee_store_uses_backup_after_approved_leave_and_keeps_primary_for_pending_leave(): void
    {
        Auth::login($this->filerAccount);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);

        DB::table('employee_retention_requests')->delete();
        DB::table('employee_retention_request_histories')->delete();
        DB::table('leavefile')->delete();
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail()->department_approver_employee_id);
    }

    public function test_retention_backoffice_selected_employee_drives_primary_assignment_resolution(): void
    {
        Auth::login($this->backOfficeAccount);
        $response = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($this->filer->id, $this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->filer->id, $row->employee_id);
        self::assertSame($this->head->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);
    }

    public function test_retention_withdrawal_store_uses_primary_and_backup_assignments(): void
    {
        $this->ensureRetentionBalance($this->filer);
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->operations_manager_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);

        DB::table('employee_retention_withdrawal_requests')->delete(); DB::table('leavefile')->delete();
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest())->getStatusCode());
        self::assertSame($this->substitute->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);
    }

    public function test_retention_http_pending_disapproved_and_future_leave_use_submission_date(): void
    {
        Auth::login($this->filerAccount);
        $future = now()->addMonth()->toDateString();
        $this->leave($this->head, $future, $future, 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($this->fallbackHead->id))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail()->department_approver_employee_id);

        DB::table('employee_retention_requests')->delete();
        DB::table('employee_retention_request_histories')->delete();
        DB::table('leavefile')->delete();
        $this->leave($this->head, now()->addDay()->toDateString(), now()->addDay()->toDateString(), 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail()->department_approver_employee_id);

        DB::table('employee_retention_requests')->delete();
        DB::table('employee_retention_request_histories')->delete();
        DB::table('leavefile')->delete();
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 2, 0, 0);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail()->department_approver_employee_id);
    }

    public function test_retention_historical_request_keeps_original_approver_after_department_change(): void
    {
        $id = DB::table('employee_retention_requests')->insertGetId([
            'employee_id' => $this->filer->id,
            'operations_manager_employee_id' => $this->substitute->id,
            'department_approver_employee_id' => $this->substitute->id,
            'operations_manager_status' => 'pending',
            'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $row = DB::table('employee_retention_requests')->where('id', $id)->first();
        self::assertSame($this->substitute->id, (int) $row->operations_manager_employee_id);
        self::assertSame($this->substitute->id, (int) $row->department_approver_employee_id);
    }

    public function test_backoffice_retention_historical_row_is_not_rerouted(): void
    {
        $id = DB::table('employee_retention_requests')->insertGetId(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->substitute->id, 'department_approver_employee_id' => $this->substitute->id, 'operations_manager_status' => 'pending', 'status' => 'pending', 'request_origin' => 'admin_created', 'created_at' => now(), 'updated_at' => now()]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $row = DB::table('employee_retention_requests')->where('id', $id)->first();
        self::assertSame($this->substitute->id, (int) $row->operations_manager_employee_id);
        self::assertSame($this->substitute->id, (int) $row->department_approver_employee_id);
        self::assertNull($row->department_approver_source);
    }

    public function test_atd_is_available_to_an_ordinary_employee_only_after_manager_approval(): void
    {
        $this->revokeAtdPermissions();

        Auth::login($this->backOfficeAccount);
        $response = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)
            ->store($this->retentionBackOfficeRequest($this->filer->id, $this->head->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        Auth::login($this->filerAccount);
        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);
        self::assertInstanceOf(
            \Illuminate\Contracts\View\View::class,
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionApprovalController::class)->index()
        );
        self::assertCount(0, $this->getJson(route('employee_page.retention_approvals.list'))->assertOk()->json('data'));
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($this->filerAccount)['atd_authorization']);

        $managerAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($managerAccount);
        app(\App\Services\OperationsManagerRetentionApprovalService::class)->approve($row->fresh(), $this->head, $managerAccount->id);

        Auth::login($this->filerAccount);
        $counts = app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($this->filerAccount);
        self::assertSame(1, $counts['atd_authorization']);
        self::assertSame(0, $counts['total']);
        $otherState = app(\App\Services\Employee\OtherNotificationService::class)->state($this->filerAccount);
        self::assertSame(1, $otherState['categories']['atd_authorization']['unread_count']);
        self::assertTrue($otherState['tabs']['employee-others']);
        $notificationStatus = $this->getJson(route('employee_page.notifications.status'))
            ->assertOk()
            ->json('data');
        self::assertSame(1, $notificationStatus['categories']['atd_authorization']['unread_count']);
        self::assertFalse($notificationStatus['tabs']['approval']);
        self::assertTrue($notificationStatus['tabs']['employee-others']);

        $list = $this->getJson(route('employee_page.retention_approvals.list'))->assertOk()->json('data');
        self::assertCount(1, $list);
        self::assertSame($row->id, $list[0]['id']);
        self::assertTrue($list[0]['can_approve']);
        self::assertTrue($list[0]['can_reject']);
        $this->getJson(route('employee_page.retention_approvals.show', ['id' => $row->id]))
            ->assertOk()
            ->assertJsonPath('data.id', $row->id);

        $this->postJson(route('employee_page.retention_approvals.approve', ['id' => $row->id]), [
            'purpose' => 'Employee authorization contract test',
            'approval_confirmed' => '1',
        ])->assertOk();

        $approved = $row->fresh();
        self::assertSame('approved', $approved->status);
        self::assertSame('approved', $approved->employee_acknowledgment_status);
        self::assertNotNull($approved->approved_setting_id);
        self::assertGreaterThan(0, $approved->schedules()->count());
    }

    public function test_atd_employee_can_reject_own_actionable_request_without_approval_permissions(): void
    {
        $this->revokeAtdPermissions();

        Auth::login($this->backOfficeAccount);
        app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)
            ->store($this->retentionBackOfficeRequest($this->filer->id, $this->head->id));
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        $managerAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($managerAccount);
        app(\App\Services\OperationsManagerRetentionApprovalService::class)->approve($row->fresh(), $this->head, $managerAccount->id);

        Auth::login($this->filerAccount);
        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);
        $this->postJson(route('employee_page.retention_approvals.reject', ['id' => $row->id]), [
            'rejection_reason' => 'Employee rejection contract test',
        ])->assertOk();

        $rejected = $row->fresh();
        self::assertSame('rejected', $rejected->status);
        self::assertNull($rejected->approved_setting_id);
        self::assertSame(0, $rejected->schedules()->count());
    }

    public function test_atd_is_owner_scoped_for_list_details_and_actions(): void
    {
        $this->revokeAtdPermissions();

        Auth::login($this->backOfficeAccount);
        app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)
            ->store($this->retentionBackOfficeRequest($this->head->id, $this->fallbackHead->id));
        $otherEmployeeRequest = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        Auth::login($this->filerAccount);
        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);
        $this->getJson(route('employee_page.retention_approvals.list'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->getJson(route('employee_page.retention_approvals.show', ['id' => $otherEmployeeRequest->id]))->assertNotFound();
        $this->postJson(route('employee_page.retention_approvals.approve', ['id' => $otherEmployeeRequest->id]), [
            'purpose' => 'Cross-owner attempt',
            'approval_confirmed' => '1',
        ])->assertNotFound();
        $this->postJson(route('employee_page.retention_approvals.reject', ['id' => $otherEmployeeRequest->id]), [
            'rejection_reason' => 'Cross-owner attempt',
        ])->assertNotFound();
    }

    public function test_withdrawal_pending_disapproved_and_backup_self_filing_paths(): void
    {
        $this->ensureRetentionBalance($this->filer);
        Auth::login($this->filerAccount);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest())->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);
        DB::table('employee_retention_withdrawal_requests')->delete(); DB::table('leavefile')->delete();
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 2, 0, 0);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest())->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);

        DB::table('employee_retention_withdrawal_requests')->delete(); DB::table('leavefile')->delete();
        $subAccount = UserModel::query()->where('employee_id', $this->substitute->id)->firstOrFail();
        $this->ensureRetentionBalance($this->substitute);
        Auth::login($subAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id, $subAccount))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);
    }

    public function test_withdrawal_uses_configured_third_backup_after_primary_leave_and_backup_self_filing(): void
    {
        $subAccount = UserModel::query()->where('employee_id', $this->substitute->id)->firstOrFail();
        $this->ensureRetentionBalance($this->substitute);
        Auth::login($subAccount);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id, $subAccount))->getStatusCode());
        $row = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $row->operations_manager_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $row->department_approver_source);

        DB::table('employee_retention_withdrawal_requests')->delete(); DB::table('leavefile')->delete();
        $this->ensureRetentionBalance($this->filer);
        $this->substitute->update(['emrem' => 0]);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        Auth::login($this->filerAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id))->getStatusCode());
        self::assertSame($this->fallbackHead->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);
    }

    public function test_travel_pass_and_retention_prints_keep_stored_approvers_after_department_change(): void
    {
        Auth::login($this->filerAccount);

        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest())->getStatusCode());
        $travelPass = \App\Models\TravelPass::query()->latest('id')->firstOrFail();

        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        $retention = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        $this->ensureRetentionBalance($this->filer);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest())->getStatusCode());
        $withdrawal = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();

        $storedApprover = $this->head->full_name;
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);

        $travelHtml = view('pages.employee_page.filling.travel_pass.print', app(\App\Services\TravelPassPrintService::class)->payload($travelPass->fresh()))->render();
        self::assertStringContainsString('<div class="sig-name">'.$storedApprover.'</div>', $travelHtml);
        self::assertStringNotContainsString('<div class="sig-name">'.$this->fallbackHead->full_name.'</div>', $travelHtml);

        $retention->update(['operations_manager_status' => 'approved']);
        $retentionPayload = app(\App\Services\EmployeeRetentionFilingPrintService::class)->buildPayload($retention->fresh());
        self::assertSame($storedApprover, $retentionPayload['signatories']['operations_manager']);

        $withdrawalPayload = app(\App\Services\RetentionWithdrawalPrintService::class)->buildPrintablePayload($withdrawal->fresh());
        self::assertSame($storedApprover, $withdrawalPayload['operations_manager']);
    }

    public function test_cash_advance_store_ignores_submitted_automatic_approver_and_prints_new_labels(): void
    {
        Auth::login($this->filerAccount);
        $request = Request::create('/employee/cash-advance/store', 'POST', [
            'requested_amount' => 100,
            'purpose' => 'Department approver integration test',
            'authorized_for_deduction' => '1',
            'department_approver_employee_id' => $this->substitute->id,
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);

        $response = app(EmployeeCashAdvanceController::class)->store($request);
        self::assertSame(200, $response->getStatusCode());

        $cashAdvance = CashAdvance::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $cashAdvance->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $cashAdvance->department_approver_source);
        self::assertSame(CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2, $cashAdvance->workflow_version);
        self::assertNull($cashAdvance->operations_manager_employee_id);

        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $print = app(EmployeeCashAdvanceController::class)->print((int) $cashAdvance->id)->render();
        self::assertStringContainsString($this->head->full_name, $print);
        self::assertStringContainsString('VERIFIED BY', $print);
        self::assertStringContainsString('APPROVED BY', $print);
        self::assertStringContainsString('NOTED BY', $print);
        self::assertStringNotContainsString('CHECKED BY', $print);
    }

    public function test_cash_advance_store_uses_backup_after_primary_approved_leave(): void
    {
        Auth::login($this->filerAccount);
        $today = now()->toDateString();
        $this->leave($this->head, $today, $today, 1, 1, 1);
        $request = Request::create('/employee/cash-advance/store', 'POST', [
            'requested_amount' => 125,
            'purpose' => 'Substitute integration test',
            'authorized_for_deduction' => '1',
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);

        self::assertSame(200, app(EmployeeCashAdvanceController::class)->store($request)->getStatusCode());
        $cashAdvance = CashAdvance::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $cashAdvance->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $cashAdvance->department_approver_source);
        self::assertNull($cashAdvance->operations_manager_employee_id);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id, 'substitute_head_employee_id' => $this->head->id]);
        $print = app(\App\Services\CashAdvancePrintService::class)->buildPrintablePayload($cashAdvance);
        $html = view('pages.print.cash_advance_request_print', $print)->render();
        self::assertStringContainsString($this->substitute->full_name, $html);
        self::assertStringNotContainsString('CHECKED BY', $html);
    }

    public function test_cash_advance_uses_configured_third_backup_when_primary_and_first_backup_are_unavailable(): void
    {
        Auth::login($this->filerAccount);
        $today = now()->toDateString();
        $this->leave($this->head, $today, $today, 1, 1, 1);
        $this->substitute->update(['emrem' => 0]);

        $request = Request::create('/employee/cash-advance/store', 'POST', [
            'requested_amount' => 180,
            'purpose' => 'Both unavailable fallback integration test',
            'authorized_for_deduction' => '1',
            'department_approver_employee_id' => $this->fallbackHead->id,
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);

        self::assertSame(200, app(EmployeeCashAdvanceController::class)->store($request)->getStatusCode());
        $cashAdvance = CashAdvance::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $cashAdvance->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $cashAdvance->department_approver_source);
        self::assertSame(CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2, $cashAdvance->workflow_version);
        self::assertNull($cashAdvance->operations_manager_employee_id);
    }

    public function test_leave_store_uses_primary_assignment_and_ignores_manipulated_owner(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $leave = \App\Models\LeaveFile::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $leave->headapp);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $leave->department_approver_source);
        self::assertSame(0, (int) $leave->hrrev);
    }

    public function test_leave_store_uses_backup_for_primary_approved_leave(): void
    {
        Auth::login($this->filerAccount);
        $today = now()->toDateString();
        $this->leave($this->head, $today, $today, 1, 1, 1);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, $today));
        self::assertSame(200, $response->getStatusCode());
        $leave = \App\Models\LeaveFile::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $leave->headapp);
        self::assertSame(DepartmentApproverResolver::SOURCE_ASSIGNMENT, $leave->department_approver_source);
    }

    public function test_leave_pending_and_disapproved_leave_do_not_displace_primary(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 0, 0, null);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, $date));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->head->id, \App\Models\LeaveFile::query()->latest('id')->firstOrFail()->headapp);

        DB::table('leavefile')->where('emid', $this->head->id)->update(['apprec' => 2]);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, $date));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->head->id, \App\Models\LeaveFile::query()->latest('id')->firstOrFail()->headapp);
    }

    public function test_historical_leave_snapshot_is_preserved_after_department_reconfiguration(): void
    {
        $legacyId = DB::table('leavefile')->insertGetId([
            'emid' => $this->filer->id,
            'dincfdate' => now()->addDay()->toDateString(),
            'dinctdate' => now()->addDay()->toDateString(),
            'headapp' => $this->substitute->id,
            'apprec' => 0,
            'hrrev' => 0,
        ]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        self::assertSame($this->substitute->id, (int) DB::table('leavefile')->where('id', $legacyId)->value('headapp'));
    }

    public function test_historical_cash_advance_stays_in_legacy_queue_and_can_be_approved(): void
    {
        $legacy = CashAdvance::create([
            'employee_id' => $this->filer->id,
            'requested_amount' => 50,
            'purpose' => 'Historical Cash Advance',
            'requested_at' => now(),
            'authorized_for_deduction' => true,
            'requires_manager_approval' => true,
            'operations_manager_employee_id' => $this->head->id,
            'operations_manager_status' => CashAdvance::MANAGER_STATUS_PENDING,
            'status' => CashAdvance::STATUS_PENDING,
        ]);

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $controller = app(\App\Http\Controllers\Employee_Pages\OperationsManagerCashAdvanceApprovalController::class);
        $list = $controller->list(Request::create('/employee/approval/cash-advance/list', 'GET'));
        self::assertCount(1, $list->getData(true)['data']);

        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        Auth::login($this->filerAccount);
        $historicalPrint = app(\App\Services\CashAdvancePrintService::class)->buildPrintablePayload($legacy->fresh());
        $html = view('pages.print.cash_advance_request_print', $historicalPrint)->render();
        self::assertStringContainsString('CHECKED BY', $html);
        self::assertNull($legacy->fresh()->workflow_version);
        self::assertNull($legacy->fresh()->department_approver_employee_id);

        Auth::login($headAccount);
        $approved = $controller->approve(Request::create('/employee/approval/cash-advance/'.$legacy->id.'/approve', 'POST'), (int) $legacy->id);
        self::assertSame(200, $approved->getStatusCode());
        self::assertSame(CashAdvance::MANAGER_STATUS_APPROVED, $legacy->fresh()->operations_manager_status);
    }

    public function test_notification_counts_preserve_snapshot_ownership_and_cash_advance_split(): void
    {
        DB::table('leavefile')->insert(['emid' => $this->filer->id, 'headapp' => $this->head->id, 'apprec' => 0]);
        DB::table('obtime')->insert(['dtremid' => $this->filer->dtrid, 'typerec' => 1, 'noteid' => $this->head->id, 'noteapp' => 1]);
        DB::table('travel_passes')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('obtime')->insert(['dtremid' => $this->filer->dtrid, 'typerec' => 3, 'noteid' => $this->head->id, 'approvid' => $this->fallbackHead->id, 'saplv' => 1]);
        DB::table('ovtimereq')->insert(['emid' => $this->filer->id, 'notedby' => (string) $this->head->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT, 'appreq' => 0, 'delclaim' => 0]);
        DB::table('employee_retention_requests')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'request_origin' => 'employee_filed', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('employee_retention_withdrawal_requests')->insert(['employee_id' => $this->filer->id, 'requested_amount' => 10, 'operations_manager_employee_id' => $this->head->id, 'operations_manager_status' => 'pending', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        CashAdvance::create(['employee_id' => $this->filer->id, 'requested_amount' => 10, 'requires_manager_approval' => true, 'operations_manager_employee_id' => $this->head->id, 'operations_manager_status' => 'pending', 'status' => 'pending']);
        CashAdvance::create(['employee_id' => $this->filer->id, 'requested_amount' => 20, 'workflow_version' => 'department_head_substitute_v1', 'department_approver_employee_id' => $this->head->id, 'operations_manager_status' => 'pending', 'status' => 'pending']);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        $counts = app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount);
        foreach (['leave', 'official_business', 'travel_pass', 'overtime_request', 'employee_retention_requests', 'retention_withdrawal_requests'] as $key) {
            self::assertSame(1, $counts[$key], $key.' counter mismatch: '.json_encode($counts));
        }
        self::assertArrayNotHasKey('travel_order', $counts);
        self::assertSame(2, $counts['cash_advance_requests'], 'cash advance split mismatch: '.json_encode($counts));
        self::assertSame(8, $counts['total'], 'aggregate Approval dot count mismatch: '.json_encode($counts));
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        self::assertSame($counts, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount));
        $fallbackAccount = UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($fallbackAccount)['cash_advance_requests']);
    }

    public function test_notification_counts_isolate_leave_and_clear_the_parent_total_when_processed(): void
    {
        DB::table('leavefile')->insert(['emid' => $this->filer->id, 'headapp' => $this->head->id, 'apprec' => 0]);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $counts = app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount);
        self::assertSame(1, $counts['leave']);
        foreach (['travel_pass', 'official_business', 'overtime_request', 'overtime_claim', 'atd_authorization', 'employee_retention_requests', 'retention_withdrawal_requests', 'cash_advance_requests', 'service_charge'] as $key) {
            self::assertSame(0, $counts[$key], $key.' must not be lit by a Leave approval.');
        }
        self::assertSame(1, $counts['total']);

        DB::table('leavefile')->update(['apprec' => 1]);
        $cleared = app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount);
        self::assertSame(0, $cleared['leave']);
        self::assertSame(0, $cleared['total']);
    }

    public function test_dedicated_approver_role_can_login_see_owned_queue_and_approve_but_not_cross_owner(): void
    {
        $dedicated = $this->employee('DedicatedApprover', 1);
        $dedicated->update(['dept' => $this->department->id, 'branch' => $this->filer->branch]);
        $role = Role::create(['name' => 'dedicated-approver', 'guard_name' => 'web', 'is_employee_role' => true]);
        $required = array_values(array_unique(array_merge(
            [DepartmentApproverResolver::MENU_PERMISSION],
            ...array_values(DepartmentApproverResolver::PERMISSIONS)
        )));
        $role->givePermissionTo(Permission::query()->whereIn('name', $required)->get());
        $account = UserModel::create([
            'employee_id' => $dedicated->id,
            'account_context' => UserModel::CONTEXT_EMPLOYEE,
            'username' => 'dedicated-approver',
            'uname' => 'dedicated-approver',
            'fullname' => $dedicated->full_name,
            'spassword' => bcrypt('secret'),
        ]);
        $account->assignRole($role);
        DB::table('department_approver_assignments')
            ->where('branch_id', $this->filer->branch)
            ->where('department_id', $this->department->id)
            ->where('priority', 1)
            ->update(['approver_employee_id' => $dedicated->id]);

        $owned = CashAdvance::create([
            'employee_id' => $this->filer->id,
            'requested_amount' => 500,
            'purpose' => 'Dedicated approver route test',
            'requested_at' => now(),
            'authorized_for_deduction' => true,
            'requires_manager_approval' => true,
            'workflow_version' => CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2,
            'department_approver_employee_id' => $dedicated->id,
            'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT,
            'operations_manager_status' => CashAdvance::MANAGER_STATUS_PENDING,
            'status' => CashAdvance::STATUS_PENDING,
        ]);
        $otherOwner = CashAdvance::create([
            'employee_id' => $this->filer->id,
            'requested_amount' => 500,
            'purpose' => 'Cross-owner route test',
            'requested_at' => now(),
            'authorized_for_deduction' => true,
            'requires_manager_approval' => true,
            'workflow_version' => CashAdvance::WORKFLOW_BRANCH_DEPARTMENT_APPROVER_V2,
            'department_approver_employee_id' => $this->head->id,
            'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT,
            'operations_manager_status' => CashAdvance::MANAGER_STATUS_PENDING,
            'status' => CashAdvance::STATUS_PENDING,
        ]);

        self::assertTrue((bool) $role->is_employee_role);
        self::assertTrue($this->resolver->isUsableDepartmentApproverAccount($account));
        self::assertTrue($this->resolver->departmentSetupCandidates()->contains('id', $dedicated->id));
        self::assertSame($dedicated->id, $this->resolver->resolve($this->filer, 'cash_advance', now())->approver?->id);

        $health = app(\App\Http\Controllers\Pages\Setup\ApproverSetupController::class)->data()->getData(true)['data']['health']['scopes'];
        $scope = collect($health)->first(fn (array $row) => (int) $row['branch_id'] === (int) $this->filer->branch && (int) $row['department_id'] === (int) $this->department->id);
        self::assertSame('healthy', $scope['status']);

        $login = $this->postJson('/login', ['username' => 'dedicated-approver', 'password' => 'secret']);
        $login->assertOk()->assertJsonPath('redirect', route('employee_page.dashboard'));
        self::assertSame(1, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($account)['cash_advance_requests']);

        // This focused fixture does not build the unrelated Memo domain queried by
        // the active-account middleware. Keep the authorization and permission
        // middleware active while excluding only that independently tested guard.
        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);
        $this->getJson(route('employee_page.approval.cash_advance_requests.list'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $owned->id);
        $this->getJson(route('employee_page.payables.index'))->assertForbidden();
        $this->postJson(route('employee_page.approval.cash_advance_requests.approve', $otherOwner->id))->assertNotFound();
        $this->postJson(route('employee_page.approval.cash_advance_requests.approve', $owned->id))->assertOk();

        self::assertSame(CashAdvance::MANAGER_STATUS_APPROVED, $owned->fresh()->operations_manager_status);
        self::assertSame($dedicated->id, (int) $owned->fresh()->department_approver_employee_id);
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($account)['cash_advance_requests']);

        $role->revokePermissionTo('employee approval leave');
        $health = app(\App\Http\Controllers\Pages\Setup\ApproverSetupController::class)->data()->getData(true)['data']['health']['scopes'];
        $scope = collect($health)->first(fn (array $row) => (int) $row['branch_id'] === (int) $this->filer->branch && (int) $row['department_id'] === (int) $this->department->id);
        self::assertSame('healthy', $scope['status']);
        self::assertNull($scope['issue']);
    }

    public function test_notification_counts_include_current_configured_approvers_and_preserve_historical_pages(): void
    {
        DB::table('travel_passes')->insert([
            'employee_id' => $this->filer->id,
            'department_approver_employee_id' => $this->substitute->id,
            'department_approver_source' => 'substitute',
            'operations_manager_employee_id' => null,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('obtime')->insert(['dtremid' => $this->filer->dtrid, 'typerec' => 1, 'noteid' => $this->fallbackHead->id, 'noteapp' => 1, 'department_approver_source' => 'manual_department_head']);
        DB::table('employee_retention_requests')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'department_approver_employee_id' => $this->head->id, 'department_approver_source' => 'head', 'request_origin' => 'employee_filed', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('employee_retention_withdrawal_requests')->insert(['employee_id' => $this->filer->id, 'requested_amount' => 10, 'operations_manager_employee_id' => $this->head->id, 'department_approver_employee_id' => $this->head->id, 'department_approver_source' => 'head', 'operations_manager_status' => 'pending', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $service = app(\App\Services\Employee\ApprovalNotificationService::class);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $fallbackAccount = UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();

        self::assertSame(1, $service->pendingApprovalCounts($substituteAccount)['travel_pass']);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['travel_pass']);
        self::assertSame(1, $service->pendingApprovalCounts($fallbackAccount)['official_business']);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['official_business']);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['employee_retention_requests']);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['retention_withdrawal_requests']);

        DB::table('travel_passes')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'department_approver_employee_id' => null, 'department_approver_source' => null, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        self::assertSame(2, $service->pendingApprovalCounts($headAccount)['travel_pass']);
        self::assertSame(1, $service->pendingApprovalCounts($fallbackAccount)['official_business']);
    }

    public function test_notification_counts_keep_overtime_claim_vale_atd_and_service_charge_on_their_own_pages(): void
    {
        DB::table('ovtimereq')->insert(['emid' => $this->filer->id, 'notedby' => $this->head->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_ASSIGNMENT, 'appnoted' => 0, 'apphead' => 0, 'appreq' => 0, 'appreqclaim' => 0, 'hrrecclaim' => 0, 'delclaim' => 0]);
        DB::table('employee_retention_requests')->insert(['employee_id' => $this->head->id, 'request_origin' => 'admin_created', 'status' => 'pending', 'operations_manager_status' => 'approved', 'employee_acknowledgment_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        CashAdvance::create(['employee_id' => $this->filer->id, 'requested_amount' => 10, 'workflow_version' => 'department_head_substitute_v1', 'department_approver_employee_id' => $this->head->id, 'operations_manager_status' => 'pending', 'status' => 'pending']);
        DB::table('service_charge_filings')->insert(['employee_id' => $this->filer->id, 'filing_date' => now()->toDateString(), 'service_charge_amount' => 100, 'status' => 'pending', 'approved_by' => $this->head->id, 'applied_to_payroll' => false, 'created_at' => now(), 'updated_at' => now()]);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $service = app(\App\Services\Employee\ApprovalNotificationService::class);
        $requestCounts = $service->pendingApprovalCounts($headAccount);
        self::assertSame(1, $requestCounts['overtime_request']);
        self::assertSame(0, $requestCounts['overtime_claim']);
        self::assertSame(1, $requestCounts['atd_authorization']);
        self::assertSame(1, $requestCounts['cash_advance_requests']);
        self::assertSame(1, $requestCounts['service_charge']);

        DB::table('ovtimereq')->update(['appnoted' => 1, 'apphead' => 1, 'appreq' => 1, 'reqclaim' => 2, 'appreqclaim' => 2]);
        $claimCounts = $service->pendingApprovalCounts($headAccount);
        self::assertSame(0, $claimCounts['overtime_request']);
        self::assertSame(1, $claimCounts['overtime_claim']);
    }

    public function test_cash_advance_snapshot_ownership_and_legacy_rejection_are_enforced(): void
    {
        $new = CashAdvance::create(['employee_id' => $this->filer->id, 'requested_amount' => 100, 'requires_manager_approval' => true, 'workflow_version' => 'department_head_substitute_v1', 'department_approver_employee_id' => $this->head->id, 'department_approver_source' => 'head', 'operations_manager_status' => 'pending', 'status' => 'pending']);
        try {
            app(\App\Services\OperationsManagerCashAdvanceApprovalService::class)->approve($new, $this->substitute);
            self::fail('A non-snapshot approver acted on a new Cash Advance.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $approved = app(\App\Services\OperationsManagerCashAdvanceApprovalService::class)->approve($new, $this->head);
        self::assertSame(CashAdvance::MANAGER_STATUS_APPROVED, $approved->operations_manager_status);

        $legacy = CashAdvance::create(['employee_id' => $this->filer->id, 'requested_amount' => 50, 'requires_manager_approval' => true, 'operations_manager_employee_id' => $this->substitute->id, 'operations_manager_status' => 'pending', 'status' => 'pending']);
        $rejected = app(\App\Services\OperationsManagerCashAdvanceApprovalService::class)->reject($legacy, $this->substitute, 'Historical rejection regression');
        self::assertSame(CashAdvance::MANAGER_STATUS_REJECTED, $rejected->operations_manager_status);
        self::assertNull($rejected->workflow_version);
        self::assertNull($rejected->department_approver_employee_id);
    }

    public function test_employee_retention_rejects_mandatory_and_uses_server_canonical_fixed_schedule(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        Auth::login($this->filerAccount);
        $invalid = $this->retentionRequest();
        $invalid->merge(['retention_type' => 'mandatory']);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($invalid);
            self::fail('Employee-filed Mandatory Retention was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('retention_type', $e->errors());
        }
        self::assertSame(0, \App\Models\EmployeeRetentionRequest::query()->count());

        $request = $this->retentionRequest($this->fallbackHead->id);
        $request->merge([
            'start_year' => 2099,
            'start_month' => 12,
            'start_pay_period' => 2,
            'scheduled_installment_count' => 99,
            'total_amount' => 1,
        ]);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($request);
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('discretionary', $row->retention_type);
        self::assertSame('fixed_amount', $row->deduction_method);
        self::assertSame(2026, $row->start_year);
        self::assertSame(8, $row->start_month);
        self::assertSame(2, $row->start_pay_period);
        self::assertSame(5, $row->scheduled_installment_count);
        self::assertSame(500.0, (float) $row->total_amount);
        self::assertSame($this->head->id, $row->department_approver_employee_id);
    }

    public function test_admin_mandatory_retention_activates_without_any_approval_or_acknowledgment_queue(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        Auth::login($this->backOfficeAccount);
        $request = $this->retentionBackOfficeRequest($this->filer->id, $this->fallbackHead->id);
        $request->merge(['retention_type' => 'mandatory']);
        $response = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($request);
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('approved', $row->status);
        self::assertNull($row->operations_manager_employee_id);
        self::assertNull($row->department_approver_employee_id);
        self::assertNull($row->department_approver_source);
        self::assertNull($row->operations_manager_status);
        self::assertNull($row->employee_acknowledgment_status);
        self::assertNotNull($row->approved_setting_id);
        self::assertSame('active', $row->approvedSetting?->status);
        self::assertCount(5, $row->schedules);

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $counts = app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount);
        self::assertSame(0, $counts['employee_retention_requests']);
        self::assertSame(0, $counts['atd_authorization']);
    }

    public function test_admin_mandatory_retention_for_department_head_target_activates_without_approval_routing(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        Auth::login($this->backOfficeAccount);
        $request = $this->retentionBackOfficeRequest($this->head->id, $this->fallbackHead->id);
        $request->merge(['retention_type' => 'mandatory']);

        $response = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($request);
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->head->id, $row->employee_id);
        self::assertSame('approved', $row->status);
        self::assertNull($row->operations_manager_employee_id);
        self::assertNull($row->department_approver_employee_id);
        self::assertNull($row->department_approver_source);
        self::assertNull($row->operations_manager_status);
        self::assertNull($row->employee_acknowledgment_status);
        self::assertSame('active', $row->approvedSetting?->status);
        self::assertGreaterThan(0, $row->schedules()->count());

        $headAccount = UserModel::query()
            ->where('employee_id', $this->head->id)
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE)
            ->firstOrFail();
        $counts = app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount);
        self::assertSame(0, $counts['employee_retention_requests']);
        self::assertSame(0, $counts['atd_authorization']);
    }

    public function test_required_retention_example_persists_nine_cutoffs_and_1800_total(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        DB::table('payrelease')->where('emid', $this->filer->id)->update(['payrel' => 1]);
        Auth::login($this->backOfficeAccount);
        $request = $this->retentionBackOfficeRequest($this->filer->id);
        $request->merge(['retention_type' => 'mandatory', 'deduction_amount' => 200, 'deduction_frequency' => 'semi_monthly']);
        app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($request);
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        self::assertSame(1800.0, (float) $row->total_amount);
        self::assertSame(9, $row->scheduled_installment_count);
        self::assertSame([
            '2026-08-2', '2026-09-1', '2026-09-2', '2026-10-1', '2026-10-2',
            '2026-11-1', '2026-11-2', '2026-12-1', '2026-12-2',
        ], $row->schedules->map(fn ($schedule) => sprintf('%04d-%02d-%d', $schedule->payroll_year, $schedule->payroll_month, $schedule->payroll_period))->all());
        self::assertSame(array_fill(0, 9, 200.0), $row->schedules->pluck('scheduled_amount')->map(fn ($amount) => (float) $amount)->all());
    }

    public function test_percentage_preview_uses_released_gross_then_salary_half_pay_fallback(): void
    {
        $service = app(\App\Services\RetentionPercentagePreviewService::class);
        $fallback = $service->preview($this->filer->id, 5, 3);
        self::assertSame('salary_half_pay_estimate', $fallback['source']);
        self::assertSame(10000.0, $fallback['reference_gross']);
        self::assertSame(500.0, $fallback['estimated_deduction']);
        self::assertSame(1500.0, $fallback['estimated_total']);

        DB::table('payrelease')->where('emid', $this->filer->id)->update(['payrel' => 1, 'eeamt' => 12345]);
        DB::table('payrelease')->insert(['emid' => $this->filer->id, 'payid' => 2, 'paytype' => 2, 'lmnth' => 8, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 1, 'eeamt' => 655, 'payroll_coverage_type' => 'cutoff']);
        $released = $service->preview($this->filer->id, 5, 3);
        self::assertSame('latest_released_payroll', $released['source']);
        self::assertSame(13000.0, $released['reference_gross']);
        self::assertSame(650.0, $released['estimated_deduction']);
    }

    public function test_percentage_preview_uses_gross_and_does_not_mutate_payroll_or_ledgers(): void
    {
        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        DB::table('payrelease')->insert([
            ['emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1, 'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1, 'eeamt' => 7800, 'payroll_coverage_type' => 'cutoff'],
            ['emid' => $this->filer->id, 'payid' => 2, 'paytype' => 4, 'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1, 'eeamt' => 1238, 'payroll_coverage_type' => 'cutoff'],
        ]);
        $before = [
            DB::table('payrelease')->count(),
            DB::table('employee_retention_transactions')->count(),
            DB::table('employee_account_charge_deductions')->count(),
            DB::table('employee_retention_schedules')->count(),
        ];

        $preview = app(\App\Services\RetentionPercentagePreviewService::class)->preview($this->filer->id, 5, 1);

        self::assertSame('latest_released_payroll', $preview['source']);
        self::assertSame(7800.0, $preview['reference_gross']);
        self::assertSame(390.0, $preview['estimated_deduction']);
        self::assertSame($before, [
            DB::table('payrelease')->count(),
            DB::table('employee_retention_transactions')->count(),
            DB::table('employee_account_charge_deductions')->count(),
            DB::table('employee_retention_schedules')->count(),
        ]);
    }

    public function test_percentage_retention_uses_actual_gross_and_canonical_post_period_for_custom_coverage(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        Auth::login($this->backOfficeAccount);
        $request = $this->retentionBackOfficeRequest($this->filer->id);
        $request->merge(['retention_type' => 'mandatory', 'deduction_method' => 'percentage', 'deduction_amount' => null, 'deduction_percentage' => 5]);
        app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($request);
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        $service = app(\App\Services\Payroll\EmployeeRetentionDeductionService::class);

        self::assertCount(0, $service->dueRowsForEmployee($this->filer->id, 8, 2026, 1, '2099-01-01', 'cutoff', 10000));
        $customDue = $service->dueRowsForEmployee($this->filer->id, 8, 2026, 2, '2026-08-27', 'custom', 10000);
        self::assertCount(1, $customDue);
        self::assertSame(500.0, $customDue[0]->amount);
        $due = $service->dueRowsForEmployee($this->filer->id, 8, 2026, 2, '2099-01-01', 'cutoff', 12345.67);
        self::assertCount(1, $due);
        self::assertSame(617.28, $due[0]->amount);
        self::assertNull($row->schedules->first()->scheduled_amount);

        $first = $service->postPayrollDeduction($this->filer->id, 8, 2026, 2, $due[0]->amount, $this->backOfficeAccount->id, false, 'cutoff', '1900-01-01', '2099-01-01', $due[0]->payroll_run_key, $due[0]->setting_id, $due[0]->schedule_id);
        $again = $service->postPayrollDeduction($this->filer->id, 8, 2026, 2, $due[0]->amount, $this->backOfficeAccount->id, false, 'cutoff', '1900-01-01', '2099-01-01', $due[0]->payroll_run_key, $due[0]->setting_id, $due[0]->schedule_id);
        self::assertSame($first->id, $again->id);
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertCount(0, $service->dueRowsForEmployee($this->filer->id, 8, 2026, 2, null, 'cutoff', 99999));

        $service->reverseForPayrollScope([$this->filer->id], 8, 2026, 2, $this->backOfficeAccount->id);
        $regeneratedDue = $service->dueRowsForEmployee($this->filer->id, 8, 2026, 2, '2026-08-31', 'cutoff', 12345.67);
        self::assertCount(1, $regeneratedDue);
        $regenerated = $service->postPayrollDeduction($this->filer->id, 8, 2026, 2, $regeneratedDue[0]->amount, $this->backOfficeAccount->id, false, 'cutoff', '2026-08-16', '2026-08-31', $regeneratedDue[0]->payroll_run_key, $regeneratedDue[0]->setting_id, $regeneratedDue[0]->schedule_id);
        self::assertNotSame($first->id, $regenerated->id);
        self::assertSame(2, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'reversal')->count());
        self::assertSame('deducted', $row->schedules->first()->fresh()->status);
        self::assertCount(1, $service->dueRowsForEmployee($this->filer->id, 12, 2026, 2, '2099-12-31', 'cutoff', 20000));
        self::assertCount(0, $service->dueRowsForEmployee($this->filer->id, 1, 2027, 1, '2027-01-15', 'cutoff', 20000));
    }

    public function test_fixed_retention_completes_naturally_and_reopens_safely_for_regeneration(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        Auth::login($this->backOfficeAccount);
        $httpRequest = $this->retentionBackOfficeRequest($this->filer->id);
        $httpRequest->merge([
            'retention_type' => 'mandatory', 'deduction_method' => 'fixed_amount',
            'deduction_amount' => 200, 'deduction_frequency' => 'semi_monthly',
            'end_year' => 2026, 'end_month' => 8, 'end_pay_period' => 2,
        ]);
        app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($httpRequest);
        $request = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        $service = app(\App\Services\Payroll\EmployeeRetentionDeductionService::class);
        $due = $service->dueRowsForEmployee($this->filer->id, 8, 2026, 2, '2026-08-27', 'custom', 7800);
        self::assertCount(1, $due);

        $service->postPayrollDeduction(
            $this->filer->id, 8, 2026, 2, 200, $this->backOfficeAccount->id, false,
            'custom', '2026-08-12', '2026-08-27', $due[0]->payroll_run_key,
            $due[0]->setting_id, $due[0]->schedule_id
        );

        self::assertSame('completed', $request->fresh()->status);
        self::assertNotNull($request->fresh()->completed_at);
        self::assertSame('completed', $request->approvedSetting->fresh()->status);
        self::assertSame('deducted', $request->schedules()->firstOrFail()->status);
        $breakdown = app(\App\Services\RetentionBreakdownService::class)->forSetting($request->approvedSetting->fresh());
        self::assertSame('Deducted', $breakdown['projected'][0]['status_display']);
        self::assertSame(200.0, $breakdown['projected'][0]['actual_amount']);

        $listResponse = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)
            ->list(Request::create('/transaction/retention/list', 'GET', ['status' => 'all']))
            ->getData(true);
        self::assertSame(1, $listResponse['summary']['completed']);
        self::assertSame(0, $listResponse['summary']['approved']);
        self::assertSame('200.00', $listResponse['data'][0]['deduction_display']);

        $service->reverseForPayrollScope([$this->filer->id], 8, 2026, 2, $this->backOfficeAccount->id);
        self::assertSame('approved', $request->fresh()->status);
        self::assertNull($request->fresh()->completed_at);
        self::assertSame('active', $request->approvedSetting->fresh()->status);
        self::assertSame('reversed', $request->schedules()->firstOrFail()->status);

        $regeneratedDue = $service->dueRowsForEmployee($this->filer->id, 8, 2026, 2, '2026-08-27', 'custom', 7800);
        self::assertCount(1, $regeneratedDue);
        $service->postPayrollDeduction(
            $this->filer->id, 8, 2026, 2, 200, $this->backOfficeAccount->id, false,
            'custom', '2026-08-12', '2026-08-27', $regeneratedDue[0]->payroll_run_key,
            $regeneratedDue[0]->setting_id, $regeneratedDue[0]->schedule_id
        );
        self::assertSame('completed', $request->fresh()->status);
    }

    public function test_percentage_retention_uses_actual_gross_display_and_completes_after_final_cutoff(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 9, 5, 10, 0, 0, 'Asia/Manila'));
        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        Auth::login($this->backOfficeAccount);
        $httpRequest = $this->retentionBackOfficeRequest($this->filer->id);
        $httpRequest->merge([
            'retention_type' => 'mandatory', 'deduction_method' => 'percentage',
            'deduction_amount' => null, 'deduction_percentage' => 5,
            'deduction_frequency' => 'semi_monthly',
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 2,
        ]);
        app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($httpRequest);
        $request = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        $service = app(\App\Services\Payroll\EmployeeRetentionDeductionService::class);

        $firstDue = $service->dueRowsForEmployee($this->filer->id, 9, 2026, 1, '2026-09-11', 'custom', 7800);
        self::assertSame(390.0, $firstDue[0]->amount);
        self::assertNotSame(328.10, $firstDue[0]->amount);
        $service->postPayrollDeduction(
            $this->filer->id, 9, 2026, 1, $firstDue[0]->amount, $this->backOfficeAccount->id, false,
            'custom', '2026-08-28', '2026-09-11', $firstDue[0]->payroll_run_key,
            $firstDue[0]->setting_id, $firstDue[0]->schedule_id
        );
        self::assertSame('approved', $request->fresh()->status);
        self::assertSame('active', $request->approvedSetting->fresh()->status);

        $breakdown = app(\App\Services\RetentionBreakdownService::class)->forSetting($request->approvedSetting->fresh());
        self::assertSame('Deducted', $breakdown['projected'][0]['status_display']);
        self::assertSame(390.0, $breakdown['projected'][0]['actual_amount']);
        self::assertSame('Scheduled', $breakdown['projected'][1]['status_display']);
        self::assertNull($breakdown['projected'][1]['actual_amount']);

        $secondDue = $service->dueRowsForEmployee($this->filer->id, 9, 2026, 2, '2026-09-27', 'custom', 8200);
        self::assertSame(410.0, $secondDue[0]->amount);
        $service->postPayrollDeduction(
            $this->filer->id, 9, 2026, 2, $secondDue[0]->amount, $this->backOfficeAccount->id, false,
            'custom', '2026-09-12', '2026-09-27', $secondDue[0]->payroll_run_key,
            $secondDue[0]->setting_id, $secondDue[0]->schedule_id
        );

        self::assertSame('completed', $request->fresh()->status);
        self::assertSame('completed', $request->approvedSetting->fresh()->status);
        self::assertSame(800.0, (float) $request->approvedSetting->transactions()->sum('amount'));
        $listResponse = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)
            ->list(Request::create('/transaction/retention/list', 'GET', ['status' => 'all']))
            ->getData(true);
        self::assertSame('5% of Gross Income', $listResponse['data'][0]['deduction_display']);
        self::assertSame(1, $listResponse['summary']['completed']);

        $authorization = app(\App\Services\Report\RetentionAuthorizationReportDataService::class)->build();
        self::assertSame('5% of Gross Income', $authorization['rows'][0]['deduction_display']);
        self::assertSame('completed', $authorization['rows'][0]['status']);
        self::assertSame(0.0, $authorization['total_deduction']);
    }

    public function test_delayed_retention_activation_recomputes_start_but_preserves_end(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 5, 10, 0, 0, 'Asia/Manila'));
        $request = app(\App\Services\RetentionRequestService::class)->createRequest($this->filer, [
            'request_origin' => 'employee_filed', 'retention_type' => 'discretionary', 'deduction_method' => 'fixed_amount',
            'deduction_amount' => 200, 'deduction_frequency' => 'semi_monthly', 'end_year' => 2026, 'end_month' => 9,
            'end_pay_period' => 2, 'purpose' => 'Delayed approval', 'operations_manager_employee_id' => $this->head->id,
            'department_approver_employee_id' => $this->head->id, 'department_approver_source' => 'head',
        ]);
        self::assertSame(1, $request->start_pay_period);
        self::assertSame(4, $request->scheduled_installment_count);
        DB::table('payrelease')->where('emid', $this->filer->id)->update(['payrel' => 1]);
        $request->update(['status' => 'approved']);
        $setting = app(\App\Services\RetentionPayrollSyncService::class)->createActiveSettingFromApprovedRequest($request->fresh(), $this->backOfficeAccount->id);

        self::assertSame(2, $setting->start_pay_period);
        self::assertSame(9, $setting->end_month);
        self::assertSame(2, $setting->end_pay_period);
        self::assertCount(3, $setting->schedules);
        self::assertSame(600.0, (float) $request->fresh()->total_amount);
    }

    public function test_start_resolver_uses_filing_window_and_only_released_employee_cutoffs_move_it_forward(): void
    {
        $service = app(\App\Services\PayrollDeductionScheduleService::class);
        DB::table('payrelease')->where('emid', $this->filer->id)->delete();

        self::assertSame('2026-08-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-05')->key());
        self::assertSame('2026-08-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_first_cutoff', '2026-08-05')->key());
        self::assertSame('2026-08-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_month_end', '2026-08-05')->key());

        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 1,
            'payroll_coverage_type' => 'custom',
        ]);
        self::assertSame('2026-08-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-05')->key());
        self::assertSame('2026-09-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_first_cutoff', '2026-08-05')->key());
        self::assertSame('2026-08-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_month_end', '2026-08-05')->key());
        DB::table('payrelease')->where('emid', $this->filer->id)->delete();

        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 2, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1,
            'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame('2026-08-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-05')->key());

        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 1, 'payrel' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame('2026-08-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-05')->key());

        DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 1)->update(['payrel' => 1]);
        self::assertSame('2026-08-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-05')->key());
        self::assertSame('2026-09-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_first_cutoff', '2026-08-05')->key());
        self::assertSame('2026-08-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_month_end', '2026-08-05')->key());

        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1,
            'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame('2026-09-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_month_end', '2026-08-20')->key());

        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 0,
            'payroll_coverage_type' => 'custom',
            'payroll_coverage_from' => '2026-08-12', 'payroll_coverage_to' => '2026-08-27',
        ]);
        self::assertSame('2026-08-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-20')->key());

        DB::table('payrelease')->where('emid', $this->filer->id)->update(['payrel' => 1]);
        self::assertSame('2026-09-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'semi_monthly', '2026-08-20')->key());
        self::assertSame('2026-09-1', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_first_cutoff', '2026-08-20')->key());
        self::assertSame('2026-09-2', $service->resolveNextAvailableForEmployee($this->filer->id, 'monthly_month_end', '2026-08-20')->key());
    }

    public function test_activation_uses_later_calendar_window_and_never_moves_before_filing_start(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 5, 10, 0, 0, 'Asia/Manila'));
        $request = app(\App\Services\RetentionRequestService::class)->createRequest($this->filer, [
            'request_origin' => 'employee_filed', 'retention_type' => 'discretionary', 'deduction_method' => 'fixed_amount',
            'deduction_amount' => 200, 'deduction_frequency' => 'semi_monthly', 'end_year' => 2026, 'end_month' => 10,
            'end_pay_period' => 2, 'purpose' => 'Later activation window', 'operations_manager_employee_id' => $this->head->id,
            'department_approver_employee_id' => $this->head->id, 'department_approver_source' => 'head',
        ]);
        self::assertSame('2026-08-1', sprintf('%04d-%02d-%d', $request->start_year, $request->start_month, $request->start_pay_period));

        Carbon::setTestNow(Carbon::create(2026, 9, 14, 10, 0, 0, 'Asia/Manila'));
        $request->update(['status' => 'approved']);
        $setting = app(\App\Services\RetentionPayrollSyncService::class)
            ->createActiveSettingFromApprovedRequest($request->fresh(), $this->backOfficeAccount->id);

        self::assertSame('2026-09-2', sprintf('%04d-%02d-%d', $setting->start_year, $setting->start_month, $setting->start_pay_period));
        self::assertSame('2026-10-2', sprintf('%04d-%02d-%d', $setting->end_year, $setting->end_month, $setting->end_pay_period));
        self::assertSame(['2026-09-2', '2026-10-1', '2026-10-2'], $setting->schedules->map(fn ($row) => sprintf('%04d-%02d-%d', $row->payroll_year, $row->payroll_month, $row->payroll_period))->all());
        self::assertSame(600.0, (float) $request->fresh()->total_amount);
    }

    public function test_cash_advance_canonical_schedule_preserves_principal_and_cutoff_matching(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        DB::table('payrelease')->where('emid', $this->filer->id)->update(['payrel' => 1]);
        $cashAdvance = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 9000, 'authorized_for_deduction' => true,
            'requires_manager_approval' => true, 'operations_manager_status' => 'approved', 'status' => 'pending',
        ]);
        $charge = app(\App\Services\EmployeeAccountChargeService::class)->approveCashAdvance($cashAdvance, [
            'approved_amount' => 9000, 'deduction_frequency' => 'semi_monthly',
            'end_year' => 2026, 'end_month' => 12, 'end_pay_period' => 2,
        ], $this->backOfficeAccount->id);

        self::assertSame('canonical_cutoff', $charge->schedule_mode);
        self::assertSame(9000.0, (float) $charge->approved_amount);
        self::assertSame(9, $charge->number_of_payments);
        self::assertCount(9, $charge->schedules);
        self::assertSame(9000.0, round($charge->schedules->sum('scheduled_amount'), 2));
        self::assertSame(array_fill(0, 9, 1000.0), $charge->schedules->pluck('scheduled_amount')->map(fn ($amount) => (float) $amount)->all());

        $deductions = app(\App\Services\Payroll\EmployeeAccountChargeDeductionService::class);
        $due = $deductions->dueRowsForEmployee($this->filer->id, 8, 2026, 2, 'cutoff', '1900-01-01', '2099-01-01', null, null, 'cash-2026-08-2');
        self::assertCount(1, $due);
        self::assertCount(0, $deductions->dueRowsForEmployee($this->filer->id, 8, 2026, 1, 'cutoff', '2026-08-01', '2026-08-15'));
        $customDue = $deductions->dueRowsForEmployee($this->filer->id, 8, 2026, 2, 'custom', '2026-08-12', '2026-08-27', null, null, 'cash-custom-2026-08-2');
        self::assertCount(1, $customDue);
        self::assertSame(1000.0, (float) $customDue[0]->amount);
        self::assertCount(0, $deductions->dueRowsForEmployee($this->filer->id, 7, 2026, 2, 'cutoff'));
        self::assertCount(0, $deductions->dueRowsForEmployee($this->filer->id, 8, 2027, 2, 'cutoff'));

        $post = fn () => $deductions->postDeduction(
            $this->filer->id, 8, 2026, 2, (int) $due[0]->payid, (float) $due[0]->amount,
            (int) $due[0]->employee_account_charge_id, (int) $due[0]->employee_account_charge_schedule_id,
            'cash-2026-08-2', 'cutoff', '1900-01-01', '2099-01-01', $this->backOfficeAccount->id
        );
        $post();
        $post();
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('status', 'posted')->count());
        self::assertSame(1, $charge->fresh()->successful_deduction_count);
        $deductions->reverseForPayrollScope([$this->filer->id], 8, 2026, 2, $this->backOfficeAccount->id);
        self::assertSame(0, $charge->fresh()->successful_deduction_count);
        self::assertSame('pending', $charge->schedules->first()->fresh()->status);
        $post();
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('status', 'posted')->count());
        self::assertSame(1, $charge->fresh()->successful_deduction_count);
    }

    public function test_run_aware_cash_advance_projection_materializes_once_and_stays_pending_during_regeneration(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $cashAdvance = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 300, 'approved_amount' => 300,
            'authorized_for_deduction' => true, 'operations_manager_status' => 'approved', 'status' => 'approved',
        ]);
        $deductionId = (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id');
        $charge = \App\Models\EmployeeAccountCharge::query()->create([
            'employee_id' => $this->filer->id, 'source_type' => 'cash_advance', 'source_id' => $cashAdvance->id,
            'deduction_id' => $deductionId, 'original_amount' => 300, 'approved_amount' => 300,
            'paid_amount' => 0, 'remaining_balance' => 300, 'deduction_per_payroll' => 100,
            'number_of_payments' => 3, 'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'run_aware',
            'start_deduction_date' => '2026-08-01', 'status' => 'approved', 'authorized_for_deduction' => true,
            'approved_at' => '2026-08-01 08:00:00',
        ]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $generator = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);

        foreach ([1, 2, 3] as $generation) {
            $generator->generate($filters);
            $schedules = $charge->schedules()->whereNotNull('installment_sequence')->orderBy('installment_sequence')->get();
            self::assertCount(3, $schedules, "Generation {$generation} must not duplicate the projected schedule.");
            self::assertSame(300.0, round((float) $schedules->sum('scheduled_amount'), 2));
            self::assertSame(0.0, round((float) $schedules->sum('deducted_amount'), 2));
            self::assertSame(3, $schedules->where('status', 'pending')->count());
            self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);
            self::assertSame(0.0, (float) $charge->fresh()->paid_amount);
            self::assertSame('approved', $charge->fresh()->status);
            self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        }
    }

    public function test_cash_advance_additional_cutoffs_drive_projection_payroll_replacement_and_regeneration(): void
    {
        $cashAdvance = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 4000, 'approved_amount' => 4000,
            'authorized_for_deduction' => true, 'operations_manager_status' => 'approved', 'status' => 'approved',
        ]);
        $deductionId = (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id');
        $charge = \App\Models\EmployeeAccountCharge::query()->create([
            'employee_id' => $this->filer->id, 'source_type' => 'cash_advance', 'source_id' => $cashAdvance->id,
            'deduction_id' => $deductionId, 'original_amount' => 4000, 'approved_amount' => 4000,
            'remaining_balance' => 4000, 'deduction_per_payroll' => 1333.33, 'number_of_payments' => 3,
            'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'canonical_cutoff',
            'status' => 'approved', 'authorized_for_deduction' => true, 'approved_at' => now(),
        ]);
        foreach ([[2026, 9, 1, 1333.33], [2026, 9, 2, 1333.33], [2026, 10, 1, 1333.34]] as $index => [$year, $month, $period, $amount]) {
            $charge->schedules()->create([
                'installment_sequence' => $index + 1, 'payroll_year' => $year, 'payroll_month' => $month,
                'payroll_period' => $period, 'scheduled_amount' => $amount, 'normal_amount' => $amount,
                'remaining_after' => max(0, 4000 - (($index + 1) * 1333.33)), 'status' => 'pending',
            ]);
        }
        \App\Models\CashAdvanceAdditionalDeductionRequest::query()->create([
            'employee_account_charge_id' => $charge->id, 'employee_id' => $this->filer->id,
            'requested_amount' => 166.67, 'approved_amount' => 166.67,
            'requested_effective_date' => '2026-09-15', 'approved_effective_date' => '2026-09-15',
            'authorization_confirmed' => true, 'status' => 'approved',
        ]);

        $additional = app(\App\Services\CashAdvanceAdditionalDeductionService::class);
        self::assertSame(['2026-09-1', '2026-09-2', '2026-10-1'], collect($additional->eligibleCutoffs($charge))->pluck('key')->all());
        $additional->recalculateProjectedSchedule($charge->fresh(['additionalDeductionRequests']));
        self::assertSame([1500.0, 1500.0, 1000.0], $charge->schedules()->orderBy('installment_sequence')->pluck('projected_total_amount')->map(fn ($value) => (float) $value)->all());

        $payroll = app(\App\Services\Payroll\EmployeeAccountChargeDeductionService::class);
        $first = $payroll->dueRowsForEmployee($this->filer->id, 9, 2026, 1)->sole();
        self::assertSame(1500.0, (float) $first->amount);
        $payroll->postDeduction($this->filer->id, 9, 2026, 1, $deductionId, 1500, $charge->id, $first->employee_account_charge_schedule_id, 'phase-a-regen', actorUserId: $this->backOfficeAccount->id);
        self::assertSame(166.67, (float) DB::table('employee_account_charge_deductions')->where('payroll_run_key', 'phase-a-regen')->value('additional_due_amount'));
        self::assertSame(['2026-09-2', '2026-10-1'], collect($additional->eligibleCutoffs($charge->fresh()))->pluck('key')->all());

        $payroll->reverseForPayrollScope([$this->filer->id], 9, 2026, 1, $this->backOfficeAccount->id);
        $regenerated = $payroll->dueRowsForEmployee($this->filer->id, 9, 2026, 1)->sole();
        self::assertSame(1500.0, (float) $regenerated->amount);
        $payroll->postDeduction($this->filer->id, 9, 2026, 1, $deductionId, 1500, $charge->id, $regenerated->employee_account_charge_schedule_id, 'phase-a-regen', actorUserId: $this->backOfficeAccount->id);
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('payroll_run_key', 'phase-a-regen')->where('status', 'posted')->count());

        \App\Models\CashAdvanceAdditionalDeductionRequest::query()->create([
            'employee_account_charge_id' => $charge->id, 'employee_id' => $this->filer->id,
            'requested_amount' => 100, 'approved_amount' => 100,
            'requested_effective_date' => '2026-10-15', 'approved_effective_date' => '2026-10-15',
            'authorization_confirmed' => true, 'status' => 'approved',
        ]);
        $second = $payroll->dueRowsForEmployee($this->filer->id, 9, 2026, 2)->sole();
        self::assertSame(1500.0, (float) $second->amount);
        $payroll->postDeduction($this->filer->id, 9, 2026, 2, $deductionId, 1500, $charge->id, $second->employee_account_charge_schedule_id, 'phase-a-second', actorUserId: $this->backOfficeAccount->id);
        self::assertSame(1000.0, (float) $payroll->dueRowsForEmployee($this->filer->id, 10, 2026, 1)->sole()->amount);
    }

    public function test_cash_advance_additional_cutoff_validation_rejects_fabricated_and_stale_cutoffs(): void
    {
        $ids = $this->seedProtectedDeductionScenario(0, 500, 'PHASE-A-VALIDATION');
        $charge = \App\Models\EmployeeAccountCharge::query()->findOrFail($ids['charge_id']);
        $service = app(\App\Services\CashAdvanceAdditionalDeductionService::class);

        try {
            $service->request($charge, $this->filer->id, [
                'requested_amount' => 50, 'requested_effective_cutoff' => '2026-08-1',
                'authorization_confirmed' => true, 'employee_reason' => 'Fabricated cutoff',
            ]);
            self::fail('A fabricated cutoff must be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('requested_effective_cutoff', $exception->errors());
        }

        $pending = $service->request($charge, $this->filer->id, [
            'requested_amount' => 50, 'requested_effective_cutoff' => '2026-08-2',
            'authorization_confirmed' => true, 'employee_reason' => 'Valid when filed',
        ]);
        $schedule = $charge->schedules()->firstOrFail();
        DB::table('employee_account_charge_deductions')->insert([
            'employee_account_charge_id' => $charge->id, 'employee_account_charge_schedule_id' => $schedule->id,
            'employee_id' => $this->filer->id, 'payroll_month' => 8, 'payroll_year' => 2026,
            'payroll_period' => 2, 'amount' => 500, 'status' => 'posted', 'posted_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->review($pending, true, 50, null, '2026-08-2');
    }

    public function test_generated_cash_advance_draft_locks_cutoff_before_additional_approval(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 4000, 'sghalf' => 2000, 'dayamt' => 200]);
        $ids = $this->seedProtectedDeductionScenario(0, 500, 'PHASE-A-DRAFT-REGEN');
        DB::table('employee_account_charges')->where('id', $ids['charge_id'])->update([
            'original_amount' => 700, 'approved_amount' => 700, 'remaining_balance' => 700,
        ]);
        $charge = \App\Models\EmployeeAccountCharge::query()->findOrFail($ids['charge_id']);
        $additional = app(\App\Services\CashAdvanceAdditionalDeductionService::class);
        $pending = $additional->request($charge, $this->filer->id, [
            'requested_amount' => 200, 'requested_effective_cutoff' => '2026-08-2',
            'authorization_confirmed' => true, 'employee_reason' => 'Apply to regenerable draft',
        ]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $payroll = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $payroll->generate($filters);

        self::assertSame(500.0, (float) DB::table('payrelease')->where('employee_account_charge_id', $charge->id)->sum('eeamt'));
        self::assertSame([], collect($additional->eligibleCutoffs($charge->fresh()))->pluck('key')->all());

        try {
            $additional->review($pending, true, 200, null, '2026-08-2');
            self::fail('A generated payroll cutoff must remain locked even when unreleased.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertSame(
                'The selected cutoff is no longer available because payroll has already been generated. Select another eligible scheduled Cut-off.',
                $exception->errors()['approved_effective_cutoff'][0] ?? null
            );
        }
    }

    public function test_generated_cutoff_is_rejected_when_a_stale_additional_request_is_submitted(): void
    {
        $ids = $this->seedProtectedDeductionScenario(0, 500, 'PHASE-A-STALE-GENERATED');
        $charge = \App\Models\EmployeeAccountCharge::query()->findOrFail($ids['charge_id']);
        $scheduleId = (int) DB::table('employee_account_charge_schedules')
            ->where('employee_account_charge_id', $charge->id)
            ->value('id');

        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => $ids['cash_deduction_id'], 'paytype' => 5,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 0, 'eeamt' => 500,
            'employee_account_charge_id' => $charge->id,
            'employee_account_charge_schedule_id' => $scheduleId,
            'payroll_run_key' => 'phase-a-stale-generated',
        ]);

        try {
            app(\App\Services\CashAdvanceAdditionalDeductionService::class)->request($charge, $this->filer->id, [
                'requested_amount' => 50, 'requested_effective_cutoff' => '2026-08-2',
                'authorization_confirmed' => true, 'employee_reason' => 'Stale generated cutoff',
            ]);
            self::fail('A stale generated cutoff must be rejected during submission.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertSame(
                'The selected cutoff is no longer available because payroll has already been generated. Select another eligible scheduled Cut-off.',
                $exception->errors()['requested_effective_cutoff'][0] ?? null
            );
        }
    }

    public function test_cash_advance_additional_amount_starts_only_at_its_selected_later_cutoff(): void
    {
        $cashAdvance = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 3000, 'approved_amount' => 3000,
            'authorized_for_deduction' => true, 'operations_manager_status' => 'approved', 'status' => 'approved',
        ]);
        $deductionId = (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id');
        $charge = \App\Models\EmployeeAccountCharge::query()->create([
            'employee_id' => $this->filer->id, 'source_type' => 'cash_advance', 'source_id' => $cashAdvance->id,
            'deduction_id' => $deductionId, 'original_amount' => 3000, 'approved_amount' => 3000,
            'remaining_balance' => 3000, 'deduction_per_payroll' => 1000, 'number_of_payments' => 3,
            'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'canonical_cutoff',
            'status' => 'approved', 'authorized_for_deduction' => true, 'approved_at' => now(),
        ]);
        foreach ([[9, 1], [9, 2], [10, 1]] as $index => [$month, $period]) {
            $charge->schedules()->create([
                'installment_sequence' => $index + 1, 'payroll_year' => 2026, 'payroll_month' => $month,
                'payroll_period' => $period, 'scheduled_amount' => 1000, 'normal_amount' => 1000,
                'remaining_after' => 2000 - ($index * 1000), 'status' => 'pending',
            ]);
        }
        \App\Models\CashAdvanceAdditionalDeductionRequest::query()->create([
            'employee_account_charge_id' => $charge->id, 'employee_id' => $this->filer->id,
            'requested_amount' => 200, 'approved_amount' => 200,
            'requested_effective_date' => '2026-09-30', 'approved_effective_date' => '2026-09-30',
            'authorization_confirmed' => true, 'status' => 'approved',
        ]);

        $payroll = app(\App\Services\Payroll\EmployeeAccountChargeDeductionService::class);
        self::assertSame(1000.0, (float) $payroll->dueRowsForEmployee($this->filer->id, 9, 2026, 1)->sole()->amount);
        self::assertSame(1200.0, (float) $payroll->dueRowsForEmployee($this->filer->id, 9, 2026, 2)->sole()->amount);
        self::assertSame(1200.0, (float) $payroll->dueRowsForEmployee($this->filer->id, 10, 2026, 1)->sole()->amount);
    }

    public function test_cash_advance_projection_stops_at_zero_and_completion_uses_final_payoff_cutoff(): void
    {
        $cashAdvance = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 500, 'approved_amount' => 500,
            'authorized_for_deduction' => true, 'operations_manager_status' => 'approved', 'status' => 'approved',
        ]);
        $deductionId = (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id');
        $charge = \App\Models\EmployeeAccountCharge::query()->create([
            'employee_id' => $this->filer->id, 'source_type' => 'cash_advance', 'source_id' => $cashAdvance->id,
            'deduction_id' => $deductionId, 'original_amount' => 500, 'approved_amount' => 500,
            'remaining_balance' => 500, 'deduction_per_payroll' => 62.50, 'number_of_payments' => 8,
            'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'canonical_term',
            'status' => 'approved', 'authorized_for_deduction' => true, 'approved_at' => now(),
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 2,
            'end_year' => 2027, 'end_month' => 1, 'end_pay_period' => 1,
        ]);
        foreach ([[2026, 9, 2], [2026, 10, 1], [2026, 10, 2], [2026, 11, 1], [2026, 11, 2], [2026, 12, 1], [2026, 12, 2], [2027, 1, 1]] as $index => [$year, $month, $period]) {
            $charge->schedules()->create([
                'installment_sequence' => $index + 1, 'payroll_year' => $year, 'payroll_month' => $month,
                'payroll_period' => $period, 'scheduled_amount' => 62.50, 'normal_amount' => 62.50,
                'remaining_after' => max(0, 500 - (($index + 1) * 62.50)), 'status' => 'pending',
            ]);
        }
        CashAdvanceAdditionalDeductionRequest::query()->create([
            'employee_account_charge_id' => $charge->id, 'employee_id' => $this->filer->id,
            'requested_amount' => 100, 'approved_amount' => 100,
            'requested_effective_date' => '2026-10-15', 'approved_effective_date' => '2026-10-15',
            'authorization_confirmed' => true, 'status' => 'approved',
        ]);

        $service = app(\App\Services\CashAdvanceAdditionalDeductionService::class);
        $service->recalculateProjectedSchedule($charge->fresh(['additionalDeductionRequests']));
        $freshCharge = $charge->fresh(['schedules', 'additionalDeductionRequests']);
        $projected = $service->projectedScheduleRows($freshCharge);

        self::assertCount(8, $freshCharge->schedules);
        self::assertCount(4, $projected);
        self::assertSame(0.0, (float) $projected->last()->remaining_after);
        self::assertSame('November 2026 — 15th Cut-off', $service->projectedCompletionLabel($freshCharge));
        self::assertSame([62.5, 162.5, 162.5, 112.5], $projected->pluck('projected_total_amount')->map(fn ($amount) => (float) $amount)->all());
    }

    public function test_low_level_cash_advance_posting_caps_amount_at_current_remaining_balance(): void
    {
        $ids = $this->seedProtectedDeductionScenario(0, 500, 'PHASE-A-CAP');
        $deductions = app(\App\Services\Payroll\EmployeeAccountChargeDeductionService::class);

        $deductions->postDeduction(
            $this->filer->id, 8, 2026, 2, $ids['cash_deduction_id'], 800,
            $ids['charge_id'], (int) DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $ids['charge_id'])->value('id'),
            'phase-a-cap', 'cutoff', '1900-01-01', '2099-01-01', $this->backOfficeAccount->id
        );

        self::assertSame(500.0, (float) DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $ids['charge_id'])->value('amount'));
        self::assertSame(0.0, (float) DB::table('employee_account_charges')->where('id', $ids['charge_id'])->value('remaining_balance'));
    }

    public function test_released_cutoff_cannot_be_activated_by_later_approval(): void
    {
        $ids = $this->seedProtectedDeductionScenario(0, 500, 'PHASE-A-RELEASED');
        $charge = \App\Models\EmployeeAccountCharge::query()->findOrFail($ids['charge_id']);
        $service = app(\App\Services\CashAdvanceAdditionalDeductionService::class);
        $pending = $service->request($charge, $this->filer->id, [
            'requested_amount' => 50, 'requested_effective_cutoff' => '2026-08-2',
            'authorization_confirmed' => true, 'employee_reason' => 'Released before review',
        ]);
        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1,
        ]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->review($pending, true, 50, null, '2026-08-2');
    }

    public function test_custom_coverage_payroll_uses_canonical_retention_and_cash_advance_post_period_with_metadata(): void
    {
        $this->filer->update(['employee_type' => 'key_personnel']);
        $retentionDeductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');
        $otherDeductionId = DB::table('deduction')->insertGetId(['code' => 'OTHER_TEST', 'name' => 'Other Test Deduction']);

        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => 'ATD-CUSTOM-POST-PERIOD', 'employee_id' => $this->filer->id,
            'request_origin' => 'admin_created', 'retention_type' => 'mandatory',
            'deduction_amount' => 200, 'deduction_method' => 'fixed_amount',
            'deduction_frequency' => 'semi_monthly', 'total_amount' => 200,
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2,
            'end_year' => 2026, 'end_month' => 8, 'end_pay_period' => 2,
            'scheduled_installment_count' => 1, 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $this->filer->id, 'retention_request_id' => $requestId,
            'deduction_amount' => 200, 'deduction_method' => 'fixed_amount',
            'deduction_frequency' => 'semi_monthly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2,
            'end_year' => 2026, 'end_month' => 8, 'end_pay_period' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        $retentionScheduleId = DB::table('employee_retention_schedules')->insertGetId([
            'employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId,
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 8,
            'payroll_period' => 2, 'deduction_method' => 'fixed_amount',
            'scheduled_amount' => 200, 'deducted_amount' => 0, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('emdeduc')->insert([
            ['emid' => $this->filer->id, 'deducid' => $retentionDeductionId, 'dperiod' => 3, 'eeamt' => 1000, 'source_type' => 'per_employee', 'status' => 'active'],
            ['emid' => $this->filer->id, 'deducid' => $otherDeductionId, 'dperiod' => 3, 'eeamt' => 75, 'source_type' => 'per_employee', 'status' => 'active'],
        ]);

        $cashAdvanceId = DB::table('cash_advances')->insertGetId([
            'employee_id' => $this->filer->id, 'requested_amount' => 1000,
            'approved_amount' => 1000, 'authorized_for_deduction' => true,
            'operations_manager_status' => 'approved', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $chargeId = DB::table('employee_account_charges')->insertGetId([
            'employee_id' => $this->filer->id, 'source_type' => 'cash_advance', 'source_id' => $cashAdvanceId,
            'deduction_id' => (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id'),
            'original_amount' => 1000, 'approved_amount' => 1000, 'remaining_balance' => 1000,
            'deduction_per_payroll' => 1000, 'number_of_payments' => 1,
            'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'canonical_cutoff',
            'status' => 'approved', 'authorized_for_deduction' => true,
            'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cashScheduleId = DB::table('employee_account_charge_schedules')->insertGetId([
            'employee_account_charge_id' => $chargeId, 'installment_sequence' => 1,
            'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 2,
            'scheduled_amount' => 1000, 'normal_amount' => 1000,
            'projected_total_amount' => 1000, 'deducted_amount' => 0,
            'remaining_after' => 0, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $legacyMethod = new \ReflectionMethod(
            app(\App\Services\Payroll\PayrollSalaryGenerationService::class),
            'perEmployeeDeductions'
        );
        $legacyRowsOutsideCanonicalPeriod = $legacyMethod->invoke(
            app(\App\Services\Payroll\PayrollSalaryGenerationService::class),
            $this->filer->id, 9, 2026, 1, '2026-08-28', '2026-09-11', 'custom'
        );
        self::assertContains($retentionDeductionId, $legacyRowsOutsideCanonicalPeriod->pluck('payid')->map(fn ($id) => (int) $id)->all());
        self::assertContains($otherDeductionId, $legacyRowsOutsideCanonicalPeriod->pluck('payid')->map(fn ($id) => (int) $id)->all());

        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2,
            'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'custom',
            'base_date_from' => '2026-08-12', 'base_date_to' => '2026-08-27',
        ];
        $result = app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        self::assertSame(1, $result['employee_count']);

        $retentionRelease = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)
            ->where('payid', $retentionDeductionId)->where('retention_source_type', 'payroll_deduction')->sole();
        self::assertSame(200.0, (float) $retentionRelease->eeamt);
        self::assertSame('custom', $retentionRelease->payroll_coverage_type);
        self::assertSame('2026-08-12', (string) $retentionRelease->payroll_coverage_from);
        self::assertSame('2026-08-27', (string) $retentionRelease->payroll_coverage_to);
        self::assertNull($retentionRelease->employee_retention_transaction_id);
        self::assertNotEmpty($retentionRelease->payroll_run_key);

        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('payid', $retentionDeductionId)->where('eeamt', 1000)->count());
        self::assertSame(75.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('payid', $otherDeductionId)->value('eeamt'));

        $cashRelease = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('employee_account_charge_id', $chargeId)->where('employee_account_charge_schedule_id', $cashScheduleId)->sole();
        self::assertSame(1000.0, (float) $cashRelease->eeamt);
        self::assertSame('custom', $cashRelease->payroll_coverage_type);
        self::assertSame('2026-08-12', (string) $cashRelease->payroll_coverage_from);
        self::assertSame('2026-08-27', (string) $cashRelease->payroll_coverage_to);
        self::assertSame(0, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('id', $retentionScheduleId)->value('status'));

        $this->releasePayroll($filters);
        $transaction = \App\Models\EmployeeRetentionTransaction::query()
            ->where('employee_retention_schedule_id', $retentionScheduleId)
            ->where('transaction_type', 'payroll_deduction')->firstOrFail();
        self::assertSame($transaction->id, DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('employee_retention_schedule_id', $retentionScheduleId)->value('employee_retention_transaction_id'));
        self::assertSame($settingId, (int) $transaction->retention_setting_id);
        self::assertSame($retentionScheduleId, (int) $transaction->employee_retention_schedule_id);
        self::assertSame(200.0, (float) $transaction->amount);
        self::assertSame('custom', $transaction->payroll_coverage_type);
        self::assertSame('2026-08-12', $transaction->payroll_coverage_from->toDateString());
        self::assertSame('2026-08-27', $transaction->payroll_coverage_to->toDateString());
        self::assertSame('deducted', DB::table('employee_retention_schedules')->where('id', $retentionScheduleId)->value('status'));

        Auth::login($this->filerAccount);
        $transactionPayload = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionController::class)
            ->transactions()->getData(true)['data'][0];
        self::assertSame(8, $transactionPayload['payroll_month']);
        self::assertSame(2026, $transactionPayload['payroll_year']);
        self::assertSame(2, $transactionPayload['payroll_period']);
        self::assertSame('August 2026 / 30th Cut-off', $transactionPayload['payroll_period_label']);

        $breakdown = app(\App\Services\RetentionBreakdownService::class)
            ->forSetting(\App\Models\EmployeeRetentionSetting::findOrFail($settingId));
        self::assertSame(200.0, $breakdown['progress']['total_contributed']);
        self::assertSame(0.0, (float) $breakdown['progress']['remaining_authorized']);
        self::assertSame('posted', $breakdown['projected'][0]['status']);

        $summary = app(\App\Services\Report\RetentionPayrollSummaryReportDataService::class)
            ->build(['month' => 8, 'year' => 2026, 'period_id' => 2]);
        self::assertSame(200.0, $summary['total']);
        self::assertSame(200.0, $summary['rows'][0]['amount']);

        $sheetMethod = new \ReflectionMethod(
            app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class),
            'buildPayload'
        );
        $sheet = $sheetMethod->invoke(
            app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class),
            $filters + ['branch_id' => null, 'department_id' => null],
            false
        );
        $sheetLabels = collect($sheet['columns'])->pluck('label')->all();
        self::assertContains('Retention / Employee Savings', $sheetLabels);
        self::assertContains('Cash Advance/Bale Deduction', $sheetLabels);
        $sheetHtml = view('pages.transaction.payroll.payroll_sheet_print', $sheet)->render();
        self::assertStringContainsString('Retention / Employee Savings', $sheetHtml);
        self::assertStringContainsString('Cash Advance/Bale Deduction', $sheetHtml);
        self::assertStringContainsString('1,275.00', $sheetHtml);

        self::assertSame(200.0, app(\App\Services\Report\RetentionPayrollSummaryReportDataService::class)
            ->build(['month' => 8, 'year' => 2026, 'period_id' => 2])['total']);
        self::assertSame(1, DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('retention_source_type', 'payroll_deduction')->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $chargeId)->where('status', 'posted')->count());

        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 0)->count());

        $this->expectException(\App\Exceptions\ReleasedPayrollLockedException::class);
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
    }

    public function test_shared_protected_capacity_deducts_cash_advance_then_defers_retention_at_exact_floor(): void
    {
        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        $retentionDeductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');
        $cashAdvanceDeductionId = (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id');

        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => 'ATD-PROTECTED-FLOOR', 'employee_id' => $this->filer->id,
            'request_origin' => 'admin_created', 'retention_type' => 'mandatory',
            'deduction_amount' => 500, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'semi_monthly', 'total_amount' => 500,
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2,
            'end_year' => 2026, 'end_month' => 8, 'end_pay_period' => 2,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $this->filer->id, 'retention_request_id' => $requestId,
            'deduction_amount' => 500, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'semi_monthly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2,
            'end_year' => 2026, 'end_month' => 8, 'end_pay_period' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        DB::table('employee_retention_schedules')->insert([
            'employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId,
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 2, 'deduction_method' => 'fixed_amount',
            'scheduled_amount' => 500, 'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $cashAdvanceId = DB::table('cash_advances')->insertGetId([
            'employee_id' => $this->filer->id, 'requested_amount' => 500, 'approved_amount' => 500,
            'authorized_for_deduction' => true, 'operations_manager_status' => 'approved', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $chargeId = DB::table('employee_account_charges')->insertGetId([
            'employee_id' => $this->filer->id, 'source_type' => 'cash_advance', 'source_id' => $cashAdvanceId,
            'deduction_id' => $cashAdvanceDeductionId, 'original_amount' => 500, 'approved_amount' => 500,
            'remaining_balance' => 500, 'deduction_per_payroll' => 500, 'number_of_payments' => 1,
            'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'canonical_cutoff',
            'status' => 'approved', 'authorized_for_deduction' => true, 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_account_charge_schedules')->insert([
            'employee_account_charge_id' => $chargeId, 'installment_sequence' => 1,
            'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 2,
            'scheduled_amount' => 500, 'normal_amount' => 500, 'deducted_amount' => 0,
            'remaining_after' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $augustFilters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($augustFilters);

        self::assertSame(1000.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [1, 2, 3])->sum('eeamt'));
        self::assertSame(500.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('paytype', 5)->where('payid', $cashAdvanceDeductionId)->sum('eeamt'));
        self::assertSame(0.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('paytype', 6)->where('payid', $retentionDeductionId)->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        self::assertSame(500.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [1, 2, 3])->sum('eeamt')
            - (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'));
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $chargeId)->value('remaining_balance'));

        $this->releasePayroll($augustFilters);
        self::assertSame(500.0, (float) DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->value('remaining_amount'));
        $deferredBreakdown = app(\App\Services\RetentionBreakdownService::class)
            ->forSetting(\App\Models\EmployeeRetentionSetting::query()->findOrFail($settingId));
        self::assertSame('Deferred — Minimum Take-Home', $deferredBreakdown['projected'][0]['status_display']);
        self::assertSame(500.0, $deferredBreakdown['projected'][0]['deferred_amount']);
        self::assertNull($deferredBreakdown['projected'][0]['actual_amount']);

        // The deferred final planned-cutoff obligations remain collectible on
        // a later canonical payroll. A conflicting legacy Retention row must
        // not reappear while the canonical arrear is open.
        DB::table('emdeduc')->insert([
            'emid' => $this->filer->id, 'deducid' => $retentionDeductionId, 'dperiod' => 3,
            'eeamt' => 1000, 'source_type' => 'per_employee', 'status' => 'active',
        ]);
        DB::table('salarygrade')->update(['sgamount' => 3000, 'sghalf' => 1500, 'dayamt' => 150]);
        $septemberFilters = [
            'month' => 9, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($septemberFilters);
        self::assertSame(500.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 9)->where('lyr', 2026)->where('payprd', 1)->where('paytype', 6)
            ->where('payid', $retentionDeductionId)->sum('eeamt'));
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        self::assertSame(0.0, (float) DB::table('employee_account_charges')->where('id', $chargeId)->value('remaining_balance'));

        $this->releasePayroll($septemberFilters);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        self::assertSame(0.0, (float) DB::table('employee_account_charges')->where('id', $chargeId)->value('remaining_balance'));
        $resolvedBreakdown = app(\App\Services\RetentionBreakdownService::class)
            ->forSetting(\App\Models\EmployeeRetentionSetting::query()->findOrFail($settingId));
        self::assertSame('Deducted', $resolvedBreakdown['projected'][0]['status_display']);
        self::assertSame(0.0, $resolvedBreakdown['projected'][0]['deferred_amount']);
    }

    public function test_shared_protected_capacity_blocks_retention_when_cash_advance_cannot_fit(): void
    {
        DB::table('salarygrade')->update(['sgamount' => 1800, 'sghalf' => 900, 'dayamt' => 90]);
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        $ids = $this->seedProtectedDeductionScenario(200, 500, 'ATD-PROTECTED-STRICT');
        DB::table('employee_account_charges')->where('id', $ids['charge_id'])->update([
            'original_amount' => 1500, 'approved_amount' => 1500, 'remaining_balance' => 1500,
        ]);
        DB::table('cash_advance_additional_deduction_requests')->insert([
            'employee_account_charge_id' => $ids['charge_id'], 'employee_id' => $this->filer->id,
            'requested_amount' => 1000, 'approved_amount' => 1000,
            'requested_effective_date' => '2026-08-31', 'approved_effective_date' => '2026-08-31',
            'authorization_confirmed' => true, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);

        self::assertSame(900.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [1, 2, 3])->sum('eeamt'));
        self::assertSame(0.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('paytype', 5)->whereIn('payid', [$ids['cash_deduction_id'], $ids['retention_deduction_id']])->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(1500.0, (float) DB::table('employee_account_charges')->where('id', $ids['charge_id'])->value('remaining_balance'));

        // Repeating an unreleased payroll replaces its transient arrears
        // state instead of accumulating duplicate obligations.
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());

        // A changed draft with capacity reverses the old deferred state,
        // posts each obligation once, and leaves no open arrear.
        DB::table('salarygrade')->update(['sgamount' => 4400, 'sghalf' => 2200, 'dayamt' => 220]);
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame(1500.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('paytype', 5)->where('payid', $ids['cash_deduction_id'])->sum('eeamt'));
        self::assertSame(200.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('paytype', 6)->where('payid', $ids['retention_deduction_id'])->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        self::assertSame(1500.0, (float) DB::table('employee_account_charges')->where('id', $ids['charge_id'])->value('remaining_balance'));
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $ids['charge_id'])->where('status', 'posted')->count());
    }

    public function test_weekly_retention_defers_without_failing_and_regenerates_once_after_capacity_returns(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 1000, 'sghalf' => 500, 'dayamt' => 50]);
        $retentionDeductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');

        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => 'ATD-WEEKLY-DEFER', 'employee_id' => $this->filer->id,
            'request_origin' => 'admin_created', 'retention_type' => 'mandatory',
            'deduction_amount' => 200, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'weekly',
            'payroll_coverage_type' => 'weekly', 'total_amount' => 200,
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 3,
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 3,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $this->filer->id, 'retention_request_id' => $requestId,
            'deduction_amount' => 200, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'weekly',
            'payroll_coverage_type' => 'weekly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 3,
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        DB::table('employee_retention_period_selections')->insert([
            'employee_retention_request_id' => $requestId, 'employee_retention_setting_id' => $settingId,
            'payroll_coverage_type' => 'weekly', 'payroll_period' => 6,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $scheduleId = DB::table('employee_retention_schedules')->insertGetId([
            'employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId,
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 6,
            'payroll_coverage_type' => 'weekly', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200,
            'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $filters = [
            'month' => 9, 'year' => 2026, 'cutoff' => 3, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'weekly',
            'base_date_from' => '2026-09-15', 'base_date_to' => '2026-09-21',
        ];
        $service->generate($filters);

        self::assertSame(0.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 9)->where('lyr', 2026)->where('payprd', 3)->where('paytype', 6)
            ->where('payid', $retentionDeductionId)->sum('eeamt'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('id', $scheduleId)->value('status'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_retention_schedule_id', $scheduleId)->where('transaction_type', 'payroll_deduction')->count());

        DB::table('salarygrade')->update(['sgamount' => 4400, 'sghalf' => 2200, 'dayamt' => 220]);
        $service->generate($filters);

        self::assertSame(200.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 9)->where('lyr', 2026)->where('payprd', 3)->where('paytype', 6)
            ->where('payid', $retentionDeductionId)->sum('eeamt'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('id', $scheduleId)->value('status'));
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_retention_schedule_id', $scheduleId)->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->count());

        $this->releasePayroll($filters);
        self::assertSame('deducted', DB::table('employee_retention_schedules')->where('id', $scheduleId)->value('status'));
        self::assertSame(1, DB::table('employee_retention_transactions')->where('employee_retention_schedule_id', $scheduleId)->where('transaction_type', 'payroll_deduction')->count());
    }

    public function test_weekly_percentage_retention_defers_without_failing_when_protected_capacity_is_insufficient(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 1000, 'sghalf' => 500, 'dayamt' => 50]);
        $retentionDeductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');

        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => 'ATD-WEEKLY-PERCENTAGE-DEFER', 'employee_id' => $this->filer->id,
            'request_origin' => 'admin_created', 'retention_type' => 'mandatory',
            'deduction_method' => 'percentage', 'deduction_percentage' => 5, 'deduction_frequency' => 'weekly',
            'payroll_coverage_type' => 'weekly',
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 3,
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 3,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $this->filer->id, 'retention_request_id' => $requestId,
            'deduction_method' => 'percentage', 'deduction_percentage' => 5, 'deduction_frequency' => 'weekly',
            'payroll_coverage_type' => 'weekly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 3,
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        DB::table('employee_retention_period_selections')->insert([
            'employee_retention_request_id' => $requestId, 'employee_retention_setting_id' => $settingId,
            'payroll_coverage_type' => 'weekly', 'payroll_period' => 6,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $scheduleId = DB::table('employee_retention_schedules')->insertGetId([
            'employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId,
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 6,
            'payroll_coverage_type' => 'weekly', 'deduction_method' => 'percentage', 'scheduled_amount' => null,
            'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $weeklyFilters = [
            'month' => 9, 'year' => 2026, 'cutoff' => 3, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'weekly',
            'base_date_from' => '2026-09-15', 'base_date_to' => '2026-09-21',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($weeklyFilters);

        self::assertSame(0.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 9)->where('lyr', 2026)->where('payprd', 3)->where('paytype', 6)
            ->where('payid', $retentionDeductionId)->sum('eeamt'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('id', $scheduleId)->value('status'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_retention_schedule_id', $scheduleId)->where('transaction_type', 'payroll_deduction')->count());

        $this->releasePayroll($weeklyFilters);
        self::assertGreaterThan(0.0, (float) DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->value('remaining_amount'));
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_retention_schedule_id', $scheduleId)->where('transaction_type', 'payroll_deduction')->count());
    }

    public function test_unselected_week_does_not_create_retention_due_row_or_deferred_artifact(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 1000, 'sghalf' => 500, 'dayamt' => 50]);
        $retentionDeductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');

        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => 'ATD-WEEKLY-UNSELECTED', 'employee_id' => $this->filer->id,
            'request_origin' => 'admin_created', 'retention_type' => 'mandatory',
            'deduction_amount' => 200, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'weekly',
            'payroll_coverage_type' => 'weekly', 'total_amount' => 200,
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 4,
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 4,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $this->filer->id, 'retention_request_id' => $requestId,
            'deduction_amount' => 200, 'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'weekly',
            'payroll_coverage_type' => 'weekly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 9, 'start_pay_period' => 4,
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 4,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        DB::table('employee_retention_period_selections')->insert([
            'employee_retention_request_id' => $requestId, 'employee_retention_setting_id' => $settingId,
            'payroll_coverage_type' => 'weekly', 'payroll_period' => 4,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $scheduleId = DB::table('employee_retention_schedules')->insertGetId([
            'employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId,
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 4,
            'payroll_coverage_type' => 'weekly', 'deduction_method' => 'fixed_amount', 'scheduled_amount' => 200,
            'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 9, 'year' => 2026, 'cutoff' => 3, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'weekly',
        ]);

        self::assertSame(0.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 9)->where('lyr', 2026)->where('payprd', 3)->where('paytype', 6)
            ->where('payid', $retentionDeductionId)->sum('eeamt'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('id', $scheduleId)->value('status'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_retention_schedule_id', $scheduleId)->count());
    }

    public function test_protected_draft_regeneration_replaces_custom_low_pay_decisions_before_high_pay_cutoff_run(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 617.48, 'sghalf' => 308.74, 'dayamt' => 308.74]);
        $ids = $this->seedProtectedDeductionScenario(500, 500, 'ATD-PROTECTED-COVERAGE-REGEN');

        DB::table('employee_retention_requests')->update([
            'start_year' => 2026, 'start_month' => 10, 'start_pay_period' => 1,
            'end_year' => 2026, 'end_month' => 10, 'end_pay_period' => 1,
        ]);
        DB::table('employee_retention_settings')->update([
            'start_year' => 2026, 'start_month' => 10, 'start_pay_period' => 1,
            'end_year' => 2026, 'end_month' => 10, 'end_pay_period' => 1,
        ]);
        DB::table('employee_retention_schedules')->update([
            'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 1,
        ]);
        DB::table('employee_account_charge_schedules')->update([
            'payroll_year' => 2026, 'payroll_month' => 10, 'payroll_period' => 1,
        ]);

        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $custom = [
            'month' => 10, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'custom', 'base_date_from' => '2026-10-05', 'base_date_to' => '2026-10-05',
        ];
        $service->generate($custom);

        self::assertSame(308.74, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 10)->where('payprd', 1)->where('payroll_coverage_type', 'custom')
            ->whereIn('paytype', [1, 2, 3])->sum('eeamt'));
        self::assertSame(0.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 10)->where('payprd', 1)->where('payroll_coverage_type', 'custom')
            ->whereIn('paytype', [5, 6])->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());

        DB::table('salarygrade')->update(['sgamount' => 2117.48, 'sghalf' => 1058.74, 'dayamt' => 308.74]);
        $service->generate([
            'month' => 10, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);

        $current = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 10)->where('payprd', 1)->where('payroll_coverage_type', 'cutoff');
        $gross = (float) (clone $current)->whereIn('paytype', [1, 2, 3])->sum('eeamt');
        $deductions = (float) (clone $current)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt');

        self::assertSame(1058.74, $gross);
        self::assertSame(500.0, (float) (clone $current)->where('paytype', 5)->where('payid', $ids['cash_deduction_id'])->sum('eeamt'));
        self::assertSame(0.0, (float) (clone $current)->where('paytype', 6)->where('payid', $ids['retention_deduction_id'])->sum('eeamt'));
        self::assertSame(558.74, round($gross - $deductions, 2));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'cash_advance')->where('status', 'open')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        self::assertSame(0.0, (float) DB::table('employee_account_charges')->where('id', $ids['charge_id'])->value('paid_amount'));
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $ids['charge_id'])->value('remaining_balance'));
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $ids['charge_id'])->where('status', 'posted')->count());
    }

    public function test_percentage_retention_arrear_is_frozen_then_combined_with_the_next_actual_gross(): void
    {
        DB::table('salarygrade')->update(['sgamount' => 1000, 'sghalf' => 500, 'dayamt' => 50]);
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        $deductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');
        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => 'ATD-PROTECTED-PERCENTAGE', 'employee_id' => $this->filer->id,
            'request_origin' => 'admin_created', 'retention_type' => 'mandatory', 'deduction_method' => 'percentage',
            'deduction_percentage' => 5, 'deduction_frequency' => 'semi_monthly', 'start_year' => 2026,
            'start_month' => 8, 'start_pay_period' => 2, 'end_year' => 2026, 'end_month' => 9,
            'end_pay_period' => 1, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $this->filer->id, 'retention_request_id' => $requestId, 'deduction_method' => 'percentage',
            'deduction_percentage' => 5, 'deduction_frequency' => 'semi_monthly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2, 'end_year' => 2026,
            'end_month' => 9, 'end_pay_period' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        DB::table('employee_retention_schedules')->insert([
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId, 'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 2, 'deduction_method' => 'percentage', 'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
            ['employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId, 'installment_sequence' => 2, 'payroll_year' => 2026, 'payroll_month' => 9, 'payroll_period' => 1, 'deduction_method' => 'percentage', 'deducted_amount' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()],
        ]);

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        $this->releasePayroll(['month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff']);
        self::assertSame(25.0, (float) DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->value('remaining_amount'));

        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        $nextFilters = [
            'month' => 9, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($nextFilters);
        self::assertSame(75.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 9)->where('lyr', 2026)->where('payprd', 1)->where('paytype', 6)->where('payid', $deductionId)->sum('eeamt'));
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
        $this->releasePayroll($nextFilters);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('status', 'open')->count());
    }

    public function test_phase_four_posts_government_loan_before_cash_advance_and_defers_retention_at_the_floor(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 3500, 'sghalf' => 1750, 'dayamt' => 175]);
        $protected = $this->seedProtectedDeductionScenario(500, 500, 'PHASE4-PRIORITY-B');
        DB::table('employee_account_charges')->where('id', $protected['charge_id'])->update([
            'original_amount' => 750, 'approved_amount' => 750, 'remaining_balance' => 750,
        ]);
        DB::table('cash_advance_additional_deduction_requests')->insert([
            'employee_account_charge_id' => $protected['charge_id'], 'employee_id' => $this->filer->id,
            'requested_amount' => 250, 'approved_amount' => 250,
            'requested_effective_date' => '2026-08-31', 'approved_effective_date' => '2026-08-31',
            'authorization_confirmed' => true, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $loan = $this->seedActiveGovernmentLoan('PHASE4-SSS-PRIORITY', 500, [
            [2026, 8, 2, 500],
        ]);

        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);

        $period = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2);
        $gross = (float) (clone $period)->whereIn('paytype', [1, 2, 3])->sum('eeamt');
        $deductions = (float) (clone $period)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt');

        self::assertSame(1750.0, $gross);
        self::assertSame(500.0, (float) (clone $period)->where('government_loan_id', $loan['loan_id'])->sum('eeamt'));
        self::assertSame(750.0, (float) (clone $period)->where('paytype', 5)->where('payid', $protected['cash_deduction_id'])->sum('eeamt'));
        self::assertSame(0.0, (float) (clone $period)->where('paytype', 6)->where('payid', $protected['retention_deduction_id'])->sum('eeamt'));
        self::assertSame(500.0, round($gross - $deductions, 2));
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('government_loan_id', $loan['loan_id'])->value('status'));

        $this->releasePayroll($filters);
        self::assertSame(500.0, (float) DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->sum('amount'));
        self::assertNotNull((clone $period)->where('government_loan_id', $loan['loan_id'])->value('government_loan_transaction_id'));
        self::assertSame(500.0, (float) DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->where('status', 'open')->value('remaining_amount'));

        $detail = app(\App\Services\GovernmentLoanQueryService::class)
            ->payload(\App\Models\GovernmentLoan::query()->findOrFail($loan['loan_id']), true);
        self::assertSame(500.0, $detail['amount_paid']);
        self::assertSame(0.0, $detail['outstanding_balance']);
        self::assertSame('Deducted', $detail['schedules'][0]['status_display']);

        $sheetController = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class);
        $sheetMethod = new \ReflectionMethod($sheetController, 'buildPayload');
        $sheet = $sheetMethod->invoke($sheetController, $filters + ['branch_id' => null, 'department_id' => null], false);
        self::assertContains('Government Loan', collect($sheet['columns'])->pluck('label')->all());
        self::assertStringContainsString('Government Loan', view('pages.transaction.payroll.payroll_sheet_print', $sheet)->render());
    }

    public function test_protected_payroll_drafts_are_provisional_and_release_finalizes_all_domains_atomically_once(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel', 'salary_basis' => 'Fixed']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'PROVISIONAL-THREE-DOMAINS');
        $loan = $this->seedActiveGovernmentLoan('PROVISIONAL-LOAN', 700, [[2026, 8, 2, 700]]);
        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $wrongRange = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
            'base_date_from' => '2026-08-01', 'base_date_to' => '2026-08-15',
        ];
        $correctRange = $wrongRange + [];
        $correctRange['base_date_from'] = '2026-08-16';
        $correctRange['base_date_to'] = '2026-08-31';

        $service->generate($wrongRange);
        $service->generate($correctRange);
        $service->generate($correctRange);

        $period = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2);
        self::assertSame(200.0, (float) (clone $period)->where('retention_source_type', 'payroll_deduction')->sum('eeamt'));
        self::assertSame(500.0, (float) (clone $period)->where('employee_account_charge_id', $protected['charge_id'])->sum('eeamt'));
        self::assertSame(700.0, (float) (clone $period)->where('government_loan_id', $loan['loan_id'])->sum('eeamt'));
        self::assertSame(1, (clone $period)->where('payrel', 0)->distinct()->count('emid'));
        self::assertSame(0, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('status'));
        self::assertSame('pending', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $protected['charge_id'])->value('status'));
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('government_loan_id', $loan['loan_id'])->value('status'));
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));

        $releaseFilters = $correctRange + ['branch_id' => null, 'department_id' => null];
        $makeReleaseRequest = function () use ($releaseFilters) {
            $request = Request::create('/transaction/payroll-sheet/release', 'POST', $releaseFilters + [
                'employee_id' => $this->filer->id,
            ]);
            $request->setUserResolver(fn () => $this->backOfficeAccount);
            return $request;
        };

        DB::unprepared("CREATE TRIGGER protected_payroll_fail_gl_finalize BEFORE INSERT ON government_loan_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulated finalization failure'");
        try {
            $failedResponse = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class)->release($makeReleaseRequest());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS protected_payroll_fail_gl_finalize');
        }
        self::assertSame(409, $failedResponse->getStatusCode());
        self::assertSame(0, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('status'));
        self::assertSame('pending', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $protected['charge_id'])->value('status'));
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('government_loan_id', $loan['loan_id'])->value('status'));
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 1)->count());

        $controller = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class);
        $released = $controller->release($makeReleaseRequest());
        self::assertSame(200, $released->getStatusCode());
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        $retentionScheduleId = (int) DB::table('employee_retention_schedules')
            ->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('id');
        self::assertNotNull(DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('employee_retention_schedule_id', $retentionScheduleId)->value('employee_retention_transaction_id'));
        self::assertNotNull(DB::table('payrelease')->where('emid', $this->filer->id)->where('government_loan_id', $loan['loan_id'])->value('government_loan_transaction_id'));
        self::assertSame('deducted', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('status'));
        self::assertSame('deducted', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $protected['charge_id'])->value('status'));
        self::assertSame('deducted', DB::table('government_loan_schedules')->where('government_loan_id', $loan['loan_id'])->value('status'));
        self::assertSame(0.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));

        $retry = $controller->release($makeReleaseRequest());
        self::assertSame(200, $retry->getStatusCode());
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertGreaterThan(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('payrel', 1)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('onhold', 0)->count());
        try {
            $service->generate($correctRange);
            self::fail('Generation after protected payroll release should have been rejected.');
        } catch (\App\Exceptions\ReleasedPayrollLockedException) {
            self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
            self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
            self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        }

        $unreleaseRequest = Request::create('/transaction/payroll-sheet/unrelease-all', 'POST', $releaseFilters);
        $unreleaseRequest->setUserResolver(fn () => $this->backOfficeAccount);
        $unreleased = $controller->unreleaseAll($unreleaseRequest);
        $unreleasePayload = $unreleased->getData(true);
        self::assertTrue((bool) $unreleasePayload['status'], json_encode($unreleasePayload));
        self::assertSame('unreleased', $unreleasePayload['employees'][0]['status']);
        self::assertGreaterThan(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 0)->count());
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'reversal')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'reversed')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'reversal')->count());
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
    }

    public function test_general_charge_uses_full_payroll_generation_and_release_lifecycle(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);

        $deductionId = $this->createGeneralChargeAuthorizationSchema();
        $authorization = app(\App\Services\GeneralChargeAuthorizationService::class);
        $request = $authorization->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic payroll lifecycle charge',
            'total_amount' => '500.00',
            'number_of_installments' => 1,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-08', 'start_cutoff' => 2,
        ], (int) $this->backOfficeAccount->id);

        $wrongRange = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
            'base_date_from' => '2026-08-01', 'base_date_to' => '2026-08-15',
        ];
        $payroll = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);

        $payroll->generate($wrongRange);
        self::assertSame(0, DB::table('employee_account_charges')->where('source_type', 'general_charge')->count());
        self::assertSame(0, DB::table('payrelease')->where('charge_source_type', 'general_charge')->count());

        $this->approveGeneralCharge($request);
        $request = $authorization->authorize(
            (int) $request->id,
            (int) $this->filer->id,
            (int) $this->filerAccount->id,
            '192.0.2.90',
            'Synthetic full payroll integration test/1.0',
        );
        $charge = $request->accountCharge;
        $schedule = $charge->schedules->sole();
        self::assertSame(500.0, (float) $charge->remaining_balance);

        $payroll->generate($wrongRange);
        $wrongDraftRows = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->where('employee_account_charge_id', $charge->id)->get();
        self::assertCount(1, $wrongDraftRows);
        self::assertSame(500.0, (float) $wrongDraftRows->sum('eeamt'));
        self::assertSame('2026-08-01', (string) $wrongDraftRows->first()->payroll_coverage_from);
        self::assertNotNull($wrongDraftRows->first()->protected_deduction_snapshot);
        self::assertSame(500.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(\App\Models\EmployeeAccountChargeSchedule::STATUS_PENDING, $schedule->fresh()->status);
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());

        $correctRange = $wrongRange;
        $correctRange['base_date_from'] = '2026-08-16';
        $correctRange['base_date_to'] = '2026-08-31';
        $payroll->generate($correctRange);
        $payroll->generate($correctRange);
        $correctDraftRows = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->where('employee_account_charge_id', $charge->id)->get();
        self::assertCount(1, $correctDraftRows);
        self::assertSame(500.0, (float) $correctDraftRows->sum('eeamt'));
        self::assertSame('2026-08-16', (string) $correctDraftRows->first()->payroll_coverage_from);
        self::assertSame(500.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(\App\Models\EmployeeAccountChargeSchedule::STATUS_PENDING, $schedule->fresh()->status);
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->count());
        self::assertSame(1, DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)->where('payrel', 0)->distinct()->count('emid'));

        $releaseFilters = $correctRange + ['branch_id' => null, 'department_id' => null];
        $releaseRequest = Request::create('/transaction/payroll-sheet/release', 'POST', $releaseFilters + ['employee_id' => $this->filer->id]);
        $releaseRequest->setUserResolver(fn () => $this->backOfficeAccount);
        Auth::login($this->backOfficeAccount);
        $controller = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class);
        self::assertSame(200, $controller->release($releaseRequest)->getStatusCode());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        self::assertSame(500.0, (float) $charge->fresh()->paid_amount);
        self::assertSame(0.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(\App\Models\EmployeeAccountChargeSchedule::STATUS_DEDUCTED, $schedule->fresh()->status);
        self::assertSame(\App\Models\EmployeeChargeAuthorizationRequest::STATUS_COMPLETED, $request->fresh()->status);

        $retryRequest = Request::create('/transaction/payroll-sheet/release', 'POST', $releaseFilters + ['employee_id' => $this->filer->id]);
        $retryRequest->setUserResolver(fn () => $this->backOfficeAccount);
        self::assertSame(200, $controller->release($retryRequest)->getStatusCode());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('event', 'charge_completed')->count());

        try {
            $payroll->generate(array_replace($wrongRange, ['base_date_from' => '2026-08-05', 'base_date_to' => '2026-08-20']));
            self::fail('A released canonical payroll scope must not be generated again under a different range.');
        } catch (\App\Exceptions\ReleasedPayrollLockedException) {
            self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        }
        self::assertSame($deductionId, (int) $charge->fresh()->deduction_id);

        $multiRequest = $authorization->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic four-installment payroll lifecycle charge',
            'total_amount' => '1000.00',
            'number_of_installments' => 4,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-09', 'start_cutoff' => 1,
        ], (int) $this->backOfficeAccount->id);
        $this->approveGeneralCharge($multiRequest);
        $multiRequest = $authorization->authorize(
            (int) $multiRequest->id,
            (int) $this->filer->id,
            (int) $this->filerAccount->id,
            '192.0.2.91',
            'Synthetic four-installment test/1.0',
        );
        $multiCharge = $multiRequest->accountCharge;
        self::assertNotNull($multiCharge);
        self::assertSame(4, $multiCharge->schedules->count());
        self::assertSame([250.0, 250.0, 250.0, 250.0], $multiCharge->schedules->pluck('scheduled_amount')->map(fn ($amount): float => (float) $amount)->all());
        $reportUser = $this->generalChargeBackOfficeUser('payroll-report', ['transaction employee account charges view']);
        $reportRows = function () use ($reportUser): \Illuminate\Support\Collection {
            Auth::login($reportUser);
            return collect($this->getJson(route('report.account_charges.list'))->assertOk()->json('data'));
        };
        $unpaidReport = $reportRows()->firstWhere('id', (int) $multiRequest->id);
        self::assertSame(0.0, (float) $unpaidReport['paid_amount']);
        self::assertSame(1000.0, (float) $unpaidReport['remaining_balance']);

        $installments = [
            [9, 1, '2026-09-01', '2026-09-15', 250.0, 750.0],
            [9, 2, '2026-09-16', '2026-09-30', 250.0, 500.0],
            [10, 1, '2026-10-01', '2026-10-15', 250.0, 250.0],
            [10, 2, '2026-10-16', '2026-10-31', 250.0, 0.0],
        ];
        $paid = 0.0;
        foreach ($installments as $index => [$month, $cutoff, $from, $to, $expectedDue, $expectedRemaining]) {
            $periodFilters = [
                'month' => $month, 'year' => 2026, 'cutoff' => $cutoff,
                'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
                'base_date_from' => $from, 'base_date_to' => $to,
            ];
            $payroll->generate($periodFilters + ['employee_id' => $this->filer->id]);
            $draftRows = DB::table('payrelease')->where('emid', $this->filer->id)
                ->where('lyr', 2026)->where('lmnth', $month)->where('payprd', $cutoff)
                ->where('employee_account_charge_id', $multiCharge->id)->get();
            self::assertCount(1, $draftRows);
            self::assertSame($expectedDue, (float) $draftRows->sum('eeamt'));
            self::assertSame($paid, (float) $multiCharge->fresh()->paid_amount);
            self::assertSame(1000.0 - $paid, (float) $multiCharge->fresh()->remaining_balance);
            self::assertSame(\App\Models\EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED, $multiRequest->fresh()->status);
            self::assertSame($index, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $multiCharge->id)->where('status', 'posted')->count());
            $beforeReleaseReport = $reportRows()->firstWhere('id', (int) $multiRequest->id);
            self::assertSame($paid, (float) $beforeReleaseReport['paid_amount']);
            self::assertSame(1000.0 - $paid, (float) $beforeReleaseReport['remaining_balance']);

            $released = $this->releasePayroll($periodFilters);
            self::assertSame(200, $released->getStatusCode(), $released->getContent());
            $paid += $expectedDue;
            self::assertSame($paid, (float) $multiCharge->fresh()->paid_amount);
            self::assertSame($expectedRemaining, (float) $multiCharge->fresh()->remaining_balance);
            self::assertSame(
                $index === 3 ? \App\Models\EmployeeChargeAuthorizationRequest::STATUS_COMPLETED : \App\Models\EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
                $multiRequest->fresh()->status,
            );
            self::assertSame($index === 3 ? \App\Models\EmployeeAccountCharge::STATUS_FULLY_PAID : \App\Models\EmployeeAccountCharge::STATUS_ONGOING, $multiCharge->fresh()->status);
            self::assertSame($index + 1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $multiCharge->id)->where('status', 'posted')->count());
            $afterReleaseReport = $reportRows()->firstWhere('id', (int) $multiRequest->id);
            self::assertSame($paid, (float) $afterReleaseReport['paid_amount']);
            self::assertSame($expectedRemaining, (float) $afterReleaseReport['remaining_balance']);
            self::assertSame($index === 3 ? 'fully_paid' : 'ongoing', $afterReleaseReport['financial_status']);

            if ($index === 1 || $index === 3) {
                $retry = $this->releasePayroll($periodFilters);
                self::assertSame(200, $retry->getStatusCode(), $retry->getContent());
                self::assertSame($index + 1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $multiCharge->id)->where('status', 'posted')->count());
                self::assertSame($paid, (float) $multiCharge->fresh()->paid_amount);
            }
        }
        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('request_id', $multiRequest->id)->where('event', 'charge_completed')->count());
        self::assertSame(1000.0, (float) $multiCharge->fresh()->paid_amount);
        self::assertSame(0.0, (float) $multiCharge->fresh()->remaining_balance);
        Auth::login($reportUser);
        $completedPrint = $this->get(route('report.account_charges.print', ['id' => $multiRequest->id]))->assertOk();
        $completedPrint->assertSee('Account Charge — Property Damage');
        $completedPrint->assertSee('Purpose:');
        $completedPrint->assertDontSee('Current Request Status:');
        $completedPrint->assertSee('AUTHORIZATION TO DEDUCT (ATD)');
        $completedPrint->assertDontSee(\App\Models\EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT);
    }

    public function test_general_charge_weekly_schedule_is_provisional_then_finalized_per_payroll_period(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 40000, 'sghalf' => 20000, 'dayamt' => 1000]);
        $deductionId = $this->createGeneralChargeAuthorizationSchema();
        $authorization = app(\App\Services\GeneralChargeAuthorizationService::class);

        $request = $authorization->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic weekly General Charge payroll lifecycle',
            'total_amount' => '300.00',
            'number_of_installments' => 3,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY,
            'start_period' => '2026-09',
            'start_week' => 3,
        ], (int) $this->backOfficeAccount->id);
        $this->approveGeneralCharge($request);
        $request = $authorization->authorize(
            (int) $request->id,
            (int) $this->filer->id,
            (int) $this->filerAccount->id,
            '192.0.2.92',
            'Synthetic weekly payroll integration test/1.0',
        );

        $charge = $request->accountCharge;
        self::assertNotNull($charge);
        self::assertSame([6, 7, 8], $charge->schedules->pluck('payroll_period')->map(fn ($period): int => (int) $period)->all());
        self::assertSame(['2026-09-21', '2026-09-28', '2026-09-30'], $charge->schedules->pluck('due_date')->map(fn ($date): string => $date?->format('Y-m-d') ?? '')->all());
        self::assertSame([100.0, 100.0, 100.0], $charge->schedules->pluck('scheduled_amount')->map(fn ($amount): float => (float) $amount)->all());

        $payroll = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $installments = [
            [3, '2026-09-15', '2026-09-21', 200.0],
            [4, '2026-09-22', '2026-09-28', 100.0],
            [5, '2026-09-29', '2026-09-30', 0.0],
        ];
        foreach ($installments as $index => [$week, $from, $to, $remainingAfter]) {
            $filters = [
                'month' => 9,
                'year' => 2026,
                'cutoff' => $week,
                'employee_id' => $this->filer->id,
                'on_hold' => 0,
                'payroll_coverage_type' => 'weekly',
                'base_date_from' => $from,
                'base_date_to' => $to,
            ];

            $payroll->generate($filters);
            $draftRows = DB::table('payrelease')->where('emid', $this->filer->id)
                ->where('lyr', 2026)->where('lmnth', 9)->where('payprd', $week)
                ->where('employee_account_charge_id', $charge->id)->get();
            self::assertCount(1, $draftRows, sprintf('Expected one weekly General Charge draft row for week %d (canonical schedule period %d).', $week, $week + 3));
            self::assertSame(100.0, (float) $draftRows->sum('eeamt'));
            self::assertSame('weekly', (string) $draftRows->first()->payroll_coverage_type);
            self::assertSame(0.0 + (100.0 * $index), (float) $charge->fresh()->paid_amount);
            self::assertSame(300.0 - (100.0 * $index), (float) $charge->fresh()->remaining_balance);
            self::assertSame(\App\Models\EmployeeAccountChargeSchedule::STATUS_PENDING, $charge->schedules[$index]->fresh()->status);
            self::assertSame($index, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
            self::assertSame(\App\Models\EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED, $request->fresh()->status);

            $released = $this->releasePayroll($filters);
            self::assertSame(200, $released->getStatusCode(), $released->getContent());
            self::assertSame(100.0 * ($index + 1), (float) $charge->fresh()->paid_amount);
            self::assertSame($remainingAfter, (float) $charge->fresh()->remaining_balance);
            self::assertSame(\App\Models\EmployeeAccountChargeSchedule::STATUS_DEDUCTED, $charge->schedules[$index]->fresh()->status);
            self::assertSame(
                $index === 2 ? \App\Models\EmployeeChargeAuthorizationRequest::STATUS_COMPLETED : \App\Models\EmployeeChargeAuthorizationRequest::STATUS_AUTHORIZED,
                $request->fresh()->status,
            );

            if ($index === 1 || $index === 2) {
                $retry = $this->releasePayroll($filters);
                self::assertSame(200, $retry->getStatusCode(), $retry->getContent());
                self::assertSame($index + 1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
                self::assertSame(100.0 * ($index + 1), (float) $charge->fresh()->paid_amount);
            }
        }

        self::assertSame(1, DB::table('employee_charge_authorization_histories')->where('request_id', $request->id)->where('event', 'charge_completed')->count());
        self::assertSame(1, DB::table('employee_account_charges')->where('source_type', \App\Models\EmployeeAccountCharge::SOURCE_GENERAL_CHARGE)->where('source_id', $request->id)->count());
        self::assertSame($deductionId, (int) $charge->fresh()->deduction_id);
    }

    public function test_general_charge_and_retention_share_employee_inbox_without_cross_owner_access(): void
    {
        $this->createGeneralChargeAuthorizationSchema();
        $retentionResponse = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)
            ->store($this->retentionBackOfficeRequest((int) $this->filer->id, (int) $this->head->id));
        self::assertSame(200, $retentionResponse->getStatusCode());
        $retention = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();

        $general = app(\App\Services\GeneralChargeAuthorizationService::class)->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic shared inbox request',
            'total_amount' => '125.00',
            'number_of_installments' => 1,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-09', 'start_cutoff' => 1,
        ], (int) $this->backOfficeAccount->id);

        $this->withoutMiddleware(\App\Http\Middleware\EnsureEmployeeAccountIsActive::class);
        Auth::login($this->filerAccount);
        $generalList = $this->getJson(route('employee_page.general_charge_authorizations.list'))->assertOk()->json('data');
        self::assertCount(0, $generalList, 'General Charge is not employee-actionable before Department Approval.');
        self::assertSame(0, app(\App\Services\Employee\OtherNotificationService::class)->state($this->filerAccount)['categories']['atd_authorization']['unread_count']);
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingAtdAuthorizationCount(
            \App\Models\UserManagement\UserModel::query()->where('employee_id', $this->head->id)->where('account_context', \App\Models\UserManagement\UserModel::CONTEXT_EMPLOYEE)->firstOrFail()
        ));

        $retentionList = $this->getJson(route('employee_page.retention_approvals.list'))->assertOk()->json('data');
        self::assertCount(0, $retentionList, 'Retention remains gated until OM/DH approval.');
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingAtdAuthorizationCount($this->filerAccount), 'Opening the combined Authorization to Deduct page marks its visible General Charge item read.');

        $otherAccount = \App\Models\UserManagement\UserModel::query()
            ->where('employee_id', $this->head->id)->where('account_context', \App\Models\UserManagement\UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($otherAccount);
        $this->getJson(route('employee_page.general_charge_authorizations.list'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(route('employee_page.general_charge_authorizations.show', ['id' => $general->id]))->assertNotFound();
        $this->get(route('employee_page.general_charge_authorizations.print', ['id' => $general->id]))->assertNotFound();
        $this->postJson(route('employee_page.general_charge_authorizations.authorize', ['id' => $general->id]), ['approval_confirmed' => '1'])->assertNotFound();
        $this->postJson(route('employee_page.general_charge_authorizations.decline', ['id' => $general->id]), ['reason' => 'Cross-owner attempt'])->assertNotFound();
        self::assertSame(\App\Models\EmployeeChargeAuthorizationRequest::STATUS_PENDING_DEPARTMENT, $general->fresh()->status);

        $managerAccount = \App\Models\UserManagement\UserModel::query()
            ->where('employee_id', $this->head->id)->where('account_context', \App\Models\UserManagement\UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($managerAccount);
        $managerQueue = $this->getJson(route('employee_page.approval.retention_requests.list'))->assertOk()->json('data');
        self::assertCount(1, $managerQueue);
        self::assertSame($retention->id, $managerQueue[0]['id']);
        self::assertFalse(collect($managerQueue)->contains(fn (array $row): bool => ($row['source_type'] ?? null) === 'general_charge'));
        $generalApproverQueue = $this->getJson(route('employee_page.approval.account_charge_requests.list'))->assertOk()->json('data');
        self::assertCount(1, $generalApproverQueue);
        self::assertSame($general->id, $generalApproverQueue[0]['id']);
        self::assertSame('pending_department_approval', $generalApproverQueue[0]['workflow_stage']);
        $this->postJson(route('employee_page.approval.account_charge_requests.approve', ['id' => $general->id]), ['remarks' => 'Reviewed.'])->assertOk();
        self::assertSame('approved', $general->fresh()->department_approval_status);
        app(\App\Services\OperationsManagerRetentionApprovalService::class)->approve($retention->fresh(), $this->head, (int) $managerAccount->id);

        Auth::login($this->filerAccount);
        DB::table('backoffice_notification_reads')->where('user_id', $this->filerAccount->id)
            ->where('notification_key', 'employee_approval_atd_authorization')->delete();
        self::assertSame(2, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingAtdAuthorizationCount($this->filerAccount));
        self::assertSame(2, app(\App\Services\Employee\OtherNotificationService::class)->state($this->filerAccount)['categories']['atd_authorization']['unread_count']);
        \App\Models\BackOfficeNotificationRead::query()->updateOrCreate(
            ['user_id' => (int) $this->filerAccount->id, 'notification_key' => 'employee_approval_atd_authorization'],
            ['read_item_keys' => ['employee_approval_atd_authorization:general_charge:'.(string) $general->id], 'read_at' => now()],
        );
        self::assertSame(1, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingAtdAuthorizationCount($this->filerAccount), 'Reading the General Charge item leaves the separate Retention item unread.');
        DB::table('backoffice_notification_reads')->where('user_id', $this->filerAccount->id)
            ->where('notification_key', 'employee_approval_atd_authorization')->delete();
        $retentionList = $this->getJson(route('employee_page.retention_approvals.list'))->assertOk()->json('data');
        self::assertCount(1, $retentionList);
        self::assertSame($retention->id, $retentionList[0]['id']);
        self::assertSame($retention->reference_no, $retentionList[0]['reference_no']);
        self::assertSame('100.00', $retentionList[0]['deduction_display']);
        self::assertSame('pending', $retentionList[0]['status']);
        self::assertTrue($retentionList[0]['can_approve']);
        $generalAfterRetentionStage = $this->getJson(route('employee_page.general_charge_authorizations.list'))->assertOk()->json('data');
        self::assertCount(1, $generalAfterRetentionStage);
        self::assertSame('Account Charge — Property Damage', $generalAfterRetentionStage[0]['source_label']);
        self::assertSame($general->reference_no, $generalAfterRetentionStage[0]['reference_no']);
        self::assertSame('pending_employee_authorization', $generalAfterRetentionStage[0]['status']);
        self::assertTrue($generalAfterRetentionStage[0]['can_approve']);

        Auth::login($this->filerAccount);
        $this->postJson(route('employee_page.general_charge_authorizations.authorize', ['id' => $general->id]), ['approval_confirmed' => '1'])->assertOk();
        self::assertSame('authorized', $general->fresh()->status);
        self::assertSame('pending', $retention->fresh()->status);
        self::assertSame(1, DB::table('employee_account_charges')->where('source_type', 'general_charge')->where('source_id', $general->id)->count());
        $retentionStillActionable = $this->getJson(route('employee_page.retention_approvals.list'))->assertOk()->json('data');
        self::assertCount(1, $retentionStillActionable);
        self::assertTrue($retentionStillActionable[0]['can_approve']);
        $generalAfterDecision = $this->getJson(route('employee_page.general_charge_authorizations.list'))->assertOk()->json('data');
        self::assertSame('authorized', $generalAfterDecision[0]['status']);
        self::assertFalse($generalAfterDecision[0]['can_approve']);

        $this->postJson(route('employee_page.retention_approvals.approve', ['id' => $retention->id]), [
            'purpose' => 'Existing Retention authorization path', 'approval_confirmed' => '1',
        ])->assertOk();
        self::assertSame('approved', $retention->fresh()->status);
        self::assertSame('authorized', $general->fresh()->status);
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingAtdAuthorizationCount($this->filerAccount));
    }

    public function test_general_charge_uses_department_approver_backup_reassignment_and_audits_the_snapshot_change(): void
    {
        $this->createGeneralChargeAuthorizationSchema();
        $request = $this->fileGeneralChargeRequest(['description' => 'Backup approver reassignment test'], (int) $this->backOfficeAccount->id);
        $queue = app(\App\Services\Approval\DepartmentApproverReassignmentService::class)->pendingRequests();
        self::assertTrue($queue->contains(fn (array $row): bool => $row['workflow_type'] === 'general_charge' && $row['request_id'] === (int) $request->id));

        $reassignment = app(\App\Services\Approval\DepartmentApproverReassignmentService::class)->reassign(
            'general_charge', (int) $request->id, (int) $this->head->id, 'Primary approver unavailable.', (int) $this->backOfficeAccount->id,
        );
        $request->refresh();
        self::assertSame((int) $this->head->id, (int) $reassignment->previous_approver_employee_id);
        self::assertSame((int) $this->substitute->id, (int) $reassignment->new_approver_employee_id);
        self::assertSame((int) $this->substitute->id, (int) $request->department_approver_employee_id);
        self::assertSame($this->substitute->full_name, $request->department_approver_snapshot['name']);
        $history = DB::table('employee_charge_authorization_histories')->where('request_id', $request->id)->where('event', 'department_approver_reassigned')->first();
        self::assertNotNull($history);
        self::assertSame('Primary approver unavailable.', $history->remarks);
        self::assertSame((int) $this->head->id, (int) json_decode((string) $history->metadata, true)['previous_approver_employee_id']);

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($headAccount);
        $this->getJson(route('employee_page.approval.account_charge_requests.show', ['id' => $request->id]))->assertNotFound();
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($substituteAccount);
        $this->getJson(route('employee_page.approval.account_charge_requests.show', ['id' => $request->id]))->assertOk()
            ->assertJsonPath('data.department_approver', $this->substitute->full_name);
    }

    public function test_general_charge_backoffice_permissions_are_independent_and_print_states_are_truthful(): void
    {
        $this->createGeneralChargeAuthorizationSchema();
        $fileUser = $this->generalChargeBackOfficeUser('file', ['transaction general charge atd file']);
        $setupUser = $this->generalChargeBackOfficeUser('setup', ['transaction general charge setup manage']);
        $managementUser = $this->generalChargeBackOfficeUser('management-ui', [
            'transaction general charge atd file', 'transaction general charge setup manage',
        ]);
        $reportUser = $this->generalChargeBackOfficeUser('report', ['transaction employee account charges view']);
        $cancelUser = $this->generalChargeBackOfficeUser('cancel', ['transaction general charge atd cancel']);

        self::assertTrue(\Illuminate\Support\Facades\Route::has('report.account_charges.index'));
        self::assertFalse(\Illuminate\Support\Facades\Route::has('report.general_charge_atd.index'));
        self::assertFalse(\Illuminate\Support\Facades\Route::has('report.general_charge_atd.list'));
        $navigation = file_get_contents(resource_path('views/shared/ribbon-sub.blade.php'));
        self::assertStringNotContainsString('Authorization to Deduct Report', $navigation);
        self::assertStringNotContainsString('Account Charge Requests</span>', $navigation);
        self::assertStringContainsString('>Account Charges</span>', $navigation);

        Auth::login($managementUser);
        $managementPage = $this->get(route('transaction.account_charge.index'))->assertOk()->assertSee('Account Charge Management');
        $managementHtml = $managementPage->getContent();
        foreach (['gcOpenFileModal', 'gcOpenSetupModal', 'accountChargeFilingModal', 'accountChargeSetupModal', 'gcCategoryNew'] as $requiredId) {
            self::assertSame(1, substr_count($managementHtml, 'id="'.$requiredId.'"'), "Expected one rendered #{$requiredId} element.");
        }
        self::assertSame(1, substr_count($managementHtml, '<script src="/js/transaction/general_charge_atd_filing.js?v='), 'The Account Charge page must load one same-origin page script.');
        self::assertLessThan(strpos($managementHtml, 'js/transaction/general_charge_atd_filing.js?v='), strpos($managementHtml, 'assets/js/jquery-3.7.1.min.js'));
        self::assertLessThan(strpos($managementHtml, 'js/transaction/general_charge_atd_filing.js?v='), strpos($managementHtml, 'theme/js/select2.min.js'));
        self::assertStringContainsString('id="gcCategoryForm" method="post" action="'.route('transaction.account_charge.categories.store').'"', $managementHtml);
        $managementPage->assertSee('js/transaction/general_charge_atd_filing.js?v=', false)
            ->assertSee('File Account Charge')
            ->assertSee('Account Charge Setup')
            ->assertSee('data-bs-target="#accountChargeFilingModal"', false)
            ->assertSee('data-bs-target="#accountChargeSetupModal"', false)
            ->assertSee('name="employee_id"', false)
            ->assertSee('name="number_of_installments"', false)
            ->assertSee('name="frequency"', false)
            ->assertSee('name="auto_start_period"', false)
            ->assertSee('id="gcAutoStartPeriod"', false)
            ->assertSee('Regular Cut-off')
            ->assertSee('>Weekly<', false)
            ->assertSee('Schedule Preview')
            ->assertDontSee('Deduction Method')
            ->assertDontSee('15th-only');
        $managementJs = file_get_contents(public_path('js/transaction/general_charge_atd_filing.js'));
        self::assertStringContainsString("const filingModal = document.getElementById('accountChargeFilingModal')", $managementJs);
        self::assertStringContainsString("filingModal?.addEventListener('shown.bs.modal'", $managementJs);
        self::assertStringContainsString("const setupModal = document.getElementById('accountChargeSetupModal')", $managementJs);
        self::assertStringContainsString("setupModal?.addEventListener('shown.bs.modal'", $managementJs);
        self::assertStringContainsString('setupEmployeeSearch', $managementJs);
        self::assertStringContainsString('transport: function (params, success, failure)', $managementJs);
        self::assertStringContainsString('success(response);', $managementJs);
        self::assertStringContainsString('failure(xhr);', $managementJs);
        self::assertStringContainsString('resetCategoryForm', $managementJs);
        self::assertStringContainsString('window.bootstrap?.Modal', $managementJs);
        self::assertStringContainsString('Modal.getOrCreateInstance', $managementJs);
        self::assertStringNotContainsString(".modal('show')", $managementJs);
        self::assertStringContainsString('R.categories', $managementJs);
        self::assertStringContainsString('function initializeManagementTable()', $managementJs);
        self::assertStringContainsString('responsive: false', $managementJs);
        self::assertStringContainsString("const categoryForm = $('#gcCategoryForm')", $managementJs);
        self::assertStringContainsString("categoryForm.off('submit.gcAccountCharge').on('submit.gcAccountCharge'", $managementJs);
        self::assertStringContainsString('event.preventDefault();', $managementJs);

        Auth::login($fileUser);
        $this->get(route('transaction.account_charge.index'))->assertOk()->assertSee('Account Charge Management')->assertSee('File Account Charge')->assertDontSee('id="accountChargeSetupModal"');
        Storage::fake('local');
        $fileResponse = $this->post(route('transaction.account_charge.store'), [
            'employee_id' => $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Permission-isolated filing test',
            'total_amount' => '90.00',
            'number_of_installments' => 1,
            'frequency' => 'regular_cutoff', 'start_period' => '2026-09', 'start_cutoff' => 1,
            'supporting_document' => UploadedFile::fake()->create('account-charge.pdf', 20, 'application/pdf'),
        ])->assertCreated();
        $pending = (int) $fileResponse->json('data.id');
        self::assertSame('pending', \App\Models\EmployeeChargeAuthorizationRequest::query()->findOrFail($pending)->status);
        self::assertNull(\App\Models\EmployeeChargeAuthorizationRequest::query()->findOrFail($pending)->employee_account_charge_id);
        Auth::login($fileUser);
        $this->getJson(route('report.account_charges.list'))->assertForbidden();
        $this->postJson(route('transaction.account_charge.cancel', ['id' => $pending]), ['reason' => 'Not authorized'])->assertForbidden();
        $this->get(route('report.account_charges.print', ['id' => $pending]))->assertForbidden();

        Auth::login($reportUser);
        $this->get(route('report.account_charges.index'))->assertOk()->assertSee('Account Charges')->assertSee('General Account Charge');
        $this->getJson(route('report.account_charges.list'))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(route('report.account_charges.show', ['id' => $pending]))->assertOk()
            ->assertJsonPath('data.financial_status', 'not_activated')
            ->assertJsonPath('data.paid_amount', null)
            ->assertJsonPath('data.remaining_balance', null);
        $this->get(route('transaction.account_charge.index'))->assertForbidden();
        $this->postJson(route('transaction.account_charge.cancel', ['id' => $pending]), ['reason' => 'Not authorized'])->assertForbidden();
        $pendingPrint = $this->get(route('report.account_charges.print', ['id' => $pending]))->assertOk();
        $pendingPrint->assertSee('AUTHORIZATION TO DEDUCT');
        $pendingPrint->assertSee('Purpose:');
        $pendingPrint->assertDontSee('pending Department Approver review');
        $pendingPrint->assertDontSee('No employee authorization has been recorded.');
        $pendingPrint->assertDontSee(\App\Models\EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT);

        $service = app(\App\Services\GeneralChargeAuthorizationService::class);
        $pendingEmployee = $this->fileGeneralChargeRequest(['description' => 'Pending employee print-state test', 'total_amount' => '20.00'], (int) $fileUser->id);
        $this->approveGeneralCharge($pendingEmployee);
        $pendingEmployeePrint = $this->get(route('report.account_charges.print', ['id' => $pendingEmployee->id]))->assertOk();
        $pendingEmployeePrint->assertSee('Purpose:');
        $pendingEmployeePrint->assertDontSee('pending the employee decision');
        $pendingEmployeePrint->assertDontSee('No employee authorization has been recorded.');
        $pendingEmployeePrint->assertDontSee(\App\Models\EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT);

        $declined = $this->fileGeneralChargeRequest(['description' => 'Declined print-state test', 'total_amount' => '25.00'], (int) $fileUser->id);
        $this->approveGeneralCharge($declined);
        $service->decline((int) $declined->id, (int) $this->filer->id, (int) $this->filerAccount->id, 'I dispute this charge.', '192.0.2.50', 'print-test');
        $cancelled = $this->fileGeneralChargeRequest(['description' => 'Cancelled print-state test', 'total_amount' => '35.00'], (int) $fileUser->id);
        $service->cancel((int) $cancelled->id, (int) $fileUser->id, 'Filed in error.', '192.0.2.51', 'print-test');
        $rejected = $this->fileGeneralChargeRequest(['description' => 'Department rejected print-state test', 'total_amount' => '30.00'], (int) $fileUser->id);
        $approverAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $service->rejectDepartment((int) $rejected->id, (int) $this->head->id, (int) $approverAccount->id, 'The charge was not approved.', '192.0.2.53', 'print-test');
        $authorized = $this->fileGeneralChargeRequest(['description' => 'Authorized print-state test', 'total_amount' => '45.00', 'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_ACCOUNTABILITY], (int) $fileUser->id);
        $this->approveGeneralCharge($authorized);
        $service->authorize((int) $authorized->id, (int) $this->filer->id, (int) $this->filerAccount->id, '192.0.2.52', 'print-test', 'I reviewed the amount and terms.');

        Auth::login($reportUser);
        $this->seedProtectedDeductionScenario(200, 500, 'ACCOUNT-CHARGES-REPORT-SOURCE-CHECK');
        $financialRows = collect($this->getJson(route('report.account_charges.list'))->assertOk()->json('data'))->keyBy('id');
        self::assertCount(6, $financialRows, 'The Account Charges report returns only General Account Charge requests, not the Cash Advance ledger row.');
        self::assertFalse($financialRows->contains(fn (array $row): bool => ($row['source_type'] ?? null) === \App\Models\EmployeeAccountCharge::SOURCE_CASH_ADVANCE));
        self::assertTrue(\Illuminate\Support\Facades\Route::has('report.cash_advance.index'), 'Cash Advance remains available through its dedicated report.');
        foreach ([$pending, $pendingEmployee->id, $declined->id, $cancelled->id, $rejected->id] as $nonFinancialRequestId) {
            self::assertNull($financialRows[$nonFinancialRequestId]['paid_amount']);
            self::assertNull($financialRows[$nonFinancialRequestId]['remaining_balance']);
            self::assertSame('not_activated', $financialRows[$nonFinancialRequestId]['financial_status']);
        }
        $backOfficeNotifications = app(\App\Services\BackOfficeNotificationService::class)->state($reportUser);
        self::assertArrayNotHasKey('general_charge_atd', $backOfficeNotifications['categories']);

        Auth::login($cancelUser);
        $this->get(route('transaction.account_charge.index'))->assertOk()->assertDontSee('id="gcAccountChargeForm"')->assertDontSee('id="gcOpenFileModal"');
        $this->getJson(route('transaction.account_charge.management.list'))->assertOk();
        $this->postJson(route('transaction.account_charge.cancel', ['id' => $pending]), ['reason' => 'Cancelled by scoped permission'])->assertOk();
        $this->getJson(route('report.account_charges.list'))->assertForbidden();
        $this->get(route('report.account_charges.print', ['id' => $pending]))->assertForbidden();

        Auth::login($setupUser);
        $this->get(route('transaction.account_charge.index'))->assertOk()->assertSee('Account Charge Setup')->assertDontSee('id="accountChargeFilingModal"');
        $this->getJson(route('transaction.account_charge.categories.list'))->assertOk();
        $this->postJson(route('transaction.account_charge.store'), [])->assertForbidden();
        $this->getJson(route('report.account_charges.list'))->assertForbidden();
        $this->postJson(route('transaction.account_charge.cancel', ['id' => $declined->id]), ['reason' => 'Not authorized'])->assertForbidden();
        $categoryResponse = $this->postJson(route('transaction.account_charge.categories.store'), [
            'code' => 'modal_smoke_category', 'label' => 'Modal Smoke Category', 'sort_order' => 7, 'is_active' => true,
        ])->assertCreated();
        $categoryId = (int) $categoryResponse->json('data.id');
        self::assertGreaterThan(0, $categoryId);
        $this->putJson(route('transaction.account_charge.categories.update', ['id' => $categoryId]), [
            'code' => 'modal_smoke_category', 'label' => 'Updated Modal Smoke Category', 'sort_order' => 8, 'is_active' => true,
        ])->assertOk()->assertJsonPath('data.label', 'Updated Modal Smoke Category');
        $this->postJson(route('transaction.account_charge.categories.deactivate', ['id' => $categoryId]))
            ->assertOk()->assertJsonPath('message', 'Category deactivated. Historical Account Charge terms remain unchanged.');
        $categoryRows = $this->getJson(route('transaction.account_charge.categories.list'))->assertOk()->json('data');
        self::assertFalse(collect($categoryRows)->firstWhere('id', $categoryId)['is_active']);
        Auth::login($managementUser);
        $this->get(route('transaction.account_charge.index'))->assertOk()->assertDontSee('value="modal_smoke_category"', false);

        Auth::login($reportUser);
        $authorizedPrint = $this->get(route('report.account_charges.print', ['id' => $authorized->id]))->assertOk();
        $authorizedPrint->assertSee('AUTHORIZATION TO DEDUCT');
        $authorizedPrint->assertSee('Account Charge — Employee Accountability');
        $authorizedPrint->assertSee('Purpose:');
        $authorizedPrint->assertSee('Authorized print-state test');
        $authorizedPrint->assertDontSee('I reviewed the amount and terms.');
        $authorizedPrint->assertDontSee(\App\Models\EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT);
        $authorizedPrint->assertSee('45.00');
        foreach ([$pending, $pendingEmployee->id, $declined->id, $cancelled->id, $rejected->id] as $id) {
            $response = $this->get(route('report.account_charges.print', ['id' => $id]))->assertOk();
            $response->assertSee('AUTHORIZATION TO DEDUCT');
            $response->assertSee('Purpose:');
            $response->assertDontSee('No employee authorization has been recorded.');
            $response->assertDontSee(\App\Models\EmployeeChargeAuthorizationRequest::AUTHORIZATION_STATEMENT);
            $response->assertDontSee('Retention savings');
            $response->assertDontSee('withdrawal');
        }
        $this->postJson(route('transaction.account_charge.cancel', ['id' => $declined->id]), ['reason' => 'Not authorized'])->assertForbidden();

        // A malformed/cross-linked request must never turn the General Account
        // Charge report into another view of the Cash Advance ledger.
        $authorizedChargeId = (int) $authorized->fresh()->employee_account_charge_id;
        self::assertGreaterThan(0, $authorizedChargeId);
        DB::table('employee_account_charges')->where('id', $authorizedChargeId)
            ->update(['source_type' => \App\Models\EmployeeAccountCharge::SOURCE_CASH_ADVANCE]);
        self::assertSame(\App\Models\EmployeeAccountCharge::SOURCE_CASH_ADVANCE, DB::table('employee_account_charges')->where('id', $authorizedChargeId)->value('source_type'));
        $remainingRows = collect($this->getJson(route('report.account_charges.list'))->assertOk()->json('data'));
        self::assertFalse($remainingRows->contains(fn (array $row): bool => (int) $row['id'] === (int) $authorized->id), 'A request linked to a Cash Advance source must not appear on the General Account Charge report.');
        $this->getJson(route('report.account_charges.show', ['id' => $authorized->id]))->assertNotFound();
        $this->get(route('report.account_charges.print', ['id' => $authorized->id]))->assertNotFound();
    }

    public function test_general_charge_uses_protected_planner_once_while_source_other_keeps_legacy_generation_path(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $cashAdvanceDeductionId = $this->createGeneralChargeAuthorizationSchema();
        $general = $this->seedAuthorizedGeneralCharge('300.00', \App\Models\EmployeeChargeAuthorizationRequest::METHOD_ONE_TIME, null, 8, 2);
        $other = \App\Models\EmployeeAccountCharge::query()->create([
            'employee_id' => (int) $this->filer->id,
            'source_type' => \App\Models\EmployeeAccountCharge::SOURCE_OTHER,
            'deduction_id' => $cashAdvanceDeductionId,
            'original_amount' => '100.00', 'approved_amount' => '100.00', 'paid_amount' => '0.00',
            'remaining_balance' => '100.00', 'deduction_per_payroll' => '100.00', 'number_of_payments' => 1,
            'schedule_mode' => 'canonical_cutoff', 'start_month' => 8, 'start_year' => 2026,
            'start_pay_period' => 2, 'status' => \App\Models\EmployeeAccountCharge::STATUS_APPROVED,
            'authorized_for_deduction' => true, 'approved_at' => now(),
        ]);
        $otherSchedule = $other->schedules()->create([
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 2,
            'payroll_coverage_type' => 'cutoff', 'scheduled_amount' => '100.00', 'normal_amount' => '100.00',
            'deducted_amount' => '0.00', 'remaining_after' => '0.00', 'status' => 'pending', 'due_date' => '2026-08-31',
        ]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
            'base_date_from' => '2026-08-16', 'base_date_to' => '2026-08-31',
        ];

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);

        $generalRows = DB::table('payrelease')->where('emid', $this->filer->id)->where('employee_account_charge_id', $general->employee_account_charge_id)->get();
        self::assertCount(1, $generalRows);
        self::assertSame(300.0, (float) $generalRows->sum('eeamt'));
        self::assertNotNull($generalRows->first()->protected_deduction_snapshot);
        $snapshot = json_decode((string) $generalRows->first()->protected_deduction_snapshot, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, collect($snapshot['actions'])->where('domain', 'general_charge')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $general->employee_account_charge_id)->count());
        self::assertSame(300.0, (float) DB::table('employee_account_charges')->where('id', $general->employee_account_charge_id)->value('remaining_balance'));
        self::assertSame('deducted', $otherSchedule->fresh()->status);
        self::assertSame(0.0, (float) $other->fresh()->remaining_balance);
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $other->id)->where('status', 'posted')->count());
    }

    public function test_release_all_finalizes_generated_protected_scope_and_retries_idempotently(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel', 'salary_basis' => 'Fixed']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'RELEASE-ALL-PROVISIONAL');
        $loan = $this->seedActiveGovernmentLoan('RELEASE-ALL-LOAN', 700, [[2026, 8, 2, 700]]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ];

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters + [
            'employee_id' => $this->filer->id,
        ]);
        self::assertSame(0, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());

        $request = Request::create('/transaction/payroll-sheet/release-all', 'POST', $filters);
        $request->setUserResolver(fn () => $this->backOfficeAccount);
        Auth::login($this->backOfficeAccount);
        $controller = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class);
        $response = $controller->releaseAll($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue((bool) $response->getData(true)['status']);
        self::assertSame('released', $response->getData(true)['employees'][0]['status']);
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());

        $retryRequest = Request::create('/transaction/payroll-sheet/release-all', 'POST', $filters);
        $retryRequest->setUserResolver(fn () => $this->backOfficeAccount);
        $retry = $controller->releaseAll($retryRequest)->getData(true);
        self::assertTrue((bool) $retry['status']);
        self::assertSame('already_released', $retry['employees'][0]['status']);
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
    }

    public function test_release_all_commits_successful_employees_around_one_employee_failure(): void
    {
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $salary = DB::table('emsalary')->where('emid', $this->filer->id)->first();
        $employeeA = $this->employee('Release A', 1);
        $employeeB = $this->employee('Release B', 1);
        $employeeC = $this->employee('Release C', 1);
        foreach ([$employeeA, $employeeB, $employeeC] as $employee) {
            $employee->update(['employee_type' => 'key_personnel', 'salary_basis' => 'Fixed']);
            DB::table('emsalary')->insert([
                'emid' => $employee->id, 'salid' => $salary->salid, 'emstat' => 0, 'salary' => 20000,
            ]);
        }

        $protected = $this->seedProtectedDeductionScenario(200, 500, 'RELEASE-ALL-EMPLOYEE-ISOLATION', (int) $employeeB->id);
        $loan = $this->seedActiveGovernmentLoan(
            'RELEASE-ALL-EMPLOYEE-ISOLATION-LOAN',
            700,
            [[2026, 8, 2, 700]],
            '2026-08-01 08:00:00',
            (int) $employeeB->id,
        );
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff',
        ];
        $generator = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        foreach ([$employeeA, $employeeB, $employeeC] as $employee) {
            $generator->generate($filters + ['employee_id' => $employee->id]);
        }

        DB::unprepared("CREATE TRIGGER release_all_employee_isolation_fail_gl BEFORE INSERT ON government_loan_transactions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'synthetic employee release failure'");
        try {
            Auth::login($this->backOfficeAccount);
            $request = Request::create('/transaction/payroll-sheet/release-all', 'POST', $filters);
            $request->setUserResolver(fn () => $this->backOfficeAccount);
            $response = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class)->releaseAll($request);
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS release_all_employee_isolation_fail_gl');
        }

        $payload = $response->getData(true);
        self::assertFalse((bool) $payload['status']);
        $outcomes = collect($payload['employees'])->keyBy('employee_id');
        self::assertSame('released', $outcomes[$employeeA->id]['status']);
        self::assertSame('failed', $outcomes[$employeeB->id]['status']);
        self::assertSame('released', $outcomes[$employeeC->id]['status']);
        self::assertNotEmpty($outcomes[$employeeB->id]['message']);
        self::assertGreaterThan(0, DB::table('payrelease')->where('emid', $employeeA->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 1)->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $employeeB->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 1)->count());
        self::assertGreaterThan(0, DB::table('payrelease')->where('emid', $employeeC->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 1)->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_id', $employeeB->id)->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
    }

    public function test_protected_source_ineligibility_after_generation_rolls_back_release(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel', 'salary_basis' => 'Fixed']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'SOURCE-CHANGED-BEFORE-RELEASE');
        $loan = $this->seedActiveGovernmentLoan('SOURCE-CHANGED-BEFORE-RELEASE-LOAN', 700, [[2026, 8, 2, 700]]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);

        DB::table('employee_retention_settings')->where('id', $protected['retention_setting_id'])->update([
            'status' => 'ended', 'ended_at' => '2026-08-15 00:00:00',
        ]);
        $retentionFailure = $this->releasePayroll($filters);
        self::assertSame(409, $retentionFailure->getStatusCode());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_id', $this->filer->id)->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('payrel', 1)->count());

        DB::table('employee_retention_settings')->where('id', $protected['retention_setting_id'])->update([
            'status' => 'active', 'ended_at' => null,
        ]);
        DB::table('employee_account_charges')->where('id', $protected['charge_id'])->update(['status' => 'cancelled']);
        $cashAdvanceFailure = $this->releasePayroll($filters);
        self::assertSame(409, $cashAdvanceFailure->getStatusCode());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_id', $this->filer->id)->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('payrel', 1)->count());

        DB::table('employee_account_charges')->where('id', $protected['charge_id'])->update(['status' => 'approved']);
        DB::table('government_loans')->where('id', $loan['loan_id'])->update(['status' => 'cancelled']);
        $governmentLoanFailure = $this->releasePayroll($filters);
        self::assertSame(409, $governmentLoanFailure->getStatusCode());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('employee_id', $this->filer->id)->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $protected['charge_id'])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('payrel', 1)->count());
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
    }

    public function test_legacy_unreleased_protected_draft_release_verifies_existing_postings_without_duplicates(): void
    {
        $legacy = $this->seedLegacyProtectedPayrollDraft('LEGACY-POSTED-RELEASE');
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $legacy['loan']['loan_id'])->where('transaction_type', 'deduction')->count());

        $this->releasePayroll($legacy['filters']);

        self::assertSame(1, DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 8)->where('lyr', 2026)
            ->where('payprd', 2)->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('payrel', 1)->count());
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $legacy['loan']['loan_id'])->where('transaction_type', 'deduction')->count());

        $retry = $this->releasePayroll($legacy['filters']);
        self::assertSame(200, $retry->getStatusCode());
        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $legacy['loan']['loan_id'])->where('transaction_type', 'deduction')->count());
    }

    public function test_legacy_unreleased_protected_draft_deletion_reverses_postings_before_removing_rows(): void
    {
        $legacy = $this->seedLegacyProtectedPayrollDraft('LEGACY-POSTED-DELETE');
        $deleted = app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->deleteGenerated($legacy['filters']);

        self::assertGreaterThan(0, $deleted);
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->count());
        self::assertSame(1, DB::table('employee_retention_transactions')->where('transaction_type', 'reversal')
            ->where('reference_no', 'reversal:'.$legacy['retention_transaction_id'])->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')
            ->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('status', 'reversed')->count());
        self::assertSame(500.0, (float) DB::table('employee_account_charges')
            ->where('id', $legacy['protected']['charge_id'])->value('remaining_balance'));
        self::assertSame(1, DB::table('government_loan_transactions')
            ->where('government_loan_id', $legacy['loan']['loan_id'])->where('transaction_type', 'reversal')->count());
        self::assertSame('active', DB::table('government_loans')->where('id', $legacy['loan']['loan_id'])->value('status'));
    }

    public function test_legacy_unreleased_protected_draft_regeneration_reverses_old_postings_then_releases_new_snapshot(): void
    {
        $legacy = $this->seedLegacyProtectedPayrollDraft('LEGACY-POSTED-REGEN');
        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $service->generate($legacy['filters']);

        self::assertSame(1, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', \App\Models\EmployeeRetentionTransaction::TYPE_REVERSAL)->count());
        self::assertSame(1, DB::table('employee_retention_transactions')->where('transaction_type', 'reversal')
            ->where('reference_no', 'reversal:'.$legacy['retention_transaction_id'])->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('status', 'reversed')->count());
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $legacy['protected']['charge_id'])->value('remaining_balance'));
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $legacy['loan']['loan_id'])->where('transaction_type', 'reversal')->count());
        self::assertSame('active', DB::table('government_loans')->where('id', $legacy['loan']['loan_id'])->value('status'));

        $draft = DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2);
        self::assertSame(200.0, (float) (clone $draft)->where('retention_source_type', 'payroll_deduction')->sum('eeamt'));
        self::assertSame(500.0, (float) (clone $draft)->where('employee_account_charge_id', $legacy['protected']['charge_id'])->sum('eeamt'));
        self::assertSame(700.0, (float) (clone $draft)->where('government_loan_id', $legacy['loan']['loan_id'])->sum('eeamt'));
        self::assertSame(0, (clone $draft)->where('employee_account_charge_id', $legacy['protected']['charge_id'])
            ->whereNull('protected_deduction_snapshot')->count());
        self::assertSame(0, (clone $draft)->where('employee_retention_schedule_id', $legacy['protected']['retention_schedule_id'])
            ->whereNull('protected_deduction_snapshot')->count());
        self::assertSame(0, (clone $draft)->where('government_loan_id', $legacy['loan']['loan_id'])
            ->whereNull('protected_deduction_snapshot')->count());

        $this->releasePayroll($legacy['filters']);

        self::assertSame(2, \App\Models\EmployeeRetentionTransaction::query()->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(1, DB::table('employee_retention_transactions')->where('transaction_type', 'reversal')
            ->where('reference_no', 'reversal:'.$legacy['retention_transaction_id'])->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('status', 'posted')->count());
        self::assertSame(1, \App\Models\GovernmentLoanTransaction::query()->where('government_loan_id', $legacy['loan']['loan_id'])
            ->where('transaction_type', 'deduction')->whereDoesntHave('reversals')->count());
        self::assertSame(1, (clone $draft)->where('employee_account_charge_id', $legacy['protected']['charge_id'])->where('payrel', 1)->count());
    }

    public function test_payroll_generation_evaluates_general_charge_between_cash_advance_and_retention(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 4000, 'sghalf' => 2000, 'dayamt' => 200]);
        $deductionId = $this->createGeneralChargeAuthorizationSchema();
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'GC-PRIORITY-REAL');
        $loan = $this->seedActiveGovernmentLoan('GC-PRIORITY-GL', 700, [[2026, 8, 2, 700]]);
        $authorization = app(\App\Services\GeneralChargeAuthorizationService::class);
        $request = $authorization->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic priority evaluation charge',
            'total_amount' => '300.00',
            'number_of_installments' => 1,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-08', 'start_cutoff' => 2,
        ], (int) $this->backOfficeAccount->id);
        $this->approveGeneralCharge($request);
        $request = $authorization->authorize((int) $request->id, (int) $this->filer->id, (int) $this->filerAccount->id, null, null);
        $generalCharge = $request->accountCharge;
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $policyKey = \App\Models\PayrollDeductionPolicy::KEY_MINIMUM_TAKE_HOME_AFTER_PROTECTED_DEDUCTIONS;
        DB::table('payroll_deduction_policies')->insert([
            'policy_key' => $policyKey, 'minimum_take_home' => 500, 'enabled' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $payroll = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $payroll->generate($filters);
        $period = DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2);
        self::assertSame(700.0, (float) (clone $period)->where('government_loan_id', $loan['loan_id'])->sum('eeamt'));
        self::assertSame(500.0, (float) (clone $period)->where('employee_account_charge_id', $protected['charge_id'])->sum('eeamt'));
        self::assertSame(300.0, (float) (clone $period)->where('employee_account_charge_id', $generalCharge->id)->sum('eeamt'));
        self::assertSame(0.0, (float) (clone $period)->where('employee_retention_schedule_id', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('id'))->sum('eeamt'));
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->whereIn('employee_account_charge_id', [$protected['charge_id'], $generalCharge->id])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());

        DB::table('payroll_deduction_policies')->where('policy_key', $policyKey)->update(['minimum_take_home' => 501, 'updated_at' => now()]);
        $payroll->generate($filters);
        $period = DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2);
        self::assertSame(700.0, (float) (clone $period)->where('government_loan_id', $loan['loan_id'])->sum('eeamt'));
        self::assertSame(500.0, (float) (clone $period)->where('employee_account_charge_id', $protected['charge_id'])->sum('eeamt'));
        self::assertSame(0.0, (float) (clone $period)->where('employee_account_charge_id', $generalCharge->id)->sum('eeamt'));
        self::assertSame(0.0, (float) (clone $period)->where('employee_retention_schedule_id', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('id'))->sum('eeamt'));
        self::assertSame(300.0, (float) $generalCharge->fresh()->remaining_balance);
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('status'));
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->whereIn('employee_account_charge_id', [$protected['charge_id'], $generalCharge->id])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertNotSame(0, $deductionId);
    }

    public function test_general_charge_arrear_is_frozen_on_release_and_resolved_fifo_on_later_release(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 4000, 'sghalf' => 2000, 'dayamt' => 200]);
        $this->createGeneralChargeAuthorizationSchema();
        $authorization = app(\App\Services\GeneralChargeAuthorizationService::class);
        $request = $authorization->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic protected General Charge arrear test',
            'total_amount' => '300.00',
            'number_of_installments' => 1,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-08', 'start_cutoff' => 2,
        ], (int) $this->backOfficeAccount->id);
        $this->approveGeneralCharge($request);
        $request = $authorization->authorize((int) $request->id, (int) $this->filer->id, (int) $this->filerAccount->id, null, null);
        $charge = $request->accountCharge;
        $schedule = $charge->schedules->sole();
        $policyKey = \App\Models\PayrollDeductionPolicy::KEY_MINIMUM_TAKE_HOME_AFTER_PROTECTED_DEDUCTIONS;
        DB::table('payroll_deduction_policies')->insert([
            'policy_key' => $policyKey, 'minimum_take_home' => 5000, 'enabled' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $first = ['month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff'];
        $payroll = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $payroll->generate($first);
        self::assertSame(0.0, (float) DB::table('payrelease')->where('employee_account_charge_id', $charge->id)->where('eeamt', '>', 0)->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame('pending', $schedule->fresh()->status);
        $firstRows = DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)->get();
        $snapshotActions = $firstRows->flatMap(fn ($row) => collect(json_decode((string) $row->protected_deduction_snapshot, true)['actions'] ?? []));
        self::assertTrue($snapshotActions->contains(fn (array $action): bool => ($action['domain'] ?? null) === 'general_charge'
            && ($action['kind'] ?? null) === 'deferred_current'
            && (int) ($action['account_charge_id'] ?? 0) === (int) $charge->id
            && (int) ($action['account_charge_schedule_id'] ?? 0) === (int) $schedule->id));

        app(\App\Services\Payroll\PayrollProtectedDeductionFinalizationService::class)
            ->releaseEmployeeScope((int) $this->filer->id, $first);
        $arrear = DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->first();
        self::assertNotNull($arrear);
        self::assertSame((int) $charge->id, (int) $arrear->employee_account_charge_id);
        self::assertSame((int) $schedule->id, (int) $arrear->employee_account_charge_schedule_id);
        self::assertSame(300.0, (float) $arrear->remaining_amount);
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);

        DB::table('payroll_deduction_policies')->where('policy_key', $policyKey)->update(['minimum_take_home' => 500, 'updated_at' => now()]);
        $later = ['month' => 9, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff'];
        $payroll->generate($later);
        $laterRows = DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 9)->where('payprd', 1)
            ->where('employee_account_charge_id', $charge->id)->get();
        self::assertSame(300.0, (float) $laterRows->sum('eeamt'));
        self::assertSame('open', $arrear->status);
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(0, DB::table('payroll_deduction_arrear_resolutions')->where('payroll_deduction_arrear_id', $arrear->id)->count());

        self::assertSame(200, $this->releasePayroll($later)->getStatusCode());
        $arrear = DB::table('payroll_deduction_arrears')->where('id', $arrear->id)->first();
        self::assertNotNull($arrear);
        self::assertSame('resolved', $arrear->status);
        self::assertSame(300.0, (float) $arrear->amount_resolved);
        self::assertSame(0.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        self::assertSame(1, DB::table('payroll_deduction_arrear_resolutions')->where('payroll_deduction_arrear_id', $arrear->id)->count());
        self::assertSame(\App\Models\EmployeeChargeAuthorizationRequest::STATUS_COMPLETED, $request->fresh()->status);
        self::assertSame(200, $this->releasePayroll($later)->getStatusCode());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        self::assertSame(1, DB::table('payroll_deduction_arrear_resolutions')->where('payroll_deduction_arrear_id', $arrear->id)->count());
    }

    public function test_weekly_general_charge_arrear_is_frozen_then_resolved_on_a_later_weekly_release(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 4000, 'sghalf' => 2000, 'dayamt' => 200]);
        $this->createGeneralChargeAuthorizationSchema();
        $authorization = app(\App\Services\GeneralChargeAuthorizationService::class);
        $request = $authorization->file([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic weekly General Charge arrear lifecycle',
            'total_amount' => '300.00',
            'number_of_installments' => 1,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_WEEKLY,
            'start_period' => '2026-09',
            'start_week' => 3,
        ], (int) $this->backOfficeAccount->id);
        $this->approveGeneralCharge($request);
        $request = $authorization->authorize((int) $request->id, (int) $this->filer->id, (int) $this->filerAccount->id, null, null);
        $charge = $request->accountCharge;
        $schedule = $charge->schedules->sole();
        self::assertSame(6, (int) $schedule->payroll_period);

        $policyKey = \App\Models\PayrollDeductionPolicy::KEY_MINIMUM_TAKE_HOME_AFTER_PROTECTED_DEDUCTIONS;
        DB::table('payroll_deduction_policies')->insert([
            'policy_key' => $policyKey, 'minimum_take_home' => 5000, 'enabled' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $first = [
            'month' => 9, 'year' => 2026, 'cutoff' => 3, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'weekly',
            'base_date_from' => '2026-09-15', 'base_date_to' => '2026-09-21',
        ];
        $payroll = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $payroll->generate($first);

        self::assertSame(0.0, (float) DB::table('payrelease')->where('employee_account_charge_id', $charge->id)->where('eeamt', '>', 0)->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->count());
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(\App\Models\EmployeeAccountChargeSchedule::STATUS_PENDING, $schedule->fresh()->status);
        $firstRows = DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 9)->where('payprd', 3)->get();
        $firstActions = $firstRows->flatMap(fn ($row) => collect(json_decode((string) $row->protected_deduction_snapshot, true)['actions'] ?? []));
        self::assertTrue($firstActions->contains(fn (array $action): bool => ($action['domain'] ?? null) === 'general_charge'
            && ($action['kind'] ?? null) === 'deferred_current'
            && (int) ($action['account_charge_id'] ?? 0) === (int) $charge->id
            && (int) ($action['account_charge_schedule_id'] ?? 0) === (int) $schedule->id
            && (int) ($action['original_cutoff'] ?? 0) === 6));

        self::assertSame(200, $this->releasePayroll($first)->getStatusCode());
        $arrear = DB::table('payroll_deduction_arrears')->where('source_type', 'general_charge')->sole();
        self::assertSame(6, (int) $arrear->original_cutoff);
        self::assertSame((int) $charge->id, (int) $arrear->employee_account_charge_id);
        self::assertSame((int) $schedule->id, (int) $arrear->employee_account_charge_schedule_id);
        self::assertSame(300.0, (float) $arrear->remaining_amount);
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);

        DB::table('payroll_deduction_policies')->where('policy_key', $policyKey)->update(['minimum_take_home' => 0, 'updated_at' => now()]);
        $later = [
            'month' => 9, 'year' => 2026, 'cutoff' => 4, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'weekly',
            'base_date_from' => '2026-09-22', 'base_date_to' => '2026-09-28',
        ];
        $payroll->generate($later);
        $laterRows = DB::table('payrelease')->where('emid', $this->filer->id)->where('lyr', 2026)->where('lmnth', 9)->where('payprd', 4)
            ->where('employee_account_charge_id', $charge->id)->get();
        self::assertSame(300.0, (float) $laterRows->sum('eeamt'));
        self::assertSame('open', $arrear->status);
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(0, DB::table('payroll_deduction_arrear_resolutions')->where('payroll_deduction_arrear_id', $arrear->id)->count());

        self::assertSame(200, $this->releasePayroll($later)->getStatusCode());
        $arrear = DB::table('payroll_deduction_arrears')->where('id', $arrear->id)->first();
        self::assertSame('resolved', $arrear->status);
        self::assertSame(300.0, (float) $arrear->amount_resolved);
        self::assertSame(0.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        self::assertSame(1, DB::table('payroll_deduction_arrear_resolutions')->where('payroll_deduction_arrear_id', $arrear->id)->count());
        self::assertSame(\App\Models\EmployeeChargeAuthorizationRequest::STATUS_COMPLETED, $request->fresh()->status);
        self::assertSame(200, $this->releasePayroll($later)->getStatusCode());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $charge->id)->where('status', 'posted')->count());
        self::assertSame(1, DB::table('payroll_deduction_arrear_resolutions')->where('payroll_deduction_arrear_id', $arrear->id)->count());
    }

    public function test_general_charge_finalization_failure_rolls_back_all_protected_domains_then_retries_once(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel', 'salary_basis' => 'Fixed']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $this->createGeneralChargeAuthorizationSchema();
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'GC-ATOMIC-ROLLBACK');
        $loan = $this->seedActiveGovernmentLoan('GC-ATOMIC-GL', 700, [[2026, 8, 2, 700]]);
        $request = $this->seedAuthorizedGeneralCharge('300.00', \App\Models\EmployeeChargeAuthorizationRequest::METHOD_ONE_TIME, null, 8, 2);
        $charge = $request->accountCharge;
        $filters = ['month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff'];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        $trigger = 'gc_finalization_failure';
        DB::unprepared("CREATE TRIGGER {$trigger} BEFORE INSERT ON employee_account_charge_deductions FOR EACH ROW BEGIN IF NEW.employee_account_charge_id = ".(int) $charge->id." THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulated General Charge finalization failure'; END IF; END");
        try {
            $failed = $this->releasePayroll($filters);
        } finally {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
        self::assertSame(409, $failed->getStatusCode());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->whereIn('employee_account_charge_id', [$protected['charge_id'], $charge->id])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('government_loan_id', $loan['loan_id'])->value('status'));
        self::assertSame('pending', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $protected['charge_id'])->value('status'));
        self::assertSame('pending', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $charge->id)->value('status'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('status'));
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
        self::assertSame(300.0, (float) $charge->fresh()->remaining_balance);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 1)->count());

        self::assertSame(200, $this->releasePayroll($filters)->getStatusCode());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(2, DB::table('employee_account_charge_deductions')->whereIn('employee_account_charge_id', [$protected['charge_id'], $charge->id])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('employee_retention_transactions')->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(200, $this->releasePayroll($filters)->getStatusCode());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(2, DB::table('employee_account_charge_deductions')->whereIn('employee_account_charge_id', [$protected['charge_id'], $charge->id])->where('status', 'posted')->count());
        self::assertSame(1, DB::table('employee_retention_transactions')->where('transaction_type', 'payroll_deduction')->count());
    }

    public function test_invalid_general_charge_source_after_generation_rolls_back_other_protected_postings(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 200]);
        $this->createGeneralChargeAuthorizationSchema();
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'GC-INVALIDATION');
        $loan = $this->seedActiveGovernmentLoan('GC-INVALIDATION-GL', 700, [[2026, 8, 2, 700]]);
        $request = $this->seedAuthorizedGeneralCharge('300.00', \App\Models\EmployeeChargeAuthorizationRequest::METHOD_ONE_TIME, null, 8, 2);
        $charge = $request->accountCharge;
        $filters = ['month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0, 'payroll_coverage_type' => 'cutoff'];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        DB::table('employee_account_charges')->where('id', $charge->id)->update(['status' => 'cancelled']);

        self::assertSame(409, $this->releasePayroll($filters)->getStatusCode());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(0, DB::table('employee_account_charge_deductions')->whereIn('employee_account_charge_id', [$protected['charge_id'], $charge->id])->where('status', 'posted')->count());
        self::assertSame(0, DB::table('employee_retention_transactions')->where('transaction_type', 'payroll_deduction')->count());
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('government_loan_id', $loan['loan_id'])->value('status'));
        self::assertSame('pending', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $protected['charge_id'])->value('status'));
        self::assertSame('pending', DB::table('employee_account_charge_schedules')->where('employee_account_charge_id', $charge->id)->value('status'));
        self::assertSame('pending', DB::table('employee_retention_schedules')->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('status'));
        self::assertSame(500.0, (float) DB::table('employee_account_charges')->where('id', $protected['charge_id'])->value('remaining_balance'));
        self::assertSame(300.0, (float) DB::table('employee_account_charges')->where('id', $charge->id)->value('remaining_balance'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 1)->count());
        self::assertSame(0, DB::table('payrelease')->where('employee_account_charge_id', $charge->id)->where('employee_account_charge_schedule_id', '<>', $charge->schedules->first()->id)->count());
    }

    public function test_phase_four_reserves_multiple_government_loans_before_lower_tiers(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 4000, 'sghalf' => 2000, 'dayamt' => 200]);
        $protected = $this->seedProtectedDeductionScenario(200, 500, 'PHASE4-MULTIPLE');
        $loanA = $this->seedActiveGovernmentLoan('PHASE4-LOAN-A', 600, [[2026, 8, 2, 600]], '2026-08-01 08:00:00');
        $loanB = $this->seedActiveGovernmentLoan('PHASE4-LOAN-B', 700, [[2026, 8, 2, 700]], '2026-08-02 08:00:00');

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ]);

        $period = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2);
        self::assertSame(600.0, (float) (clone $period)->where('government_loan_id', $loanA['loan_id'])->sum('eeamt'));
        self::assertSame(700.0, (float) (clone $period)->where('government_loan_id', $loanB['loan_id'])->sum('eeamt'));
        self::assertSame(0, DB::table('government_loan_transactions')->where('transaction_type', 'deduction')->count());
        self::assertSame(0.0, (float) (clone $period)->where('paytype', 5)->where('payid', $protected['cash_deduction_id'])->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(700.0, (float) (clone $period)->whereIn('paytype', [1, 2, 3])->sum('eeamt')
            - (float) (clone $period)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'));

        $sheetController = app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class);
        $sheetMethod = new \ReflectionMethod($sheetController, 'buildPayload');
        $sheet = $sheetMethod->invoke($sheetController, [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'on_hold' => 0,
            'payroll_coverage_type' => 'cutoff', 'branch_id' => null, 'department_id' => null,
        ], false);
        $sheetRow = collect($sheet['rows'])->firstWhere('employee_id', $this->filer->id);
        self::assertSame(1300.0, $sheetRow['cells']['government_loan']);
        self::assertSame(1300.0, $sheetRow['deduction_total']);
        self::assertSame(700.0, $sheetRow['total']);

        $this->releasePayroll([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ]);
        self::assertSame([$loanA['loan_id'], $loanB['loan_id']], DB::table('government_loan_transactions')->where('transaction_type', 'deduction')->orderBy('id')->pluck('government_loan_id')->map(fn ($id): int => (int) $id)->all());
        self::assertSame('minimum_take_home', DB::table('payroll_deduction_arrears')->where('source_type', 'cash_advance')->value('reason_code'));
        self::assertSame('blocked_by_higher_priority', DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->value('reason_code'));
    }

    public function test_phase_four_failed_government_loan_blocks_cash_advance_and_retention(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        $this->seedProtectedDeductionScenario(200, 500, 'PHASE4-STRICT');
        $loan = $this->seedActiveGovernmentLoan('PHASE4-TOO-LARGE', 600, [[2026, 8, 2, 600]]);

        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);

        self::assertSame(0, DB::table('government_loan_transactions')->count());
        self::assertSame(0.0, (float) DB::table('payrelease')->where('government_loan_id', $loan['loan_id'])->sum('eeamt'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(1000.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [1, 2, 3])->sum('eeamt')
            - (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'));

        $this->releasePayroll($filters);
        self::assertSame('minimum_take_home', DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->value('reason_code'));
        self::assertSame('blocked_by_higher_priority', DB::table('payroll_deduction_arrears')->where('source_type', 'cash_advance')->value('reason_code'));
        self::assertSame('blocked_by_higher_priority', DB::table('payroll_deduction_arrears')->where('source_type', 'retention')->value('reason_code'));
        self::assertSame(1000.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [1, 2, 3])->sum('eeamt')
            - (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'));
    }

    public function test_phase_four_arrears_are_atomic_fifo_and_regeneration_is_idempotent_across_coverage(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 800, 'sghalf' => 400, 'dayamt' => 40]);
        $loan = $this->seedActiveGovernmentLoan('PHASE4-ARREARS', 1000, [
            [2026, 8, 2, 500],
            [2026, 9, 1, 500],
        ]);
        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $custom = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id, 'on_hold' => 0,
            'payroll_coverage_type' => 'custom', 'base_date_from' => '2026-08-20', 'base_date_to' => '2026-08-27',
        ];
        $service->generate($custom);
        $service->generate($custom);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('transaction_type', 'deduction')->count());
        $this->releasePayroll($custom);
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->where('status', 'open')->count());
        self::assertSame(500.0, (float) DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->where('status', 'open')->sum('remaining_amount'));

        DB::table('salarygrade')->update(['sgamount' => 2800, 'sghalf' => 1400, 'dayamt' => 140]);
        $september = [
            'month' => 9, 'year' => 2026, 'cutoff' => 1, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $service->generate($september);
        self::assertSame(0, DB::table('government_loan_transactions')->where('transaction_type', 'deduction')->count());
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->where('status', 'open')->count());
        self::assertSame(500.0, (float) DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->where('status', 'open')->sum('remaining_amount'));

        DB::table('salarygrade')->update(['sgamount' => 3000, 'sghalf' => 1500, 'dayamt' => 150]);
        $service->generate($september);
        self::assertSame(1, DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->where('status', 'open')->count());
        $this->releasePayroll($september);
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('source_type', 'government_loan')->where('status', 'open')->count());
        self::assertSame(2, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->whereNotNull('payroll_deduction_arrear_resolution_id')->count());
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->whereNull('payroll_deduction_arrear_resolution_id')->count());
        self::assertSame(1000.0, (float) DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->sum('amount'));
        self::assertSame('completed', DB::table('government_loans')->where('id', $loan['loan_id'])->value('status'));
        self::assertSame(1000.0, (float) DB::table('payrelease')->where('government_loan_id', $loan['loan_id'])->where('lmnth', 9)->sum('eeamt'));
        self::assertSame(500.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 9)->whereIn('paytype', [1, 2, 3])->sum('eeamt')
            - (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('lmnth', 9)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'));
    }

    public function test_phase_four_draft_regeneration_is_provisional_until_release(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        $loan = $this->seedActiveGovernmentLoan('PHASE4-REOPEN', 500, [[2026, 8, 2, 500]]);
        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $service->generate($filters);
        self::assertSame('active', DB::table('government_loans')->where('id', $loan['loan_id'])->value('status'));
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('id', $loan['schedule_ids'][0])->value('status'));
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->count());

        DB::table('salarygrade')->update(['sgamount' => 800, 'sghalf' => 400, 'dayamt' => 40]);
        $service->generate($filters);

        self::assertSame('active', DB::table('government_loans')->where('id', $loan['loan_id'])->value('status'));
        self::assertNull(DB::table('government_loans')->where('id', $loan['loan_id'])->value('completed_at'));
        self::assertSame('scheduled', DB::table('government_loan_schedules')->where('id', $loan['schedule_ids'][0])->value('status'));
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('government_loan_id', $loan['loan_id'])->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->count());

        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        $service->generate($filters);
        $this->releasePayroll($filters);

        self::assertSame('completed', DB::table('government_loans')->where('id', $loan['loan_id'])->value('status'));
        self::assertSame('deducted', DB::table('government_loan_schedules')->where('id', $loan['schedule_ids'][0])->value('status'));
        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'reversal')->count());
        self::assertSame(500.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [1, 2, 3])->sum('eeamt')
            - (float) DB::table('payrelease')->where('emid', $this->filer->id)->whereIn('paytype', [4, 5, 6, 7])->sum('eeamt'));
    }

    public function test_phase_four_released_government_loan_payroll_is_immutable(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        $loan = $this->seedActiveGovernmentLoan('PHASE4-RELEASED', 500, [[2026, 8, 2, 500]]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];
        $service = app(\App\Services\Payroll\PayrollSalaryGenerationService::class);
        $service->generate($filters);
        $this->releasePayroll($filters);

        try {
            $service->generate($filters);
            self::fail('Released payroll regeneration should have been rejected.');
        } catch (\App\Exceptions\ReleasedPayrollLockedException) {
            self::assertTrue(true);
        }

        self::assertSame(1, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'deduction')->count());
        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->where('transaction_type', 'reversal')->count());
        self::assertSame(1, DB::table('payrelease')->where('government_loan_id', $loan['loan_id'])->where('payrel', 1)->count());
    }

    public function test_phase_four_non_active_government_loans_never_enter_payroll(): void
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 2000, 'sghalf' => 1000, 'dayamt' => 100]);
        $loan = $this->seedActiveGovernmentLoan('PHASE4-NOT-ACTIVE', 500, [[2026, 8, 2, 500]]);
        DB::table('government_loans')->where('id', $loan['loan_id'])->update(['status' => 'pending_admin']);

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate([
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'custom',
            'base_date_from' => '2026-08-12', 'base_date_to' => '2026-08-27',
        ]);

        self::assertSame(0, DB::table('government_loan_transactions')->where('government_loan_id', $loan['loan_id'])->count());
        self::assertSame(0, DB::table('payroll_deduction_arrears')->where('government_loan_id', $loan['loan_id'])->count());
        self::assertSame(0, DB::table('payrelease')->where('government_loan_id', $loan['loan_id'])->count());
    }

    private function createGeneralChargeAuthorizationSchema(): int
    {
        if (Schema::hasTable('employee_charge_authorization_requests')) {
            if (! Schema::hasTable('employee_charge_authorization_attachments')) {
                $attachmentMigration = require database_path('migrations/2026_09_29_000001_create_employee_charge_authorization_attachments.php');
                $attachmentMigration->up();
            }
            return (int) DB::table('deduction')->where('code', 'GENERAL_EMPLOYEE_CHARGE')->value('id');
        }
        if (! Schema::hasTable('backoffice_notification_reads')) {
            $notificationReadsMigration = require database_path('migrations/2026_09_08_000001_create_backoffice_notification_reads_table.php');
            $notificationReadsMigration->up();
        }
        Schema::create('employee_charge_authorization_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_no', 50)->unique();
            $table->unsignedInteger('employee_id');
            $table->string('category', 60);
            $table->text('description');
            $table->text('filing_remarks')->nullable();
            $table->date('incident_date')->nullable();
            $table->decimal('total_amount', 12, 2);
            $table->string('deduction_method', 30);
            $table->decimal('installment_amount', 12, 2)->nullable();
            $table->string('frequency', 40);
            $table->unsignedSmallInteger('start_year');
            $table->unsignedTinyInteger('start_month');
            $table->unsignedTinyInteger('start_cutoff');
            $table->string('status', 40);
            $table->string('workflow_stage', 40);
            $table->unsignedInteger('filed_by_user_id')->nullable();
            $table->dateTime('filed_at');
            $table->string('employee_decision', 20)->nullable();
            $table->dateTime('employee_decided_at')->nullable();
            $table->unsignedInteger('employee_decision_user_id')->nullable();
            $table->text('employee_remarks')->nullable();
            $table->string('employee_decision_ip', 45)->nullable();
            $table->text('employee_decision_user_agent')->nullable();
            $table->string('authorization_statement_version', 40)->nullable();
            $table->text('authorization_statement')->nullable();
            $table->json('frozen_terms')->nullable();
            $table->unsignedInteger('employee_account_charge_id')->nullable()->unique('ecar_charge_unique');
            $table->unsignedInteger('cancelled_by_user_id')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('employee_charge_authorization_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->unsignedInteger('employee_id');
            $table->string('event', 60);
            $table->string('old_status', 40)->nullable();
            $table->string('new_status', 40)->nullable();
            $table->string('old_stage', 40)->nullable();
            $table->string('new_stage', 40)->nullable();
            $table->text('remarks')->nullable();
            $table->json('metadata')->nullable();
            $table->unsignedInteger('actor_user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        DB::statement('ALTER TABLE payroll_deduction_arrears DROP CONSTRAINT pda_exactly_one_source_chk');
        DB::statement("ALTER TABLE payroll_deduction_arrears ADD CONSTRAINT pda_exactly_one_source_chk CHECK ("
            ."(source_type = 'retention' AND employee_retention_schedule_id IS NOT NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'cash_advance' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'general_charge' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NOT NULL AND employee_account_charge_schedule_id IS NOT NULL AND government_loan_id IS NULL AND government_loan_schedule_id IS NULL) OR "
            ."(source_type = 'government_loan' AND employee_retention_schedule_id IS NULL AND employee_account_charge_id IS NULL AND employee_account_charge_schedule_id IS NULL AND government_loan_id IS NOT NULL AND government_loan_schedule_id IS NOT NULL))");

        $deductionId = (int) DB::table('deduction')->insertGetId([
            'code' => 'GENERAL_EMPLOYEE_CHARGE', 'name' => 'General Employee Charge', 'obliga' => '0',
            'deductype' => '0', 'contritype' => '2', 'groupto' => '0', 'taxable' => '0', 'ssscon' => 0,
        ]);
        $v2Migration = require database_path('migrations/2026_09_27_000002_upgrade_general_charge_to_v2.php');
        $v2Migration->up();
        $attachmentMigration = require database_path('migrations/2026_09_29_000001_create_employee_charge_authorization_attachments.php');
        $attachmentMigration->up();

        return $deductionId;
    }

    private function generalChargeBackOfficeUser(string $suffix, array $permissionNames): UserModel
    {
        $role = Role::create([
            'name' => 'gc-backoffice-'.$suffix.'-'.bin2hex(random_bytes(3)),
            'guard_name' => 'web',
            'is_employee_role' => false,
        ]);
        foreach ($permissionNames as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['permission_context' => 'admin', 'fname' => $name, 'group' => 'test', 'sub_group' => 'test', 'sub_name' => 'General Charge test']
            );
            $role->givePermissionTo($permission);
        }
        $account = UserModel::query()->create([
            'account_context' => UserModel::CONTEXT_BACK_OFFICE,
            'username' => 'gc-'.$suffix.'-'.bin2hex(random_bytes(3)),
            'uname' => 'gc-'.$suffix.'-'.bin2hex(random_bytes(3)),
            'fullname' => 'General Charge '.$suffix,
            'position' => '',
            'spassword' => bcrypt('synthetic-test'),
        ]);
        $account->assignRole($role);
        return $account;
    }

    private function fileGeneralChargeRequest(array $overrides, int $actorUserId): \App\Models\EmployeeChargeAuthorizationRequest
    {
        return app(\App\Services\GeneralChargeAuthorizationService::class)->file(array_replace([
            'employee_id' => (int) $this->filer->id,
            'category' => \App\Models\EmployeeChargeAuthorizationRequest::CATEGORY_PROPERTY_DAMAGE,
            'description' => 'Synthetic General Account Charge test',
            'total_amount' => '100.00',
            'number_of_installments' => 1,
            'frequency' => \App\Models\EmployeeChargeAuthorizationRequest::FREQUENCY_REGULAR,
            'start_period' => '2026-09',
            'start_cutoff' => 1,
        ], $overrides), $actorUserId);
    }

    private function approveGeneralCharge(\App\Models\EmployeeChargeAuthorizationRequest $request): \App\Models\EmployeeChargeAuthorizationRequest
    {
        $managerAccount = UserModel::query()->where('employee_id', $this->head->id)
            ->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();

        return app(\App\Services\GeneralChargeAuthorizationService::class)->approveDepartment(
            (int) $request->id,
            (int) $this->head->id,
            (int) $managerAccount->id,
            'Synthetic Department approval.',
            null,
            'Synthetic Department Approver test/1.0',
        );
    }

    private function seedAuthorizedGeneralCharge(string $amount, string $method, ?string $installment, int $month, int $cutoff): \App\Models\EmployeeChargeAuthorizationRequest
    {
        $installmentCount = $method === \App\Models\EmployeeChargeAuthorizationRequest::METHOD_ONE_TIME
            ? 1 : max(1, (int) ceil(((float) $amount) / max(0.01, (float) ($installment ?? $amount))));
        $request = $this->fileGeneralChargeRequest([
            'description' => 'Synthetic protected General Charge test',
            'total_amount' => $amount,
            'number_of_installments' => $installmentCount,
            'start_period' => sprintf('2026-%02d', $month),
            'start_cutoff' => $cutoff,
        ], (int) $this->backOfficeAccount->id);
        $this->approveGeneralCharge($request);

        return app(\App\Services\GeneralChargeAuthorizationService::class)->authorize(
            (int) $request->id,
            (int) $this->filer->id,
            (int) $this->filerAccount->id,
            null,
            'Synthetic payroll test/1.0',
        );
    }

    /** @param array<string, mixed> $filters */
    private function releasePayroll(array $filters): \Illuminate\Http\JsonResponse
    {
        Auth::login($this->backOfficeAccount);
        $request = Request::create('/transaction/payroll-sheet/release', 'POST', $filters + [
            'employee_id' => $this->filer->id,
        ]);
        $request->setUserResolver(fn () => $this->backOfficeAccount);

        return app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class)
            ->release($request);
    }

    /** @return array{filters:array<string,mixed>,protected:array<string,int>,loan:array{loan_id:int,schedule_ids:list<int>}} */
    private function seedLegacyProtectedPayrollDraft(string $reference): array
    {
        DB::table('employee')->where('id', $this->filer->id)->update(['employee_type' => 'key_personnel']);
        DB::table('salarygrade')->update(['sgamount' => 8000, 'sghalf' => 4000, 'dayamt' => 400]);

        $protected = $this->seedProtectedDeductionScenario(200, 500, $reference.'-RET-CA');
        $loan = $this->seedActiveGovernmentLoan($reference.'-GL', 700, [[2026, 8, 2, 700]]);
        $filters = [
            'month' => 8, 'year' => 2026, 'cutoff' => 2, 'employee_id' => $this->filer->id,
            'on_hold' => 0, 'payroll_coverage_type' => 'cutoff',
        ];

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);

        $retentionScheduleId = (int) DB::table('employee_retention_schedules')
            ->where('employee_retention_setting_id', $protected['retention_setting_id'])->value('id');
        $cashScheduleId = (int) DB::table('employee_account_charge_schedules')
            ->where('employee_account_charge_id', $protected['charge_id'])->value('id');
        $runKey = (string) DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->where('employee_account_charge_id', $protected['charge_id'])->value('payroll_run_key');
        self::assertNotSame('', $runKey, 'The synthetic payroll draft should have a canonical run key.');

        $retentionRow = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->where('employee_retention_schedule_id', $retentionScheduleId)->first();
        $cashRow = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->where('employee_account_charge_id', $protected['charge_id'])->first();
        $loanRow = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->where('government_loan_id', $loan['loan_id'])->first();
        self::assertNotNull($retentionRow);
        self::assertNotNull($cashRow);
        self::assertNotNull($loanRow);

        Auth::login($this->backOfficeAccount);
        $retentionTransaction = app(\App\Services\Payroll\EmployeeRetentionDeductionService::class)->postPayrollDeduction(
            employeeId: $this->filer->id,
            month: 8,
            year: 2026,
            period: 2,
            amount: (float) $retentionRow->eeamt,
            actorUserId: $this->backOfficeAccount->id,
            reverseExisting: false,
            coverageType: (string) $retentionRow->payroll_coverage_type,
            coverageFrom: $retentionRow->payroll_coverage_from,
            coverageTo: $retentionRow->payroll_coverage_to,
            payrollRunKey: $runKey,
            retentionSettingId: $protected['retention_setting_id'],
            retentionScheduleId: $retentionScheduleId,
        );
        app(\App\Services\Payroll\EmployeeAccountChargeDeductionService::class)->postDeduction(
            employeeId: $this->filer->id,
            month: 8,
            year: 2026,
            period: 2,
            deductionId: $protected['cash_deduction_id'],
            amount: (float) $cashRow->eeamt,
            chargeId: $protected['charge_id'],
            scheduleId: $cashScheduleId,
            payrollRunKey: $runKey,
            coverageType: (string) $cashRow->payroll_coverage_type,
            coverageFrom: $cashRow->payroll_coverage_from,
            coverageTo: $cashRow->payroll_coverage_to,
            actorUserId: $this->backOfficeAccount->id,
            frozenBreakdown: ['base' => (float) $cashRow->eeamt, 'additional' => 0, 'carryover' => 0],
        );
        $loanTransaction = app(\App\Services\Payroll\GovernmentLoanDeductionService::class)->postDeduction(
            loanId: $loan['loan_id'],
            scheduleId: $loan['schedule_ids'][0],
            employeeId: $this->filer->id,
            year: 2026,
            month: 8,
            cutoff: 2,
            amountCents: (int) round((float) $loanRow->eeamt * 100),
            payrollRunKey: $runKey,
            coverageType: (string) $loanRow->payroll_coverage_type,
            coverageFrom: $loanRow->payroll_coverage_from,
            coverageTo: $loanRow->payroll_coverage_to,
        );

        DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lyr', 2026)->where('lmnth', 8)->where('payprd', 2)
            ->update(['protected_deduction_snapshot' => null]);
        DB::table('payrelease')->where('id', $retentionRow->id)
            ->update(['employee_retention_transaction_id' => $retentionTransaction->id]);
        DB::table('payrelease')->where('id', $loanRow->id)
            ->update(['government_loan_transaction_id' => $loanTransaction->id]);

        return [
            'filters' => $filters,
            'protected' => $protected + ['retention_schedule_id' => $retentionScheduleId],
            'loan' => $loan,
            'retention_transaction_id' => (int) $retentionTransaction->id,
        ];
    }

    /** @param list<array{0:int,1:int,2:int,3:float|int}> $schedules @return array{loan_id:int,schedule_ids:list<int>} */
    private function seedActiveGovernmentLoan(string $reference, float $officialTotal, array $schedules, string $activatedAt = '2026-08-01 08:00:00', ?int $employeeId = null): array
    {
        $employeeId ??= (int) $this->filer->id;
        $agencyId = (int) DB::table('government_loan_agencies')->where('code', 'SSS')->value('id');
        $typeId = (int) DB::table('government_loan_types')->where('government_loan_agency_id', $agencyId)->value('id');
        $loanId = DB::table('government_loans')->insertGetId([
            'employee_id' => $employeeId, 'government_loan_agency_id' => $agencyId,
            'government_loan_type_id' => $typeId, 'application_reference' => $reference,
            'application_date' => '2026-08-01', 'requested_principal' => $officialTotal,
            'filed_at' => '2026-08-01 08:00:00', 'status' => 'active', 'agency_status' => 'approved',
            'approved_principal' => $officialTotal, 'official_total_payable' => $officialTotal,
            'official_monthly_amortization' => $schedules[0][3] * 2, 'frequency' => 'semi_monthly',
            'start_year' => $schedules[0][0], 'start_month' => $schedules[0][1], 'start_cutoff' => $schedules[0][2],
            'planned_end_year' => $schedules[array_key_last($schedules)][0], 'planned_end_month' => $schedules[array_key_last($schedules)][1],
            'planned_end_cutoff' => $schedules[array_key_last($schedules)][2], 'original_cutoff_count' => count($schedules),
            'activated_at' => $activatedAt, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $scheduleIds = [];
        foreach ($schedules as $index => [$year, $month, $cutoff, $amount]) {
            $scheduleIds[] = DB::table('government_loan_schedules')->insertGetId([
                'government_loan_id' => $loanId, 'year' => $year, 'month' => $month, 'cutoff' => $cutoff,
                'scheduled_amount' => $amount, 'monthly_sequence' => intdiv($index, 2) + 1,
                'cutoff_sequence' => $index + 1, 'status' => 'scheduled', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return ['loan_id' => $loanId, 'schedule_ids' => $scheduleIds];
    }

    /** @return array{cash_deduction_id:int,retention_deduction_id:int,retention_setting_id:int,charge_id:int} */
    private function seedProtectedDeductionScenario(float $retentionAmount, float $cashAdvanceAmount, string $referenceNo, ?int $employeeId = null): array
    {
        $employeeId ??= (int) $this->filer->id;
        $retentionDeductionId = (int) DB::table('deduction')->where('code', 'RETENTION_SAVINGS')->value('id');
        $cashAdvanceDeductionId = (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id');
        $requestId = DB::table('employee_retention_requests')->insertGetId([
            'reference_no' => $referenceNo, 'employee_id' => $employeeId, 'request_origin' => 'admin_created',
            'retention_type' => 'mandatory', 'deduction_amount' => $retentionAmount, 'deduction_method' => 'fixed_amount',
            'deduction_frequency' => 'semi_monthly', 'total_amount' => $retentionAmount,
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2, 'end_year' => 2026, 'end_month' => 8,
            'end_pay_period' => 2, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $settingId = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $employeeId, 'retention_request_id' => $requestId, 'deduction_amount' => $retentionAmount,
            'deduction_method' => 'fixed_amount', 'deduction_frequency' => 'semi_monthly', 'status' => 'active',
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2, 'end_year' => 2026, 'end_month' => 8,
            'end_pay_period' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_retention_requests')->where('id', $requestId)->update(['approved_setting_id' => $settingId]);
        DB::table('employee_retention_schedules')->insert([
            'employee_retention_setting_id' => $settingId, 'employee_retention_request_id' => $requestId,
            'installment_sequence' => 1, 'payroll_year' => 2026, 'payroll_month' => 8, 'payroll_period' => 2,
            'deduction_method' => 'fixed_amount', 'scheduled_amount' => $retentionAmount, 'deducted_amount' => 0,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cashAdvanceId = DB::table('cash_advances')->insertGetId([
            'employee_id' => $employeeId, 'requested_amount' => $cashAdvanceAmount, 'approved_amount' => $cashAdvanceAmount,
            'authorized_for_deduction' => true, 'operations_manager_status' => 'approved', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $chargeId = DB::table('employee_account_charges')->insertGetId([
            'employee_id' => $employeeId, 'source_type' => 'cash_advance', 'source_id' => $cashAdvanceId,
            'deduction_id' => $cashAdvanceDeductionId, 'original_amount' => $cashAdvanceAmount, 'approved_amount' => $cashAdvanceAmount,
            'remaining_balance' => $cashAdvanceAmount, 'deduction_per_payroll' => $cashAdvanceAmount, 'number_of_payments' => 1,
            'deduction_frequency' => 'semi_monthly', 'schedule_mode' => 'canonical_cutoff', 'status' => 'approved',
            'authorized_for_deduction' => true, 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('employee_account_charge_schedules')->insert([
            'employee_account_charge_id' => $chargeId, 'installment_sequence' => 1, 'payroll_year' => 2026,
            'payroll_month' => 8, 'payroll_period' => 2, 'scheduled_amount' => $cashAdvanceAmount,
            'normal_amount' => $cashAdvanceAmount, 'deducted_amount' => 0, 'remaining_after' => 0,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [
            'cash_deduction_id' => $cashAdvanceDeductionId,
            'retention_deduction_id' => $retentionDeductionId,
            'retention_setting_id' => $settingId,
            'charge_id' => $chargeId,
        ];
    }

    public function test_government_loan_employee_filing_routes_directly_to_hr_admin(): void
    {
        Auth::login($this->filerAccount);
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $request = Request::create('/employee_page/filling/government-loans', 'POST', [
            'government_loan_agency_id' => $agency->id, 'government_loan_type_id' => $type->id,
            'application_reference' => 'SSS-EMP-001', 'application_date' => '2026-10-01',
            'requested_principal' => '24000.00', 'employee_remarks' => 'Employee filed salary loan',
            'department_approver_employee_id' => $this->fallbackHead->id,
        ]);
        $request->files->set('attachment', \Illuminate\Http\UploadedFile::fake()->create('amortization.pdf', 50, 'application/pdf'));
        $request->setUserResolver(fn () => $this->filerAccount);

        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->store($request);
        $loan = \App\Models\GovernmentLoan::query()->firstOrFail();
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(\App\Models\GovernmentLoan::STATUS_PENDING_ADMIN, $loan->status);
        self::assertNull($loan->department_approver_employee_id);
        self::assertNull($loan->department_approver_source);
        self::assertNull($loan->department_approved_at);
        self::assertSame(0, $loan->transactions()->count());

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        self::assertSame(0, app(\App\Services\Employee\ApprovalNotificationService::class)->pendingApprovalCounts($headAccount)['government_loan_requests']);
    }

    public function test_government_loan_department_approval_and_admin_activation_create_exact_schedule_without_employee_acknowledgment(): void
    {
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $loan = \App\Models\GovernmentLoan::query()->create([
            'employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
            'application_reference'=>'SSS-ACT-001','application_date'=>'2026-10-01','requested_principal'=>'24000.00',
            'filed_at'=>now(),'status'=>\App\Models\GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL,
            'agency_status'=>\App\Models\GovernmentLoan::AGENCY_PENDING,'department_approver_employee_id'=>$this->head->id,
            'department_approver_source'=>DepartmentApproverResolver::SOURCE_ASSIGNMENT,
        ]);
        app(\App\Services\GovernmentLoanApprovalService::class)->approve($loan->id, $this->head);
        self::assertSame(\App\Models\GovernmentLoan::STATUS_PENDING_ADMIN, $loan->refresh()->status);

        $activated = app(\App\Services\GovernmentLoanActivationService::class)->activate($loan->id, [
            'certification_reference'=>'CERT-001',
            'official_loan_reference'=>'SSS-OFFICIAL-001','approved_principal'=>'24000.00','official_total_payable'=>'24000.00',
            'official_monthly_amortization'=>'1000.00','calculator_mode'=>'monthly_amount','frequency'=>'semi_monthly',
            'start_year'=>2026,'start_month'=>10,'start_cutoff'=>1,'fees'=>'0.00','penalties'=>'0.00','prior_balance'=>'0.00',
        ], $this->backOfficeAccount->id);
        self::assertSame(\App\Models\GovernmentLoan::STATUS_ACTIVE, $activated->status);
        self::assertSame($this->backOfficeAccount->id, $activated->activated_by_user_id);
        self::assertSame($this->backOfficeAccount->id, $activated->activatedByUser->id);
        self::assertNull($activated->employer_certified_by_user_id);
        $detailPayload = app(\App\Services\GovernmentLoanQueryService::class)->payload($activated, true);
        self::assertSame($this->backOfficeAccount->fullname, $detailPayload['activated_by_user']);
        self::assertSame($activated->activated_at->format('Y-m-d H:i:s'), $detailPayload['activated_at']);
        self::assertCount(48, $activated->schedules);
        self::assertSame(24000.0, (float) $activated->schedules->sum('scheduled_amount'));
        self::assertSame(500.0, (float) $activated->schedules->first()->scheduled_amount);
        self::assertSame(500.0, (float) $activated->schedules->get(1)->scheduled_amount);
        self::assertSame(0, $activated->transactions()->count());
        self::assertFalse(Schema::hasColumn('government_loans', 'employee_acknowledgment_status'));
    }

    public function test_new_government_loan_filing_requires_a_supporting_document(): void
    {
        Auth::login($this->filerAccount);
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $request = Request::create('/employee_page/filling/government-loans', 'POST', [
            'government_loan_agency_id' => $agency->id,
            'government_loan_type_id' => $type->id,
            'application_date' => '2026-10-01',
            'requested_principal' => '5000.00',
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);

        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->store($request);
            self::fail('A Government Loan filing without a supporting document should be rejected.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('attachment', $exception->errors());
            self::assertSame(0, \App\Models\GovernmentLoan::query()->count());
        }
    }

    public function test_government_loan_filing_accepts_each_supported_attachment_format(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Auth::login($this->filerAccount);
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();

        foreach ([
            ['amortization.pdf', 'application/pdf'],
            ['amortization.jpg', 'image/jpeg'],
            ['amortization.jpeg', 'image/jpeg'],
            ['amortization.png', 'image/png'],
        ] as [$filename, $mime]) {
            $request = Request::create('/employee_page/filling/government-loans', 'POST', [
                'government_loan_agency_id' => $agency->id,
                'government_loan_type_id' => $type->id,
                'application_date' => '2026-10-01',
                'requested_principal' => '5000.00',
            ]);
            $request->files->set('attachment', \Illuminate\Http\UploadedFile::fake()->create($filename, 50, $mime));
            $request->setUserResolver(fn () => $this->filerAccount);

            $response = app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->store($request);
            self::assertSame(200, $response->getStatusCode());
        }

        self::assertSame(4, \App\Models\GovernmentLoanAttachment::query()->count());
    }

    public function test_government_loan_filing_rejects_unsupported_or_oversized_attachments(): void
    {
        Auth::login($this->filerAccount);
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();

        foreach ([
            ['amortization.exe', 'application/octet-stream', 50],
            ['amortization.pdf', 'application/pdf', 10241],
        ] as [$filename, $mime, $size]) {
            $request = Request::create('/employee_page/filling/government-loans', 'POST', [
                'government_loan_agency_id' => $agency->id,
                'government_loan_type_id' => $type->id,
                'application_date' => '2026-10-01',
                'requested_principal' => '5000.00',
            ]);
            $request->files->set('attachment', \Illuminate\Http\UploadedFile::fake()->create($filename, $size, $mime));
            $request->setUserResolver(fn () => $this->filerAccount);

            try {
                app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->store($request);
                self::fail("The attachment {$filename} should be rejected.");
            } catch (\Illuminate\Validation\ValidationException $exception) {
                self::assertArrayHasKey('attachment', $exception->errors());
            }
        }

        self::assertSame(0, \App\Models\GovernmentLoan::query()->count());
    }

    public function test_government_loan_save_processing_omits_browser_agency_fields_and_preserves_history(): void
    {
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $loan = \App\Models\GovernmentLoan::query()->create([
            'employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
            'application_reference'=>'PROCESS-UI-001','application_date'=>'2026-10-01','requested_principal'=>'24000.00',
            'filed_at'=>now(),'status'=>\App\Models\GovernmentLoan::STATUS_PENDING_ADMIN,
            'agency_status'=>\App\Models\GovernmentLoan::AGENCY_APPROVED,'agency_approved_at'=>'2026-09-15 08:00:00',
        ]);
        $terms = [
            'government_loan_id'=>$loan->id,'approved_principal'=>'24000.00','official_total_payable'=>'24000.00',
            'calculator_mode'=>'monthly_amount','official_monthly_amortization'=>'1000.00','coverage_type'=>'cutoff',
            'selected_periods'=>[1,2],'auto_start_period'=>0,'start_month'=>'2026-10','start_pay_period'=>1,
            'planned_end_mode'=>'auto',
        ];

        $response = app(\App\Http\Controllers\Pages\Transactions\GovernmentLoanController::class)
            ->update(Request::create('/transaction/government-loans/'.$loan->id, 'PUT', $terms), $loan->id);

        self::assertSame(200, $response->getStatusCode());
        $saved = $loan->refresh();
        self::assertSame(\App\Models\GovernmentLoan::AGENCY_APPROVED, $saved->agency_status);
        self::assertSame('2026-09-15 08:00:00', $saved->agency_approved_at->format('Y-m-d H:i:s'));
        self::assertSame(24000.0, (float) $saved->requested_principal);
        self::assertSame(24000.0, (float) $saved->approved_principal);
        self::assertSame(24000.0, (float) $saved->official_total_payable);
    }

    public function test_government_loan_attachment_is_privately_stored_with_integrity_metadata(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        Auth::login($this->filerAccount);
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $request = Request::create('/employee_page/filling/government-loans', 'POST', [
            'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,'application_reference'=>'SSS-FILE-001',
            'application_date'=>'2026-10-01','requested_principal'=>'5000.00',
        ]);
        $request->files->set('attachment', \Illuminate\Http\UploadedFile::fake()->create('application.pdf', 50, 'application/pdf'));
        $request->setUserResolver(fn () => $this->filerAccount);
        app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->store($request);
        $attachment = \App\Models\GovernmentLoanAttachment::query()->firstOrFail();
        self::assertSame('employee_application', $attachment->category);
        self::assertSame('application.pdf', $attachment->original_filename);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $attachment->checksum_sha256);
        self::assertStringStartsWith('private/government-loans/', $attachment->storage_path);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($attachment->storage_path);
        $payload = app(\App\Services\GovernmentLoanQueryService::class)->payload(\App\Models\GovernmentLoan::query()->firstOrFail(), true);
        self::assertSame('application.pdf', $payload['attachments'][0]['original_filename']);
        self::assertSame($attachment->id, $payload['attachments'][0]['id']);
    }

    public function test_government_loan_employee_attachment_download_requires_stored_ownership(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $loan = app(\App\Services\GovernmentLoanFilingService::class)->file($this->filer, [
            'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
            'application_reference'=>'SECURE-FILE-001','application_date'=>'2026-10-01','requested_principal'=>'5000.00',
        ], \Illuminate\Http\UploadedFile::fake()->create('secure.pdf', 20, 'application/pdf'), $this->filerAccount->id);
        $attachment = $loan->attachments()->firstOrFail();
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->attachment($loan->id, $attachment->id);
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString($attachment->storage_path, (string) $response->headers->get('content-disposition'));

        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->firstOrFail();
        Auth::login($substituteAccount);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(\App\Http\Controllers\Employee_Pages\EmployeeGovernmentLoanController::class)->attachment($loan->id, $attachment->id);
    }

    public function test_multiple_government_loans_remain_independent_under_phase_four(): void
    {
        $sss = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $pagibig = \App\Models\GovernmentLoanAgency::query()->create(['code'=>'PAGIBIG','name'=>'Pag-IBIG Fund','active'=>true,'display_order'=>20]);
        $sssType = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $sss->id)->firstOrFail();
        $pagibigType = \App\Models\GovernmentLoanType::query()->create(['government_loan_agency_id'=>$pagibig->id,'code'=>'MPL','name'=>'Multi-Purpose Loan','active'=>true]);
        foreach ([[$sss,$sssType,'SSS-MULTI'],[$pagibig,$pagibigType,'PAGIBIG-MULTI']] as [$agency,$type,$reference]) {
            \App\Models\GovernmentLoan::query()->create(['employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,'application_reference'=>$reference,'application_date'=>'2026-10-01','requested_principal'=>'5000.00','filed_at'=>now(),'status'=>'active','agency_status'=>'approved','department_approver_employee_id'=>$this->head->id]);
        }
        self::assertSame(2, \App\Models\GovernmentLoan::query()->where('employee_id', $this->filer->id)->where('status', 'active')->count());
        self::assertSame(0, \App\Models\GovernmentLoanTransaction::query()->count());
        self::assertTrue(Schema::hasColumn('payroll_deduction_arrears', 'government_loan_id'));
        self::assertTrue(Schema::hasColumn('payrelease', 'government_loan_transaction_id'));
    }

    public function test_government_loan_detail_payload_exposes_cutoff_two_schedule_and_exact_reconciliation(): void
    {
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $loan = \App\Models\GovernmentLoan::query()->create([
            'employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
            'application_reference'=>'DETAIL-001','application_date'=>'2026-10-01','requested_principal'=>'24000.00','filed_at'=>now(),
            'status'=>'pending_admin','agency_status'=>'pending','department_approver_employee_id'=>$this->head->id,'department_approved_at'=>now(),
        ]);
        $loan = app(\App\Services\GovernmentLoanActivationService::class)->activate($loan->id, [
            'certification_reference'=>'CERT-DETAIL',
            'official_loan_reference'=>'DETAIL-OFFICIAL','approved_principal'=>'24000.00','official_total_payable'=>'24000.00',
            'official_monthly_amortization'=>'1000.00','calculator_mode'=>'monthly_amount','frequency'=>'semi_monthly',
            'start_year'=>2026,'start_month'=>10,'start_cutoff'=>2,'interest_rate_percent'=>'0','interest_amount'=>'0','fees'=>'0','penalties'=>'0','prior_balance'=>'0',
        ], $this->backOfficeAccount->id);

        $payload = app(\App\Services\GovernmentLoanQueryService::class)->payload($loan, true);
        self::assertSame(500.0, $payload['schedules'][0]['scheduled_amount']);
        self::assertSame('October 2026 - 30th Cut-off', $payload['schedules'][0]['period']);
        self::assertSame(24000.0, $payload['schedule_summary']['total_scheduled']);
        self::assertSame(0.0, $payload['schedule_summary']['difference']);
        self::assertSame(0.0, $payload['amount_paid']);
        self::assertSame(24000.0, $payload['outstanding_balance']);
        self::assertSame(49, $payload['original_cutoff_count']);
        self::assertSame(2028, $payload['planned_end']['year']);
        self::assertSame(10, $payload['planned_end']['month']);
        self::assertSame(2, $payload['planned_end']['cutoff']);
    }

    public function test_government_loan_start_cutoffs_intersect_frequency_with_released_payroll_state(): void
    {
        $service = app(\App\Services\PayrollDeductionScheduleService::class);
        $available = fn (string $frequency) => array_map(
            fn (\App\ValueObjects\PayrollCutoff $cutoff) => $cutoff->cutoff,
            $service->availableCutoffsForEmployee($this->filer->id, 2026, 9, $frequency),
        );
        self::assertSame([1,2], $available('semi_monthly'));
        self::assertSame([1], $available('monthly_first_cutoff'));
        self::assertSame([2], $available('monthly_month_end'));

        DB::table('payrelease')->insert([
            'emid'=>$this->filer->id,'lyr'=>2026,'lmnth'=>9,'payprd'=>1,'payrel'=>1,
            'payroll_coverage_type'=>'custom','payroll_coverage_from'=>'2026-09-03','payroll_coverage_to'=>'2026-09-12',
        ]);
        DB::table('payrelease')->insert([
            'emid'=>$this->filer->id,'lyr'=>2026,'lmnth'=>9,'payprd'=>2,'payrel'=>0,
            'payroll_coverage_type'=>'cutoff',
        ]);
        self::assertSame([2], $available('semi_monthly'));
        self::assertSame([], $available('monthly_first_cutoff'));
        self::assertSame([2], $available('monthly_month_end'));

        DB::table('payrelease')->where('emid',$this->filer->id)->where('lyr',2026)->where('lmnth',9)->where('payprd',2)->update(['payrel'=>1]);
        self::assertSame([], $available('semi_monthly'));
        self::assertSame([], $available('monthly_month_end'));
        try {
            $service->assertAvailableForEmployee($this->filer->id,new \App\ValueObjects\PayrollCutoff(2026,9,1),'semi_monthly');
            self::fail('Both released cutoffs were accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertStringContainsString('Both payroll Cut-offs', $e->errors()['start_cutoff'][0]);
        }

        DB::table('payrelease')->where('emid',$this->filer->id)->where('lyr',2026)->where('lmnth',9)->where('payprd',1)->delete();
        self::assertSame([1], $available('semi_monthly'));
        self::assertSame([1], $available('monthly_first_cutoff'));
        self::assertSame([], $available('monthly_month_end'));
    }

    public function test_government_loan_manual_historical_start_remains_previewable_and_activatable_after_release(): void
    {
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $loan = \App\Models\GovernmentLoan::query()->create([
            'employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
            'application_reference'=>'RELEASE-RACE-001','application_date'=>'2026-09-01','requested_principal'=>'24000.00','filed_at'=>now(),
            'status'=>'pending_admin','agency_status'=>'pending','department_approver_employee_id'=>$this->head->id,'department_approved_at'=>now(),
        ]);
        $scheduleData = [
            'government_loan_id'=>$loan->id,'approved_principal'=>'24000.00','official_total_payable'=>'24000.00','official_monthly_amortization'=>'1000.00',
            'calculator_mode'=>'monthly_amount','coverage_type'=>'cutoff','selected_periods'=>[1,2],'auto_start_period'=>0,
            'start_month'=>'2026-09','start_pay_period'=>1,'planned_end_mode'=>'auto',
        ];
        $previewRequest = Request::create('/transaction/government-loans/preview','POST',$scheduleData);
        $preview = app(\App\Http\Controllers\Pages\Transactions\GovernmentLoanController::class)->preview($previewRequest)->getData(true);
        self::assertSame(48, $preview['data']['cutoff_count']);

        DB::table('payrelease')->insert([
            'emid'=>$this->filer->id,'lyr'=>2026,'lmnth'=>9,'payprd'=>1,'payrel'=>1,
            'payroll_coverage_type'=>'custom','payroll_coverage_from'=>'2026-09-03','payroll_coverage_to'=>'2026-09-12',
        ]);
        $availability = app(\App\Http\Controllers\Pages\Transactions\GovernmentLoanController::class)
            ->availableStartCutoffs(Request::create('/transaction/government-loans/'.$loan->id.'/available-start-cutoffs','GET',[
                'year'=>2026,'month'=>9,'frequency'=>'semi_monthly','employee_id'=>$this->head->id,
            ]),$loan->id)->getData(true)['data'];
        self::assertSame([['cutoff'=>2,'label'=>'30th Cut-off']],$availability['available_cutoffs']);
        self::assertSame([1],$availability['released_cutoffs']);

        $previewAfterRelease = app(\App\Http\Controllers\Pages\Transactions\GovernmentLoanController::class)
            ->preview(Request::create('/transaction/government-loans/preview','POST',$scheduleData))
            ->getData(true);
        self::assertSame(48, $previewAfterRelease['data']['cutoff_count']);

        $updateResponse = app(\App\Http\Controllers\Pages\Transactions\GovernmentLoanController::class)
            ->update(Request::create('/transaction/government-loans/'.$loan->id,'PUT',$scheduleData), $loan->id);
        self::assertSame(200, $updateResponse->getStatusCode());

        $activated = app(\App\Services\GovernmentLoanActivationService::class)
            ->activate($loan->id, $scheduleData, $this->backOfficeAccount->id);
        self::assertSame(\App\Models\GovernmentLoan::STATUS_ACTIVE, $activated->status);
        self::assertSame(\App\Models\GovernmentLoan::AGENCY_APPROVED, $activated->agency_status);
        self::assertCount(48, $activated->schedules);
    }

    public function test_active_government_loans_appear_independently_in_employee_payables_with_zero_paid(): void
    {
        Schema::create('emloan', function (Blueprint $table): void {
            $table->id(); $table->integer('employee'); $table->integer('deduction')->nullable();
            $table->decimal('loanamt', 14, 2)->default(0); $table->decimal('amortization', 14, 2)->default(0);
            $table->unsignedTinyInteger('loanstatus')->default(1);
        });
        $sss = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $sssType = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $sss->id)->firstOrFail();
        $pagibig = \App\Models\GovernmentLoanAgency::query()->create(['code'=>'PAGIBIG-UI','name'=>'Pag-IBIG Fund','active'=>true,'display_order'=>20]);
        $pagibigType = \App\Models\GovernmentLoanType::query()->create(['government_loan_agency_id'=>$pagibig->id,'code'=>'MPL-UI','name'=>'Multi-Purpose Loan','active'=>true]);
        foreach ([[$sss,$sssType,'SSS-PAYABLE','12000.00'],[$pagibig,$pagibigType,'PAGIBIG-PAYABLE','8000.00']] as [$agency,$type,$reference,$total]) {
            $loan = \App\Models\GovernmentLoan::query()->create([
                'employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
                'application_reference'=>$reference,'application_date'=>'2026-10-01','requested_principal'=>$total,'filed_at'=>now(),
                'status'=>'active','agency_status'=>'approved','official_total_payable'=>$total,'official_monthly_amortization'=>'1000.00',
                'frequency'=>'monthly_first_cutoff','start_year'=>2026,'start_month'=>10,'start_cutoff'=>1,
                'planned_end_year'=>2027,'planned_end_month'=>9,'planned_end_cutoff'=>1,'original_month_count'=>12,'original_cutoff_count'=>12,
            ]);
            $loan->schedules()->create(['year'=>2026,'month'=>10,'cutoff'=>1,'scheduled_amount'=>'1000.00','monthly_sequence'=>1,'cutoff_sequence'=>1,'status'=>'scheduled']);
        }
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeePayablesController::class)->list();
        $payload = $response->getData(true);
        $governmentLoans = collect($payload['data'])->where('record_type', 'government_loan')->values();

        self::assertCount(2, $governmentLoans);
        self::assertSame(['Pag-IBIG Fund — Multi-Purpose Loan','Social Security System — Salary Loan'], $governmentLoans->pluck('deduction_name')->all());
        self::assertSame(0.0, (float) $governmentLoans->sum('paid_amount'));
        self::assertSame(20000.0, (float) $governmentLoans->sum('remaining_balance'));
        self::assertSame(0.0, (float) $payload['summary']['total_loan_amount']);
        self::assertSame(20000.0, (float) $payload['summary']['total_government_loan_amount']);
        self::assertSame(20000.0, (float) $payload['summary']['total_payable_amount']);
        self::assertSame(0, \App\Models\GovernmentLoanTransaction::query()->count());
    }

    public function test_employee_payables_summary_reports_legacy_loan_without_government_loan_leakage(): void
    {
        Schema::create('emloan', function (Blueprint $table): void {
            $table->id(); $table->integer('employee'); $table->integer('deduction')->nullable();
            $table->decimal('loanamt', 14, 2)->default(0); $table->decimal('amortization', 14, 2)->default(0);
            $table->unsignedTinyInteger('loanstatus')->default(1);
        });
        Schema::create('emloansched', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('emloan'); $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('lmnth'); $table->unsignedTinyInteger('lperiod');
            $table->decimal('amortization', 14, 2)->default(0);
        });
        $deductionId = (int) DB::table('deduction')->insertGetId(['code'=>'LEGACY-LOAN','name'=>'Legacy Loan']);
        \App\Models\EmLoanModel::query()->create([
            'employee'=>$this->filer->id, 'deduction'=>$deductionId, 'loanamt'=>3000,
            'amortization'=>500, 'loanstatus'=>1,
        ]);

        Auth::login($this->filerAccount);
        $payload = app(\App\Http\Controllers\Employee_Pages\EmployeePayablesController::class)->list()->getData(true);

        self::assertSame(3000.0, (float) $payload['summary']['total_loan_amount']);
        self::assertSame(0.0, (float) $payload['summary']['total_government_loan_amount']);
        self::assertSame(3000.0, (float) $payload['summary']['total_payable_amount']);
        self::assertCount(1, collect($payload['data'])->where('record_type', 'loan'));
        self::assertCount(0, collect($payload['data'])->where('record_type', 'government_loan'));
    }

    public function test_employee_payables_summary_keeps_legacy_and_paid_government_loans_separate(): void
    {
        Schema::create('emloan', function (Blueprint $table): void {
            $table->id(); $table->integer('employee'); $table->integer('deduction')->nullable();
            $table->decimal('loanamt', 14, 2)->default(0); $table->decimal('amortization', 14, 2)->default(0);
            $table->unsignedTinyInteger('loanstatus')->default(1);
        });
        Schema::create('emloansched', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('emloan'); $table->unsignedSmallInteger('lyr');
            $table->unsignedTinyInteger('lmnth'); $table->unsignedTinyInteger('lperiod');
            $table->decimal('amortization', 14, 2)->default(0);
        });
        $governmentLoan = $this->seedActiveGovernmentLoan('PAYABLE-BOTH', 24000, [[2026, 10, 1, 500]]);
        \App\Models\GovernmentLoanTransaction::query()->create([
            'government_loan_id'=>$governmentLoan['loan_id'],
            'government_loan_schedule_id'=>$governmentLoan['schedule_ids'][0],
            'employee_id'=>$this->filer->id, 'year'=>2026, 'month'=>10, 'cutoff'=>1,
            'amount'=>'500.00', 'transaction_type'=>\App\Models\GovernmentLoanTransaction::TYPE_DEDUCTION,
            'payroll_run_key'=>'payables-summary-paid', 'coverage_type'=>'cutoff',
            'balance_after'=>'23500.00', 'idempotency_key'=>hash('sha256', 'payables-summary-paid'),
        ]);

        Auth::login($this->filerAccount);
        $controller = app(\App\Http\Controllers\Employee_Pages\EmployeePayablesController::class);
        $governmentOnly = $controller->list()->getData(true);
        self::assertSame(0.0, (float) $governmentOnly['summary']['total_loan_amount']);
        self::assertSame(24000.0, (float) $governmentOnly['summary']['total_government_loan_amount']);
        self::assertSame(24000.0, (float) $governmentOnly['summary']['total_payable_amount']);

        $deductionId = (int) DB::table('deduction')->insertGetId(['code'=>'LEGACY-BOTH','name'=>'Legacy Loan']);
        \App\Models\EmLoanModel::query()->create([
            'employee'=>$this->filer->id, 'deduction'=>$deductionId, 'loanamt'=>3000,
            'amortization'=>500, 'loanstatus'=>1,
        ]);
        $payload = $controller->list()->getData(true);

        self::assertSame(3000.0, (float) $payload['summary']['total_loan_amount']);
        self::assertSame(24000.0, (float) $payload['summary']['total_government_loan_amount']);
        self::assertSame(27000.0, (float) $payload['summary']['total_payable_amount']);
        self::assertSame(500.0, (float) $payload['summary']['total_paid']);
        self::assertSame(26500.0, (float) $payload['summary']['remaining_balance']);
        self::assertCount(1, collect($payload['data'])->where('record_type', 'loan'));
        self::assertCount(1, collect($payload['data'])->where('record_type', 'government_loan'));

        DB::table('government_loans')->where('id', $governmentLoan['loan_id'])->update(['status'=>'completed', 'completed_at'=>now()]);
        $completed = $controller->list()->getData(true);
        self::assertSame(3000.0, (float) $completed['summary']['total_loan_amount']);
        self::assertSame(24000.0, (float) $completed['summary']['total_government_loan_amount']);
        self::assertCount(1, collect($completed['data'])->where('record_type', 'government_loan')->where('status', 'completed'));
    }

    public function test_government_loan_inactive_or_cross_agency_type_is_rejected(): void
    {
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $other = \App\Models\GovernmentLoanAgency::query()->create(['code'=>'PAGIBIG','name'=>'Pag-IBIG Fund','active'=>true]);
        $type = \App\Models\GovernmentLoanType::query()->create(['government_loan_agency_id'=>$other->id,'code'=>'MPL','name'=>'Multi-Purpose Loan','active'=>true]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Services\GovernmentLoanFilingService::class)->file($this->filer, [
            'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,
            'application_date'=>'2026-10-01','requested_principal'=>'5000.00',
        ], null, $this->filerAccount->id);
    }

    public function test_government_loan_activation_uses_canonical_agency_transition_and_blocks_duplicates(): void
    {
        $agency = \App\Models\GovernmentLoanAgency::query()->where('code', 'SSS')->firstOrFail();
        $type = \App\Models\GovernmentLoanType::query()->where('government_loan_agency_id', $agency->id)->firstOrFail();
        $loan = \App\Models\GovernmentLoan::query()->create(['employee_id'=>$this->filer->id,'government_loan_agency_id'=>$agency->id,'government_loan_type_id'=>$type->id,'application_date'=>'2026-10-01','requested_principal'=>'1000.00','filed_at'=>now(),'status'=>'pending_admin','agency_status'=>'pending','department_approver_employee_id'=>$this->head->id,'department_approved_at'=>now()]);
        $base = ['certification_reference'=>'CERT-X','approved_principal'=>'1000.00','official_total_payable'=>'1000.00','official_monthly_amortization'=>'1000.00','calculator_mode'=>'monthly_amount','frequency'=>'monthly_first_cutoff','start_year'=>2026,'start_month'=>10,'start_cutoff'=>1];
        app(\App\Services\GovernmentLoanActivationService::class)->activate($loan->id, $base, $this->backOfficeAccount->id);
        self::assertSame(1, $loan->schedules()->count());
        self::assertSame(\App\Models\GovernmentLoan::AGENCY_APPROVED, $loan->refresh()->agency_status);
        self::assertNotNull($loan->agency_approved_at);
        $originalActivation = $loan->refresh()->only(['activated_at', 'activated_by_user_id']);
        try { app(\App\Services\GovernmentLoanActivationService::class)->activate($loan->id, $base, $this->backOfficeAccount->id); self::fail('Duplicate activation succeeded.'); }
        catch (\Illuminate\Validation\ValidationException) { self::assertSame(1, $loan->schedules()->count()); }
        $afterDuplicate = $loan->refresh();
        self::assertSame($originalActivation['activated_at']->toDateTimeString(), $afterDuplicate->activated_at->toDateTimeString());
        self::assertSame($originalActivation['activated_by_user_id'], $afterDuplicate->activated_by_user_id);
    }

    public function test_run_aware_account_charge_remains_eligible_for_its_custom_payroll_coverage(): void
    {
        $charge = \App\Models\EmployeeAccountCharge::create([
            'employee_id' => $this->filer->id,
            'source_type' => \App\Models\EmployeeAccountCharge::SOURCE_OTHER,
            'deduction_id' => (int) DB::table('deduction')->where('code', 'CASH_ADVANCE')->value('id'),
            'original_amount' => 600,
            'approved_amount' => 600,
            'remaining_balance' => 600,
            'deduction_per_payroll' => 600,
            'number_of_payments' => 1,
            'start_deduction_date' => '2026-08-01',
            'deduction_interval_days' => 15,
            'deduction_frequency' => 'semi_monthly',
            'schedule_mode' => 'run_aware',
            'status' => \App\Models\EmployeeAccountCharge::STATUS_APPROVED,
            'authorized_for_deduction' => true,
            'approved_at' => '2026-08-01 08:00:00',
        ]);

        $rows = app(\App\Services\Payroll\EmployeeAccountChargeDeductionService::class)
            ->dueRowsForEmployee(
                employeeId: $this->filer->id,
                month: 8,
                year: 2026,
                period: 1,
                coverageType: 'custom',
                coverageFrom: '2026-08-01',
                coverageTo: '2026-08-15',
                projectedNetBeforeCashAdvance: 5000,
                grossEarnings: 10000,
                payrollRunKey: 'custom-2026-08-01-2026-08-15'
            );

        self::assertCount(1, $rows);
        self::assertSame($charge->id, $rows[0]->employee_account_charge_id);
        self::assertSame(600.0, $rows[0]->amount);
        $schedule = $charge->schedules()->sole();
        self::assertSame('2026-08-15', $schedule->scheduled_deduction_date->toDateString());
        self::assertNull($schedule->payroll_period);
    }

    public function test_cash_advance_rounding_and_delayed_approval_recompute_amortization(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 5, 10, 0, 0, 'Asia/Manila'));
        $cashAdvance = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 10000, 'authorized_for_deduction' => true,
            'requires_manager_approval' => true, 'operations_manager_status' => 'approved', 'status' => 'pending',
        ]);
        DB::table('payrelease')->where('emid', $this->filer->id)->update(['payrel' => 1]);
        $charge = app(\App\Services\EmployeeAccountChargeService::class)->approveCashAdvance($cashAdvance, [
            'approved_amount' => 10000, 'deduction_frequency' => 'semi_monthly',
            'end_year' => 2026, 'end_month' => 9, 'end_pay_period' => 2,
        ], $this->backOfficeAccount->id);

        self::assertSame(2, $charge->start_pay_period);
        self::assertSame(3, $charge->number_of_payments);
        self::assertSame(3333.33, (float) $charge->schedules[0]->scheduled_amount);
        self::assertSame(3333.34, (float) $charge->schedules[2]->scheduled_amount);
        self::assertSame(10000.0, round($charge->schedules->sum('scheduled_amount'), 2));
        self::assertSame(3333.33, (float) $charge->deduction_per_payroll);
    }

    public function test_cash_advance_supports_all_canonical_frequencies_and_rejects_missing_schedule_anchor(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 5, 10, 0, 0, 'Asia/Manila'));
        foreach ([
            ['semi_monthly', 9, 2, ['2026-08-1', '2026-08-2', '2026-09-1', '2026-09-2']],
            ['monthly_first_cutoff', 10, 1, ['2026-08-1', '2026-09-1', '2026-10-1']],
            ['monthly_month_end', 10, 2, ['2026-08-2', '2026-09-2', '2026-10-2']],
        ] as $index => [$frequency, $endMonth, $endCutoff, $expected]) {
            $cashAdvance = CashAdvance::create([
                'employee_id' => $this->filer->id, 'requested_amount' => 1200 + $index,
                'authorized_for_deduction' => true, 'requires_manager_approval' => true,
                'operations_manager_status' => 'approved', 'status' => 'pending',
            ]);
            $charge = app(\App\Services\EmployeeAccountChargeService::class)->approveCashAdvance($cashAdvance, [
                'approved_amount' => 1200 + $index, 'deduction_frequency' => $frequency,
                'end_year' => 2026, 'end_month' => $endMonth, 'end_pay_period' => $endCutoff,
            ], $this->backOfficeAccount->id);
            self::assertSame($expected, $charge->schedules->map(fn ($row) => sprintf('%04d-%02d-%d', $row->payroll_year, $row->payroll_month, $row->payroll_period))->all());
        }

        $invalid = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 500, 'authorized_for_deduction' => true,
            'requires_manager_approval' => true, 'operations_manager_status' => 'approved', 'status' => 'pending',
        ]);
        try {
            app(\App\Services\EmployeeAccountChargeService::class)->approveCashAdvance($invalid, [
                'approved_amount' => 500, 'deduction_frequency' => 'semi_monthly',
                'end_year' => 2026, 'end_month' => 7, 'end_pay_period' => 2,
            ], $this->backOfficeAccount->id);
            self::fail('Cash Advance accepted an End cutoff before its automatic Start cutoff.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('end_pay_period', $e->errors());
        }

        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        $noHistory = CashAdvance::create([
            'employee_id' => $this->filer->id, 'requested_amount' => 500, 'authorized_for_deduction' => true,
            'requires_manager_approval' => true, 'operations_manager_status' => 'approved', 'status' => 'pending',
        ]);
        $noHistoryCharge = app(\App\Services\EmployeeAccountChargeService::class)->approveCashAdvance($noHistory, [
            'approved_amount' => 500, 'deduction_frequency' => 'semi_monthly',
            'end_year' => 2026, 'end_month' => 12, 'end_pay_period' => 2,
        ], $this->backOfficeAccount->id);
        self::assertSame('2026-08-1', sprintf('%04d-%02d-%d', $noHistoryCharge->start_year, $noHistoryCharge->start_month, $noHistoryCharge->start_pay_period));
        self::assertSame(4, \App\Models\EmployeeAccountCharge::query()->count());
    }

    public function test_cash_advance_start_advances_past_released_custom_coverage_post_period(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 20, 10, 0, 0, 'Asia/Manila'));
        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        DB::table('payrelease')->insert([
            'emid' => $this->filer->id, 'payid' => 1, 'paytype' => 1,
            'lmnth' => 8, 'lyr' => 2026, 'payprd' => 2, 'payrel' => 1,
            'payroll_coverage_type' => 'custom',
            'payroll_coverage_from' => '2026-08-12', 'payroll_coverage_to' => '2026-08-27',
        ]);

        foreach ([
            ['semi_monthly', '2026-09-1'],
            ['monthly_first_cutoff', '2026-09-1'],
            ['monthly_month_end', '2026-09-2'],
        ] as $index => [$frequency, $expected]) {
            $cashAdvance = CashAdvance::create([
                'employee_id' => $this->filer->id, 'requested_amount' => 600 + $index,
                'authorized_for_deduction' => true, 'requires_manager_approval' => true,
                'operations_manager_status' => 'approved', 'status' => 'pending',
            ]);
            $charge = app(\App\Services\EmployeeAccountChargeService::class)->approveCashAdvance($cashAdvance, [
                'approved_amount' => 600 + $index, 'deduction_frequency' => $frequency,
                'end_year' => 2026, 'end_month' => 10,
                'end_pay_period' => $frequency === 'monthly_first_cutoff' ? 1 : 2,
            ], $this->backOfficeAccount->id);

            self::assertSame($expected, sprintf('%04d-%02d-%d', $charge->start_year, $charge->start_month, $charge->start_pay_period));
        }
    }

    public function test_retention_stop_cancels_all_future_canonical_schedules(): void
    {
        $request = app(\App\Services\RetentionRequestService::class)->createRequest($this->filer, [
            'request_origin' => 'employee_filed', 'retention_type' => 'discretionary',
            'deduction_method' => 'fixed_amount', 'deduction_amount' => 200,
            'deduction_frequency' => 'semi_monthly', 'end_year' => 2026, 'end_month' => 9,
            'end_pay_period' => 2, 'purpose' => 'Stop canonical schedule',
            'operations_manager_employee_id' => $this->head->id,
            'department_approver_employee_id' => $this->head->id, 'department_approver_source' => 'head',
        ]);
        $request->update(['status' => 'approved']);
        $setting = app(\App\Services\RetentionPayrollSyncService::class)
            ->createActiveSettingFromApprovedRequest($request->fresh(), $this->backOfficeAccount->id);
        $stop = app(\App\Services\RetentionStopService::class)->create($this->filer->id, $setting->id, 'Stop future deductions', $this->filerAccount->id);
        $stop = app(\App\Services\RetentionStopService::class)->managerApprove($stop, $this->head->id, $this->filerAccount->id);
        app(\App\Services\RetentionStopService::class)->hrApprove($stop, $this->backOfficeAccount->id);

        self::assertSame('stopped', $setting->fresh()->status);
        self::assertSame(0, $setting->schedules()->whereIn('status', ['pending', 'reversed'])->count());
        self::assertSame($setting->schedules()->count(), $setting->schedules()->where('status', 'cancelled')->count());
        self::assertCount(0, app(\App\Services\Payroll\EmployeeRetentionDeductionService::class)
            ->dueRowsForEmployee($this->filer->id, 8, 2026, 1, null, 'cutoff', 10000));
    }

    public function test_retention_withdrawal_snapshots_canonical_authorization_schedule(): void
    {
        $settingId = $this->ensureRetentionBalance($this->filer);
        DB::table('employee_retention_settings')->where('id', $settingId)->update([
            'start_year' => 2026, 'start_month' => 8, 'start_pay_period' => 2,
            'end_year' => 2026, 'end_month' => 12, 'end_pay_period' => 2,
        ]);
        Auth::login($this->filerAccount);
        app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)
            ->store($this->withdrawalRequest());
        $withdrawal = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();

        self::assertSame(2026, $withdrawal->snapshot_start_year);
        self::assertSame(8, $withdrawal->snapshot_start_month);
        self::assertSame(2, $withdrawal->snapshot_start_pay_period);
        self::assertSame(2026, $withdrawal->snapshot_end_year);
        self::assertSame(12, $withdrawal->snapshot_end_month);
        self::assertSame(2, $withdrawal->snapshot_end_pay_period);
    }

    public function test_canonical_retention_migration_rolls_back_and_reapplies_without_rewriting_existing_rows(): void
    {
        $legacyId = DB::table('employee_retention_requests')->insertGetId([
            'employee_id' => $this->filer->id, 'request_origin' => 'admin_created',
            'retention_type' => 'mandatory', 'purpose' => 'Pre-migration row', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $legacyHeadId = (int) DB::table('comoffice')->where('id', $this->department->id)->value('headid');
        $migration = require database_path('migrations/2026_08_25_000003_add_canonical_cutoff_scheduling_to_retention.php');

        $migration->down();
        self::assertFalse(Schema::hasColumn('employee_retention_requests', 'deduction_method'));
        self::assertFalse(Schema::hasTable('employee_retention_schedules'));
        self::assertSame('Pre-migration row', DB::table('employee_retention_requests')->where('id', $legacyId)->value('purpose'));
        self::assertSame($legacyHeadId, (int) DB::table('comoffice')->where('id', $this->department->id)->value('headid'));

        $migration->up();
        self::assertTrue(Schema::hasColumn('employee_retention_requests', 'deduction_method'));
        self::assertTrue(Schema::hasColumn('employee_retention_withdrawal_requests', 'snapshot_end_pay_period'));
        self::assertTrue(Schema::hasTable('employee_retention_schedules'));
        self::assertNotEmpty(DB::select("SHOW INDEX FROM employee_retention_schedules WHERE Key_name = 'ersched_setting_period_unique'"));
        self::assertNotEmpty(DB::select("SHOW INDEX FROM employee_account_charge_schedules WHERE Key_name = 'eac_schedule_canonical_period_unique'"));
        self::assertSame('Pre-migration row', DB::table('employee_retention_requests')->where('id', $legacyId)->value('purpose'));
        self::assertSame($legacyHeadId, (int) DB::table('comoffice')->where('id', $this->department->id)->value('headid'));
    }

    public function test_position_normalization_migration_preserves_legacy_text_and_safely_backfills_master_ids(): void
    {
        $migration = require database_path('migrations/2026_08_26_000004_normalize_muser_positions.php');
        $migration->down();

        $payrollPositionId = DB::table('emposition')->insertGetId(['title' => 'Payroll Associate']);
        $this->head->update(['empos' => $payrollPositionId, 'designation' => (string) $payrollPositionId]);
        $this->substitute->update(['empos' => null, 'designation' => null]);
        $this->fallbackHead->update(['empos' => null, 'designation' => 'Legacy Driver']);

        $employeeUserId = DB::table('muser')->insertGetId([
            'employee_id' => $this->head->id, 'account_context' => 'employee',
            'username' => 'migration-linked-existing', 'position' => 'Conflicting Legacy Title',
        ]);
        $alignedUserId = DB::table('muser')->insertGetId([
            'employee_id' => $this->substitute->id, 'account_context' => 'employee',
            'username' => 'migration-linked-empty', 'position' => 'New Operations Role',
        ]);
        $reusedUserId = DB::table('muser')->insertGetId([
            'account_context' => 'back_office', 'username' => 'migration-reuse',
            'position' => '  payroll   associate  ',
        ]);
        $blankUserId = DB::table('muser')->insertGetId([
            'account_context' => 'back_office', 'username' => 'migration-blank', 'position' => null,
        ]);
        DB::table('muser')->insertGetId([
            'employee_id' => $this->fallbackHead->id, 'account_context' => 'employee',
            'username' => 'migration-linked-conflict', 'position' => 'New Operations Role',
        ]);

        $migration->up();

        self::assertSame($payrollPositionId, (int) DB::table('muser')->where('id', $employeeUserId)->value('position_id'));
        self::assertSame('Conflicting Legacy Title', DB::table('muser')->where('id', $employeeUserId)->value('position'));
        self::assertSame($payrollPositionId, (int) DB::table('muser')->where('id', $reusedUserId)->value('position_id'));
        self::assertNull(DB::table('muser')->where('id', $blankUserId)->value('position_id'));

        $createdPositionId = (int) DB::table('muser')->where('id', $alignedUserId)->value('position_id');
        self::assertSame('New Operations Role', DB::table('emposition')->where('id', $createdPositionId)->value('title'));
        self::assertSame($createdPositionId, (int) $this->substitute->fresh()->empos);
        self::assertSame((string) $createdPositionId, $this->substitute->fresh()->designation);
        self::assertNull($this->fallbackHead->fresh()->empos);
        self::assertSame('Legacy Driver', $this->fallbackHead->fresh()->designation);

        $migration->down();
        self::assertFalse(Schema::hasColumn('muser', 'position_id'));
        self::assertSame('  payroll   associate  ', DB::table('muser')->where('id', $reusedUserId)->value('position'));
        $migration->up();
        self::assertTrue(Schema::hasColumn('muser', 'position_id'));
        self::assertSame(1, DB::table('emposition')->whereRaw('LOWER(title) = ?', ['new operations role'])->count());
    }

    public function test_employee_retention_preview_supports_all_frequencies_and_no_history_uses_filing_window(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 8, 5, 10, 0, 0, 'Asia/Manila'));
        Auth::login($this->filerAccount);
        $controller = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class);
        foreach ([
            ['semi_monthly', 9, 2, 4],
            ['monthly_first_cutoff', 10, 1, 3],
            ['monthly_month_end', 10, 2, 3],
        ] as [$frequency, $endMonth, $endCutoff, $expectedCount]) {
            $request = Request::create('/employee/retention/preview', 'POST', [
                'deduction_method' => 'fixed_amount', 'deduction_amount' => 200,
                'deduction_frequency' => $frequency, 'end_year' => 2026,
                'end_month' => $endMonth, 'end_pay_period' => $endCutoff,
            ]);
            $request->setUserResolver(fn () => $this->filerAccount);
            $payload = $controller->preview($request)->getData(true)['data'];
            self::assertSame($expectedCount, $payload['schedule_count']);
            self::assertSame($expectedCount * 200.0, (float) $payload['calculated_total']);
        }

        DB::table('payrelease')->where('emid', $this->filer->id)->delete();
        $request = Request::create('/employee/retention/preview', 'POST', [
            'deduction_method' => 'fixed_amount', 'deduction_amount' => 200,
            'deduction_frequency' => 'semi_monthly', 'end_year' => 2026,
            'end_month' => 12, 'end_pay_period' => 2,
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);
        $payload = $controller->preview($request)->getData(true)['data'];
        self::assertSame(['year' => 2026, 'month' => 8, 'cutoff' => 1, 'label' => 'August 2026 — 15th Cut-off'], $payload['start']);
        self::assertSame(10, $payload['schedule_count']);
    }

    private function seedFixtures(): void
    {
        $branchId = DB::table('combranch')->insertGetId(['code' => 'MAIN', 'name' => 'Main']);
        $this->head = $this->employee('Head', 1);
        $this->substitute = $this->employee('Substitute', 1);
        $this->fallbackHead = $this->employee('Fallback', 1);
        $this->filer = $this->employee('Filer', 1);
        $this->department = DepartmentModel::create(['name' => 'Primary', 'department_head_employee_id' => $this->head->id, 'substitute_head_employee_id' => $this->substitute->id, 'headid' => 9001]);
        DepartmentModel::create(['name' => 'Fallback', 'department_head_employee_id' => $this->fallbackHead->id]);
        $this->filer->update(['dept' => $this->department->id, 'branch' => $branchId]);
        $this->head->update(['dept' => $this->department->id, 'branch' => $branchId]);
        $this->substitute->update(['dept' => $this->department->id, 'branch' => $branchId]);
        foreach (range(1, 7) as $day) {
            DB::table('emsched')->insert([
                'emid' => $this->filer->id,
                'sday' => $day,
                'sinam' => '08:00',
                'soutam' => '12:00',
                'sinpm' => '13:00',
                'soutpm' => '17:00',
                'effective_date' => '2020-01-01',
            ]);
        }
        DB::table('emleaverec')->insert([
            'emid' => $this->filer->dtrid,
            'yrleave' => now()->year,
            'remvleave' => 10,
            'remsleave' => 10,
            'vacleave' => 0,
            'sickleave' => 0,
            'montheffect' => 1,
        ]);
        $this->fallbackHead->update(['dept' => $this->department->id, 'branch' => $branchId]);
        $this->roleAndPermissions();
        $this->filerAccount = $this->account($this->filer);
        $this->account($this->head);
        $this->account($this->substitute);
        $this->account($this->fallbackHead);
        $this->backOfficeAccount = $this->account($this->fallbackHead, UserModel::CONTEXT_BACK_OFFICE, 'bo');
        DB::table('department_approver_assignments')->insert([
            ['branch_id' => $branchId, 'department_id' => $this->department->id, 'approver_employee_id' => $this->head->id, 'priority' => 1, 'effective_from' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()],
            ['branch_id' => $branchId, 'department_id' => $this->department->id, 'approver_employee_id' => $this->substitute->id, 'priority' => 2, 'effective_from' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()],
            ['branch_id' => $branchId, 'department_id' => $this->department->id, 'approver_employee_id' => $this->fallbackHead->id, 'priority' => 3, 'effective_from' => '2020-01-01', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $salaryGradeId = DB::table('salarygrade')->insertGetId(['sgamount' => 20000, 'sghalf' => 10000, 'dayamt' => 1000]);
        DB::table('emsalary')->insert([
            ['emid' => $this->head->id, 'salid' => $salaryGradeId, 'emstat' => 0, 'salary' => 20000],
            ['emid' => $this->substitute->id, 'salid' => $salaryGradeId, 'emstat' => 0, 'salary' => 20000],
            ['emid' => $this->fallbackHead->id, 'salid' => $salaryGradeId, 'emstat' => 0, 'salary' => 20000],
            ['emid' => $this->filer->id, 'salid' => $salaryGradeId, 'emstat' => 0, 'salary' => 20000],
        ]);
        DB::table('deduction')->insert([
            ['code' => 'CASH_ADVANCE', 'name' => 'Cash Advance/Bale Deduction'],
            ['code' => 'RETENTION_SAVINGS', 'name' => 'Retention / Employee Savings'],
        ]);
    }

    private function revokeAtdPermissions(): void
    {
        $role = Role::query()->where('name', 'employee')->firstOrFail();

        foreach ([
            'employee retention approvals view',
            'employee retention approvals approve',
            'employee retention approvals reject',
            'employee general charge approvals view',
            'employee general charge approvals approve',
            'employee general charge approvals reject',
        ] as $permissionName) {
            $permission = Permission::query()->where('name', $permissionName)->first();

            if ($permission) {
                $role->revokePermissionTo($permission);
            }
        }
    }

    private function employee(string $name, int $active): EmployeeModel
    {
        $employee = EmployeeModel::create(['ecode' => 'T'.bin2hex(random_bytes(3)), 'fname' => $name, 'lname' => 'Test', 'emrem' => $active]);
        $employee->update(['dtrid' => $employee->id]);
        DB::table('payrelease')->insert([
            'emid' => $employee->id,
            'lmnth' => 8,
            'lyr' => 2026,
            'payprd' => 1,
            'payrel' => 0,
            'payroll_coverage_type' => 'cutoff',
        ]);
        return $employee->fresh();
    }

    private function account(EmployeeModel $employee, string $context = UserModel::CONTEXT_EMPLOYEE, string $prefix = 'u'): UserModel
    {
        $account = UserModel::create(['employee_id' => $employee->id, 'account_context' => $context, 'username' => $prefix.$employee->id, 'uname' => $prefix.$employee->id, 'fullname' => $employee->fname, 'position' => '', 'spassword' => bcrypt('secret')]);
        $account->assignRole(Role::query()->where('name', 'employee')->firstOrFail());
        return $account;
    }

    private function roleAndPermissions(): void
    {
        $role = Role::create(['name' => 'employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        foreach ([
            'approval',
            'operations manager cash advance approvals approve',
            'operations manager cash advance approvals view',
            'employee government loan filing',
            'employee government loan view',
            'employee government loan approvals view',
            'employee government loan approvals approve',
            'employee government loan approvals reject',
            'transaction government loan manage',
            'employee cash advance filing',
            'create employee leave',
            'employee approval official business',
            'view approval official business',
            'transaction official business',
            'employee approval leave',
            'view approval leave',
            'employee travel pass approvals approve',
            'employee travel pass approvals view',
            'employee approval travel order',
            'view approval travel order',
            'employee filling travel order',
            'employee approval overtime request',
            'view approval overtime request',
            'employee filling overtime request',
            'view employee overtime claim',
            'claim employee overtime claim',
            'employee approval overtime claim',
            'employee retention filing',
            'employee retention approvals view',
            'employee general charge approvals view',
            'employee general charge approvals approve',
            'employee general charge approvals reject',
            'employee retention withdrawal filing',
            'operations manager retention approvals view',
            'operations manager retention approvals approve',
            'operations manager retention withdrawal approvals view',
            'operations manager retention withdrawal approvals approve',
            'employee service charge approval approve',
            'employee service charge approval view',
            'create department',
            'update department',
            'view department',
        ] as $name) {
            $permission = Permission::create(['name' => $name, 'guard_name' => 'web', 'permission_context' => 'employee', 'fname' => $name, 'group' => 'test', 'sub_group' => 'test', 'sub_name' => 'test']);
            $role->givePermissionTo($permission);
        }
    }

    private function leave(EmployeeModel $employee, string $from, string $to, int $apprec, int $hrrev, ?int $rem): void
    {
        $leave = DB::table('leavefile')->insertGetId(['emid' => $employee->id, 'dincfdate' => $from, 'dinctdate' => $to, 'apprec' => $apprec, 'hrrev' => $hrrev]);
        DB::table('leavehrapp')->insert(['leavefile' => $leave, 'rem' => $rem]);
    }

    private function leaveStoreRequest(?int $manipulatedApprover = null, ?string $requestedDate = null, ?string $toDate = null, ?UserModel $account = null): Request
    {
        $date = $requestedDate ?? now()->addDay()->toDateString();
        $account ??= $this->filerAccount;
        $request = Request::create('/employee/leave/store', 'POST', [
            'filing_date' => now()->toDateString(),
            'leave_type' => 'Vacation Leave',
            'nwd' => 1,
            'inclusive_from' => $date,
            'inclusive_to' => $toDate ?? $date,
            'purpose' => 'Leave integration test',
            'commutation' => 'Not Requested',
            'apply_vl' => 1,
            'apply_sl' => 0,
            'department_approver_employee_id' => $manipulatedApprover,
        ]);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function officialBusinessRequest(?int $approver = null, ?string $from = null, ?string $to = null, ?UserModel $account = null): Request
    {
        $from ??= now()->addDay()->toDateString();
        $to ??= $from;
        $account ??= $this->filerAccount;
        $request = Request::create('/employee/official-business/store', 'POST', [
            'filing_date' => now()->toDateString(),
            'purpose' => 'Official business integration test',
            'destination_from' => 'Manila',
            'destination' => 'Quezon City',
            'travel_from' => $from,
            'travel_to' => $to,
            'am_in' => '08:00',
            'am_out' => '12:00',
            'pm_in' => '13:00',
            'pm_out' => '17:00',
            'noted_by_id' => $approver,
            'department_approver_employee_id' => $approver,
        ]);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function officialBusinessBackOfficeRequest(int $employeeId, ?int $approver = null, ?string $from = null, ?string $to = null): Request
    {
        $from ??= now()->addDay()->toDateString();
        $to ??= $from;
        $request = Request::create('/transaction/dtr-filling/official-business/store', 'POST', [
            'employee_id' => $employeeId,
            'filing_date' => now()->toDateString(),
            'purpose' => 'Back Office official business integration test',
            'destination_from' => 'Manila',
            'destination' => 'Pasig',
            'travel_from' => $from,
            'travel_to' => $to,
            'am_in' => '08:00',
            'am_out' => '12:00',
            'pm_in' => '13:00',
            'pm_out' => '17:00',
            'noted_by_id' => $approver,
            'department_approver_employee_id' => $approver,
        ]);
        $request->setUserResolver(fn () => $this->backOfficeAccount);
        return $request;
    }

    private function travelPassRequest(?int $approver = null, ?string $date = null, ?UserModel $account = null, ?int $driverId = null): Request
    {
        $account ??= $this->filerAccount;
        $date ??= now()->addDay()->toDateString();
        $request = Request::create('/employee/travel-pass/store', 'POST', [
            'operations_manager_employee_id' => $this->substitute->id,
            'department_approver_employee_id' => $approver,
            'driver_employee_id' => $driverId ?? $this->fallbackHead->id,
            'vehicle_plate' => 'ABC-1234',
            'travel_date' => $date,
            'time_out' => '08:00',
            'time_in' => '17:00',
            'purpose' => 'Travel Pass integration test',
            'allowance_type' => 'none',
            'passengers' => [['employee_id' => $this->filer->id, 'name' => $this->filer->full_name]],
        ]);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function travelOrderRequest(?int $approver = null, ?string $from = null, ?string $to = null, ?UserModel $account = null, ?int $approvedBy = null): Request
    {
        $from ??= now()->addDay()->toDateString();
        $to ??= $from;
        $account ??= $this->filerAccount;
        $request = Request::create('/employee/travel-order/store', 'POST', [
            'filing_date' => now()->toDateString(),
            'purpose' => 'Travel Order integration test',
            'travel_from' => $from,
            'travel_to' => $to,
            'am_in' => '08:00',
            'am_out' => '12:00',
            'pm_in' => '13:00',
            'pm_out' => '17:00',
            'checked_by_id' => $approver,
            'department_approver_employee_id' => $approver,
            'approved_by_id' => $approvedBy ?? $this->fallbackHead->id,
            'allowance_type' => 'none',
        ]);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function travelOrderBackOfficeRequest(int $employeeId, ?int $approver = null, ?string $from = null, ?string $to = null): Request
    {
        $from ??= now()->addDay()->toDateString();
        $to ??= $from;
        $request = Request::create('/transaction/dtr-filling/travel-order/store', 'POST', [
            'employee_id' => $employeeId,
            'filing_date' => now()->toDateString(),
            'purpose' => 'Back Office Travel Order integration test',
            'date_from' => $from,
            'date_to' => $to,
            'am_in' => '08:00',
            'am_out' => '12:00',
            'pm_in' => '13:00',
            'pm_out' => '17:00',
            'checked_by_id' => $approver,
            'department_approver_employee_id' => $approver,
            'approved_by_id' => $this->fallbackHead->id,
            'allowance_type' => 'none',
        ]);
        $request->setUserResolver(fn () => $this->backOfficeAccount);
        return $request;
    }

    private function overtimeRequest(?int $approver = null, ?string $date = null, ?UserModel $account = null, ?int $finalApprover = null, ?int $hrApprover = null): Request
    {
        $date ??= now()->addDay()->toDateString();
        $account ??= $this->filerAccount;
        $payload = [
            'filing_date' => now()->toDateString(),
            'purpose' => 'Overtime integration test',
            'inclusive_from' => $date,
            'inclusive_to' => $date,
            'ot_segments' => [['start' => $date.' 18:00:00', 'end' => $date.' 20:00:00']],
            'target_accomplishment' => 'Integration testing',
            'department_approver_employee_id' => $approver,
        ];
        if ($hrApprover !== null) {
            $payload['hrad_id'] = $hrApprover;
        }
        if ($finalApprover !== null) {
            $payload['approved_by_id'] = $finalApprover;
        }
        $request = Request::create('/employee/overtime-request/store', 'POST', $payload);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function retentionRequest(?int $approver = null, ?UserModel $account = null): Request
    {
        $account ??= $this->filerAccount;
        $request = Request::create('/employee/retention/store', 'POST', [
            'deduction_amount' => 100,
            'deduction_method' => 'fixed_amount',
            'retention_type' => 'discretionary',
            'deduction_frequency' => 'monthly_month_end',
            'end_month' => 12,
            'end_year' => 2026,
            'end_pay_period' => 2,
            'operations_manager_employee_id' => $approver,
            'department_approver_employee_id' => $approver,
            'purpose' => 'Retention integration test',
        ]);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function retentionBackOfficeRequest(int $employeeId, ?int $approver = null): Request
    {
        $request = Request::create('/transaction/retention/store', 'POST', [
            'employee_id' => $employeeId,
            'deduction_amount' => 100,
            'deduction_method' => 'fixed_amount',
            'retention_type' => 'discretionary',
            'deduction_frequency' => 'monthly_month_end',
            'end_month' => 12,
            'end_year' => 2026,
            'end_pay_period' => 2,
            'operations_manager_employee_id' => $approver,
            'department_approver_employee_id' => $approver,
            'purpose' => 'Back Office retention integration test',
        ]);
        $request->setUserResolver(fn () => $this->backOfficeAccount);
        return $request;
    }

    private function withdrawalRequest(?int $approver = null, ?UserModel $account = null): Request
    {
        $account ??= $this->filerAccount;
        $request = Request::create('/employee/retention-withdrawal/store', 'POST', [
            'requested_amount' => 100,
            'withdrawal_type' => 'continue_retention',
            'operations_manager_employee_id' => $approver,
            'department_approver_employee_id' => $approver,
            'request_reason' => 'Withdrawal integration test',
        ]);
        $request->setUserResolver(fn () => $account);
        return $request;
    }

    private function ensureRetentionBalance(EmployeeModel $employee): int
    {
        $setting = DB::table('employee_retention_settings')->insertGetId([
            'employee_id' => $employee->id,
            'deduction_amount' => 100,
            'deduction_frequency' => 'monthly_month_end',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('employee_retention_transactions')->insert([
            'employee_id' => $employee->id,
            'retention_setting_id' => $setting,
            'amount' => 500,
            'transaction_type' => 'deposit',
            'running_balance' => 500,
            'source_type' => 'test',
            'reference_no' => 'TEST-'.uniqid(),
            'transaction_date' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $setting;
    }

    private function createSchema(): void
    {
        Schema::create('employee', fn (Blueprint $t) => [$t->integer('id')->autoIncrement(), $t->string('ecode')->nullable(), $t->string('fname')->nullable(), $t->string('mname')->nullable(), $t->string('lname')->nullable(), $t->string('accname')->nullable(), $t->string('designation')->nullable(), $t->string('bankacc')->nullable(), $t->string('employee_type')->nullable(), $t->integer('dept')->nullable(), $t->integer('branch')->nullable(), $t->integer('emrem')->default(1), $t->integer('dtrid')->nullable(), $t->integer('empos')->nullable(), $t->integer('superid')->nullable(), $t->string('work_category', 30)->default('office'), $t->string('salary_basis', 30)->default('Attendance-Based')]);
        Schema::create('emposition', fn (Blueprint $t) => [$t->increments('id'), $t->string('title')->nullable()]);
        Schema::create('combranch', fn (Blueprint $t) => [$t->increments('id'), $t->string('code')->nullable(), $t->string('name')->nullable(), $t->string('address')->nullable(), $t->string('telno')->nullable(), $t->integer('headid')->nullable()]);
        Schema::create('comoffice', fn (Blueprint $t) => [$t->increments('id'), $t->string('code')->nullable(), $t->string('name')->nullable(), $t->integer('headid')->nullable(), $t->unsignedInteger('department_head_employee_id')->nullable(), $t->unsignedInteger('substitute_head_employee_id')->nullable()]);
        Schema::create('muser', fn (Blueprint $t) => [$t->integer('id')->autoIncrement()->primary(), $t->integer('employee_id')->nullable(), $t->string('account_context')->nullable(), $t->string('username')->unique(), $t->string('uname')->nullable(), $t->string('fullname')->nullable(), $t->string('position')->nullable(), $t->string('spassword')->nullable()]);
        // Login checks the Memo restriction boundary for every employee context.
        // Keep the canonical Memo read graph available without seeding Memo data;
        // this focused fixture does not exercise Memo CRUD.
        Schema::create('memos', function (Blueprint $t): void {
            $t->id();
            $t->uuid('batch_key')->nullable()->index();
            $t->integer('employee_id')->index();
            $t->integer('assigned_by')->nullable()->index();
            $t->string('title', 180);
            $t->text('description');
            $t->enum('severity', ['info', 'warning', 'violation'])->default('info');
            $t->string('attachment_path')->nullable();
            $t->timestamp('assigned_at')->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->timestamps();
        });
        Schema::create('memo_responses', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('memo_id')->unique();
            $t->integer('employee_id')->index();
            $t->longText('response_text');
            $t->enum('status', ['pending', 'responded'])->default('responded');
            $t->timestamp('responded_at')->nullable();
            $t->timestamps();
        });
        Schema::create('memo_decisions', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('memo_id')->unique();
            $t->integer('employee_id')->index();
            $t->unsignedBigInteger('memo_response_id')->nullable()->index();
            $t->integer('decided_by')->nullable()->index();
            $t->enum('decision_type', ['approved', 'under_review', 'suspended', 'rejected']);
            $t->text('remarks')->nullable();
            $t->date('suspension_start_date')->nullable()->index();
            $t->date('suspension_end_date')->nullable()->index();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });
        Schema::create('department_approver_assignments', fn (Blueprint $t) => [$t->id(), $t->integer('branch_id'), $t->integer('department_id'), $t->integer('approver_employee_id'), $t->unsignedSmallInteger('priority'), $t->date('effective_from'), $t->date('effective_to')->nullable(), $t->timestamp('deactivated_at')->nullable(), $t->integer('created_by_user_id')->nullable(), $t->integer('updated_by_user_id')->nullable(), $t->timestamps()]);
        Schema::create('department_approver_reassignments', fn (Blueprint $t) => [$t->id(), $t->string('workflow_type'), $t->unsignedBigInteger('request_id'), $t->integer('branch_id'), $t->integer('department_id'), $t->integer('previous_approver_employee_id'), $t->integer('new_approver_employee_id'), $t->text('reason'), $t->integer('reassigned_by_user_id')->nullable(), $t->timestamp('created_at')->nullable()]);
        Schema::create('roles', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->boolean('is_employee_role')->default(false), $t->timestamps(), $t->unique(['name', 'guard_name'])]);
        Schema::create('permissions', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->string('permission_context')->nullable(), $t->string('fname')->nullable(), $t->string('group')->nullable(), $t->string('sub_group')->nullable(), $t->string('sub_name')->nullable(), $t->timestamps(), $t->unique(['name', 'guard_name'])]);
        Schema::create('model_has_roles', fn (Blueprint $t) => [$t->unsignedBigInteger('role_id'), $t->string('model_type'), $t->unsignedBigInteger('model_id'), $t->primary(['role_id', 'model_id', 'model_type'])]);
        Schema::create('model_has_permissions', fn (Blueprint $t) => [$t->unsignedBigInteger('permission_id'), $t->string('model_type'), $t->unsignedBigInteger('model_id'), $t->primary(['permission_id', 'model_id', 'model_type'])]);
        Schema::create('role_has_permissions', fn (Blueprint $t) => [$t->unsignedBigInteger('permission_id'), $t->unsignedBigInteger('role_id'), $t->primary(['permission_id', 'role_id'])]);
        Schema::create('leavefile', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('emdtrid')->nullable(), $t->date('filingdate')->nullable(), $t->string('modleave')->nullable(), $t->string('modname')->nullable(), $t->integer('spentleave')->nullable(), $t->string('spentname')->nullable(), $t->decimal('noworkday', 10, 2)->nullable(), $t->date('dincfdate')->nullable(), $t->date('dinctdate')->nullable(), $t->decimal('slnoday', 10, 2)->nullable(), $t->decimal('vlnoday', 10, 2)->nullable(), $t->decimal('leavenoday', 10, 2)->nullable(), $t->text('purpose')->nullable(), $t->integer('commu')->nullable(), $t->decimal('appday', 10, 2)->nullable(), $t->decimal('appwpay', 10, 2)->nullable(), $t->string('appdayname')->nullable(), $t->decimal('appother', 10, 2)->nullable(), $t->integer('apprec')->nullable(), $t->string('apprecname')->nullable(), $t->integer('hrapp')->nullable(), $t->integer('headapp')->nullable(), $t->decimal('remslnoday', 10, 2)->nullable(), $t->decimal('remvlnoday', 10, 2)->nullable(), $t->integer('hrrev')->nullable(), $t->string('department_approver_source')->nullable()]);
        Schema::create('leavehrapp', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('leavefile'), $t->integer('rem')->nullable()]);
        Schema::create('leavesuperapp', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('leavefile'), $t->integer('rem')->nullable()]);
        Schema::create('emleaverec', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->decimal('remvleave', 10, 3)->default(10), $t->decimal('remsleave', 10, 3)->default(10), $t->decimal('vacleave', 10, 3)->default(0), $t->decimal('sickleave', 10, 3)->default(0), $t->integer('yrleave'), $t->integer('montheffect')->nullable()]);
        Schema::create('leaveconsume', fn (Blueprint $t) => [$t->increments('int'), $t->unsignedInteger('leavefile')->nullable(), $t->date('datefile')->nullable(), $t->date('dateeffect')->nullable(), $t->decimal('sl', 10, 3)->default(0), $t->decimal('vl', 10, 3)->default(0), $t->unsignedInteger('emid')->nullable()]);
        Schema::create('ulog', fn (Blueprint $t) => [$t->increments('logid'), $t->text('activity')->nullable(), $t->string('module_key')->nullable(), $t->string('action_key')->nullable(), $t->unsignedInteger('actor_user_id')->nullable(), $t->unsignedInteger('employee_id')->nullable(), $t->timestamp('logged_at')->nullable()]);
        Schema::create('salarygrade', fn (Blueprint $t) => [$t->increments('id'), $t->decimal('sgamount', 12, 2)->default(0), $t->decimal('sghalf', 12, 2)->default(0), $t->decimal('dayamt', 12, 2)->default(0)]);
        Schema::create('emsalary', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('salid')->nullable(), $t->integer('emstat')->default(0), $t->integer('ohs')->default(0), $t->decimal('salary', 12, 2)->default(0)]);
        Schema::create('payrelease', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('payid')->default(1), $t->unsignedInteger('paytype')->default(1), $t->unsignedTinyInteger('lmnth'), $t->unsignedSmallInteger('lyr'), $t->unsignedTinyInteger('payprd'), $t->boolean('payrel')->default(false), $t->boolean('onhold')->default(false), $t->decimal('eeamt', 12, 2)->default(0), $t->decimal('eramt', 12, 2)->default(0), $t->decimal('amount', 12, 2)->default(0), $t->unsignedInteger('lnid')->default(0), $t->unsignedInteger('empro')->default(0), $t->string('payroll_coverage_type', 30)->nullable(), $t->date('payroll_coverage_from')->nullable(), $t->date('payroll_coverage_to')->nullable(), $t->unsignedInteger('employee_account_charge_id')->nullable(), $t->unsignedInteger('employee_account_charge_schedule_id')->nullable(), $t->string('charge_source_type')->nullable(), $t->string('payroll_run_key')->nullable(), $t->unsignedInteger('employee_retention_transaction_id')->nullable(), $t->unsignedBigInteger('employee_retention_schedule_id')->nullable(), $t->json('protected_deduction_snapshot')->nullable(), $t->string('retention_source_type')->nullable()]);
        Schema::create('deduction', fn (Blueprint $t) => [$t->increments('id'), $t->string('code')->nullable(), $t->string('name')->nullable(), $t->string('obliga')->nullable(), $t->string('deductype')->nullable(), $t->string('contritype')->nullable(), $t->string('groupto')->nullable(), $t->string('taxable')->nullable(), $t->decimal('ssscon', 12, 2)->default(0)]);
        Schema::create('emdeduc', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('deducid'), $t->unsignedTinyInteger('dperiod')->default(3), $t->decimal('eeamt', 12, 2)->default(0), $t->decimal('eramt', 12, 2)->default(0), $t->decimal('dextra', 12, 2)->default(0), $t->string('deduction_mode', 30)->default('every_cutoff'), $t->date('start_date')->nullable(), $t->date('end_date')->nullable(), $t->unsignedInteger('number_of_payments')->nullable(), $t->unsignedInteger('remaining_payments')->nullable(), $t->decimal('remaining_balance', 12, 2)->nullable(), $t->string('status', 30)->default('active'), $t->text('remarks')->nullable(), $t->string('source_type', 40)->nullable()]);
        Schema::create('employee_deduction_payments', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('employee_deduction_id'), $t->unsignedInteger('employee_id'), $t->unsignedInteger('deduction_id'), $t->unsignedTinyInteger('payroll_month'), $t->unsignedSmallInteger('payroll_year'), $t->unsignedTinyInteger('payroll_period'), $t->decimal('amount', 12, 2), $t->date('payment_date')->nullable(), $t->string('remarks')->nullable(), $t->string('payroll_coverage_type', 30)->nullable(), $t->date('payroll_coverage_from')->nullable(), $t->date('payroll_coverage_to')->nullable(), $t->timestamps(), $t->unique(['employee_deduction_id', 'payroll_month', 'payroll_year', 'payroll_period'], 'edp_unique_period')]);
        Schema::create('cash_advances', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_id'), $t->decimal('requested_amount', 12, 2), $t->decimal('approved_amount', 12, 2)->nullable(), $t->text('purpose')->nullable(), $t->string('preferred_terms')->nullable(), $t->dateTime('requested_at')->nullable(), $t->boolean('authorized_for_deduction')->default(false), $t->dateTime('authorized_at')->nullable(), $t->unsignedInteger('authorized_by_user_id')->nullable(), $t->boolean('requires_manager_approval')->default(true), $t->unsignedInteger('operations_manager_employee_id')->nullable(), $t->unsignedInteger('department_approver_employee_id')->nullable(), $t->string('department_approver_source')->nullable(), $t->string('workflow_version')->nullable(), $t->unsignedInteger('approved_by_employee_id')->nullable(), $t->unsignedInteger('approved_by_user_id')->nullable(), $t->dateTime('approved_at')->nullable(), $t->unsignedInteger('rejected_by_user_id')->nullable(), $t->dateTime('rejected_at')->nullable(), $t->text('rejected_reason')->nullable(), $t->text('remarks')->nullable(), $t->string('operations_manager_status')->nullable(), $t->dateTime('operations_manager_approved_at')->nullable(), $t->dateTime('operations_manager_rejected_at')->nullable(), $t->text('operations_manager_rejection_reason')->nullable(), $t->unsignedInteger('operations_manager_action_user_id')->nullable(), $t->string('operations_manager_action_ip')->nullable(), $t->text('operations_manager_action_user_agent')->nullable(), $t->string('employee_signature_path')->nullable(), $t->decimal('existing_balance_amount', 12, 2)->nullable(), $t->string('status')->nullable(), $t->timestamps()]);
        Schema::create('employee_account_charges', function (Blueprint $t): void {
            $t->increments('id'); $t->unsignedInteger('employee_id'); $t->string('source_type'); $t->unsignedInteger('source_id')->nullable(); $t->unsignedInteger('deduction_id')->nullable();
            $t->decimal('original_amount', 12, 2)->default(0); $t->decimal('approved_amount', 12, 2)->default(0); $t->decimal('paid_amount', 12, 2)->default(0); $t->decimal('remaining_balance', 12, 2)->default(0); $t->decimal('deduction_per_payroll', 12, 2)->default(0); $t->unsignedInteger('number_of_payments')->default(0); $t->decimal('retention_amount', 12, 2)->default(0);
            $t->unsignedTinyInteger('start_month')->nullable(); $t->unsignedSmallInteger('start_year')->nullable(); $t->unsignedTinyInteger('start_pay_period')->nullable(); $t->unsignedTinyInteger('end_month')->nullable(); $t->unsignedSmallInteger('end_year')->nullable(); $t->unsignedTinyInteger('end_pay_period')->nullable();
            $t->string('amortization_basis', 30)->nullable(); $t->date('start_deduction_date')->nullable(); $t->unsignedSmallInteger('deduction_interval_days')->nullable(); $t->string('deduction_frequency', 40)->nullable(); $t->string('schedule_mode', 30)->default('legacy_fixed');
            $t->unsignedInteger('successful_deduction_count')->default(0); $t->unsignedInteger('skipped_payroll_count')->default(0); $t->decimal('additional_recurring_deduction', 12, 2)->default(0); $t->date('additional_deduction_effective_date')->nullable(); $t->decimal('carryover_amount', 12, 2)->default(0); $t->date('last_successful_deduction_date')->nullable();
            $t->string('status')->nullable(); $t->boolean('authorized_for_deduction')->default(false); $t->dateTime('authorized_at')->nullable(); $t->unsignedInteger('authorized_by_user_id')->nullable(); $t->unsignedInteger('approved_by_user_id')->nullable(); $t->dateTime('approved_at')->nullable(); $t->unsignedInteger('rejected_by_user_id')->nullable(); $t->dateTime('rejected_at')->nullable(); $t->text('rejected_reason')->nullable(); $t->text('remarks')->nullable(); $t->unsignedInteger('created_by')->nullable(); $t->unsignedInteger('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('employee_account_charge_schedules', function (Blueprint $t): void {
            $t->increments('id'); $t->unsignedInteger('employee_account_charge_id'); $t->unsignedInteger('installment_sequence')->nullable(); $t->date('scheduled_deduction_date')->nullable(); $t->unsignedTinyInteger('payroll_month')->nullable(); $t->unsignedSmallInteger('payroll_year')->nullable(); $t->unsignedTinyInteger('payroll_period')->nullable(); $t->string('payroll_run_key', 180)->nullable(); $t->string('payroll_coverage_type', 30)->nullable(); $t->date('payroll_coverage_from')->nullable(); $t->date('payroll_coverage_to')->nullable(); $t->decimal('scheduled_amount', 12, 2)->default(0); $t->decimal('normal_amount', 12, 2)->default(0); $t->decimal('projected_additional_amount', 12, 2)->default(0); $t->decimal('projected_total_amount', 12, 2)->default(0); $t->decimal('carryover_before', 12, 2)->default(0); $t->decimal('deducted_amount', 12, 2)->default(0); $t->decimal('remaining_after', 12, 2)->default(0); $t->string('status', 30)->default('pending'); $t->string('skip_reason', 40)->nullable(); $t->date('due_date')->nullable(); $t->timestamps(); $t->unique(['employee_account_charge_id', 'installment_sequence'], 'eac_schedule_installment_unique');
        });
        Schema::create('employee_account_charge_deductions', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_account_charge_id'), $t->unsignedInteger('employee_account_charge_schedule_id')->nullable(), $t->unsignedInteger('employee_id'), $t->unsignedTinyInteger('payroll_month'), $t->unsignedSmallInteger('payroll_year'), $t->unsignedTinyInteger('payroll_period'), $t->unsignedInteger('deduction_id')->nullable(), $t->decimal('amount', 12, 2)->default(0), $t->decimal('base_due_amount', 12, 2)->default(0), $t->decimal('additional_due_amount', 12, 2)->default(0), $t->decimal('carryover_amount', 12, 2)->default(0), $t->decimal('attempted_amount', 12, 2)->default(0), $t->unsignedInteger('payrelease_emid')->nullable(), $t->unsignedInteger('payrelease_payid')->nullable(), $t->unsignedTinyInteger('payrelease_paytype')->nullable(), $t->string('payroll_run_key', 180)->nullable(), $t->string('payroll_coverage_type', 30)->nullable(), $t->date('payroll_coverage_from')->nullable(), $t->date('payroll_coverage_to')->nullable(), $t->string('status', 30)->default('posted'), $t->dateTime('posted_at')->nullable(), $t->dateTime('reversed_at')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->timestamps(), $t->unique(['employee_account_charge_id', 'employee_account_charge_schedule_id', 'payroll_run_key'], 'eac_deduction_schedule_run_unique')]);
        Schema::create('cash_advance_additional_deduction_requests', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_account_charge_id'), $t->unsignedInteger('employee_id'), $t->decimal('requested_amount', 12, 2), $t->decimal('approved_amount', 12, 2)->nullable(), $t->date('requested_effective_date'), $t->date('approved_effective_date')->nullable(), $t->boolean('authorization_confirmed')->default(false), $t->text('employee_reason')->nullable(), $t->string('status', 30)->default('pending'), $t->text('rejection_reason')->nullable(), $t->text('reviewer_remarks')->nullable(), $t->unsignedInteger('reviewed_by_user_id')->nullable(), $t->dateTime('reviewed_at')->nullable(), $t->timestamps()]);
        Schema::create('employee_account_charge_histories', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_account_charge_id')->nullable(), $t->unsignedInteger('cash_advance_id')->nullable(), $t->unsignedInteger('employee_id')->nullable(), $t->string('action'), $t->text('description')->nullable(), $t->json('old_values')->nullable(), $t->json('new_values')->nullable(), $t->unsignedInteger('actor_user_id')->nullable(), $t->timestamp('created_at')->nullable()]);
        Schema::create('cash_advance_print_settings', fn (Blueprint $t) => [$t->increments('id'), $t->string('company_name')->nullable(), $t->string('company_address')->nullable(), $t->string('company_contact')->nullable(), $t->string('company_email')->nullable(), $t->boolean('show_logo')->default(false), $t->boolean('auto_print')->default(false), $t->text('footer_notes')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->unsignedInteger('updated_by')->nullable(), $t->timestamps()]);
        Schema::create('travel_pass_print_settings', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('branch_id'), $t->string('template_type')->nullable(), $t->string('company_name')->nullable(), $t->string('company_address')->nullable(), $t->string('company_contact')->nullable(), $t->string('company_email')->nullable(), $t->boolean('show_logo')->default(true), $t->string('verified_by_name')->nullable(), $t->string('verified_by_position')->nullable(), $t->string('approved_by_name')->nullable(), $t->string('approved_by_position')->nullable(), $t->string('noted_by_name')->nullable(), $t->string('noted_by_position')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->unsignedInteger('updated_by')->nullable(), $t->timestamps()]);
        Schema::create('obtime', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('travel_pass_id')->nullable();
            $t->unsignedInteger('dtremid')->nullable();
            $t->date('filingdate')->nullable();
            $t->date('dfdate')->nullable();
            $t->date('dtdate')->nullable();
            $t->text('lpurpos')->nullable();
            $t->integer('typerec')->nullable();
            $t->decimal('noday', 10, 2)->nullable();
            $t->decimal('slnoday', 10, 2)->nullable();
            $t->decimal('vlnoday', 10, 2)->nullable();
            $t->string('tinam')->nullable();
            $t->string('toutam')->nullable();
            $t->string('tinpm')->nullable();
            $t->string('toutpm')->nullable();
            $t->integer('klev')->nullable();
            $t->integer('obtype')->nullable();
            $t->integer('emreq')->nullable();
            $t->integer('aplv')->nullable();
            $t->string('typeofleave')->nullable();
            $t->date('dateresume')->nullable();
            $t->integer('superid')->nullable();
            $t->integer('saplv')->nullable();
            $t->integer('suppapp')->nullable();
            $t->integer('noteid')->nullable();
            $t->integer('noteapp')->nullable();
            $t->integer('approvid')->nullable();
            $t->integer('approapp')->nullable();
            $t->string('placevisit')->nullable();
            $t->string('allowance_type')->nullable();
            $t->decimal('allowance_rate', 12, 2)->nullable();
            $t->decimal('allowance_days', 12, 2)->nullable();
            $t->decimal('allowance_amount', 12, 2)->nullable();
            $t->text('allowance_remarks')->nullable();
            $t->boolean('is_payrollable')->default(false);
            $t->decimal('approved_allowance_amount', 12, 2)->nullable();
            $t->text('allowance_approval_remarks')->nullable();
            $t->unsignedInteger('allowance_approved_by')->nullable();
            $t->dateTime('allowance_approved_at')->nullable();
            $t->boolean('allowance_applied_to_payroll')->default(false);
            $t->unsignedInteger('allowance_payroll_id')->nullable();
            $t->unsignedInteger('allowance_payrelease_id')->nullable();
            $t->dateTime('allowance_applied_at')->nullable();
            $t->string('destination_from')->nullable();
            $t->integer('leavefile')->nullable();
            $t->integer('leavefileapp')->nullable();
            $t->string('department_approver_source')->nullable();
        });
        Schema::create('obtimerec', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emdtrid')->nullable(), $t->unsignedInteger('obtimeid')->nullable(), $t->integer('typerec')->nullable(), $t->date('ddate')->nullable(), $t->string('tinam')->nullable(), $t->string('toutam')->nullable(), $t->string('tinpm')->nullable(), $t->string('toutpm')->nullable(), $t->integer('obtype')->nullable()]);
        Schema::create('travel_passes', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('employee_id');
            $t->unsignedInteger('branch_id')->nullable();
            $t->unsignedInteger('operations_manager_employee_id');
            $t->unsignedInteger('department_approver_employee_id')->nullable();
            $t->string('department_approver_source')->nullable();
            $t->string('driver')->nullable();
            $t->string('vehicle_plate')->nullable();
            $t->date('travel_date')->nullable();
            $t->string('time_out')->nullable();
            $t->string('time_in')->nullable();
            $t->text('purpose')->nullable();
            $t->string('allowance_type')->nullable();
            $t->decimal('allowance_rate', 12, 2)->nullable();
            $t->decimal('allowance_days', 12, 2)->nullable();
            $t->decimal('allowance_amount', 12, 2)->nullable();
            $t->text('allowance_remarks')->nullable();
            $t->boolean('is_payrollable')->default(false);
            $t->decimal('approved_allowance_amount', 12, 2)->nullable();
            $t->text('allowance_approval_remarks')->nullable();
            $t->unsignedInteger('allowance_approved_by')->nullable();
            $t->dateTime('allowance_approved_at')->nullable();
            $t->boolean('allowance_applied_to_payroll')->default(false);
            $t->unsignedInteger('allowance_payroll_id')->nullable();
            $t->unsignedInteger('allowance_payrelease_id')->nullable();
            $t->dateTime('allowance_applied_at')->nullable();
            $t->string('status')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('rejected_at')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->unsignedInteger('action_user_id')->nullable();
            $t->string('action_ip')->nullable();
            $t->string('action_user_agent')->nullable();
            $t->dateTime('dtr_synced_at')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('travel_pass_passengers', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('travel_pass_id'), $t->unsignedInteger('employee_id')->nullable(), $t->unsignedInteger('sort_order')->nullable(), $t->string('name')->nullable(), $t->string('position')->nullable(), $t->string('signature')->nullable(), $t->timestamps()]);
        Schema::create('emsched', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->integer('sday')->nullable(), $t->string('sinam')->nullable(), $t->string('soutam')->nullable(), $t->string('sinpm')->nullable(), $t->string('soutpm')->nullable(), $t->string('sinot')->nullable(), $t->string('soutot')->nullable(), $t->date('effective_date')->nullable(), $t->date('end_date')->nullable()]);
        Schema::create('schedspecial', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedTinyInteger('lmnth'), $t->unsignedSmallInteger('lyr'), $t->timestamp('initialized_from_weekly_at')->nullable(), $t->boolean('is_active')->default(true)]);
        Schema::create('schedspecialdet', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('schedspec'), $t->date('specdate'), $t->string('day_type', 20)->nullable(), $t->boolean('is_overnight')->default(false), $t->string('amintime')->nullable(), $t->string('amouttime')->nullable(), $t->string('pmintime')->nullable(), $t->string('pmouttime')->nullable(), $t->string('aminottime')->nullable(), $t->string('amoutottime')->nullable(), $t->string('pminottime')->nullable(), $t->string('pmoutottime')->nullable()]);
        Schema::create('evaluatorleave', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid')->nullable()]);
        Schema::create('ovtimereq', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('emid')->nullable();
            $t->unsignedInteger('emdtrid')->nullable();
            $t->date('datefiling')->nullable();
            $t->text('purpose')->nullable();
            $t->date('dincfdate')->nullable();
            $t->date('dinctdate')->nullable();
            $t->decimal('inchr', 10, 2)->nullable();
            $t->text('targetacc')->nullable();
            $t->string('reqby')->nullable();
            $t->string('notedby')->nullable();
            $t->string('hrhead')->nullable();
            $t->string('appro')->nullable();
            $t->string('amin')->nullable();
            $t->string('amout')->nullable();
            $t->string('pmin')->nullable();
            $t->string('pmout')->nullable();
            $t->dateTime('ot_start_at')->nullable();
            $t->dateTime('ot_end_at')->nullable();
            $t->dateTime('approved_payable_start_at')->nullable();
            $t->dateTime('approved_payable_end_at')->nullable();
            $t->string('manual_adjustment_reason')->nullable();
            $t->unsignedInteger('manually_adjusted_by')->nullable();
            $t->dateTime('manually_adjusted_at')->nullable();
            $t->string('reqrem')->nullable();
            $t->integer('appnoted')->default(0);
            $t->integer('apphead')->default(0);
            $t->integer('appreq')->default(0);
            $t->text('accomplish')->nullable();
            $t->integer('reqclaim')->default(0);
            $t->date('reqfiling')->nullable();
            $t->integer('appreqclaim')->default(0);
            $t->integer('delclaim')->default(0);
            $t->integer('hrrec')->default(0);
            $t->integer('hrrecclaim')->default(0);
            $t->string('department_approver_source')->nullable();
        });
        Schema::create('ovtimereq_segments', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('ovtimereq_id'), $t->dateTime('ot_start_at'), $t->dateTime('ot_end_at'), $t->unsignedInteger('sort_order')->default(1), $t->timestamps()]);
        Schema::create('benefit', fn (Blueprint $t) => [
            $t->increments('id'),
            $t->string('code', 50)->nullable(),
            $t->string('name', 100)->nullable()->default(''),
            $t->tinyInteger('contri')->nullable()->default(0),
            $t->tinyInteger('tax')->nullable()->default(0),
            $t->tinyInteger('typebeni')->nullable(),
            $t->decimal('ratebeni', 11, 0)->nullable()->default(0),
            $t->tinyInteger('ssscon')->nullable()->default(0),
            $t->string('computation_type', 30)->default('fixed'),
            $t->string('per_day_half_day_mode', 20)->default('half'),
        ]);
        Schema::create('ovtime', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('dtremid')->nullable(), $t->date('dfdate')->nullable(), $t->date('dtdate')->nullable(), $t->text('lpurpos')->nullable(), $t->string('inam')->nullable(), $t->string('outam')->nullable(), $t->string('inpm')->nullable(), $t->string('outpm')->nullable(), $t->decimal('ratehr', 12, 2)->nullable(), $t->unsignedInteger('benifid')->nullable(), $t->unsignedInteger('otreq')->nullable()]);
        Schema::create('ovtimerec', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('dtremid')->nullable(), $t->unsignedInteger('ovtimeid')->nullable(), $t->date('ddate')->nullable(), $t->string('ftime')->nullable(), $t->decimal('ratehr', 12, 2)->nullable(), $t->unsignedInteger('benifid')->nullable(), $t->decimal('nohrs', 10, 3)->nullable(), $t->string('inam')->nullable(), $t->string('outam')->nullable(), $t->string('inpm')->nullable(), $t->string('outpm')->nullable(), $t->unsignedInteger('otreq')->nullable()]);
        Schema::create('service_charge_filings', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_id'), $t->date('filing_date'), $t->decimal('service_charge_amount', 12, 2), $t->string('status')->default('pending'), $t->unsignedInteger('department_approver_employee_id')->nullable(), $t->string('department_approver_source')->nullable(), $t->unsignedInteger('approved_by')->nullable(), $t->boolean('applied_to_payroll')->default(false), $t->timestamps()]);
        Schema::create('document_sequences', fn (Blueprint $t) => [$t->increments('id'), $t->string('document_type'), $t->unsignedInteger('year'), $t->unsignedInteger('last_number')->default(0), $t->timestamps()]);
        Schema::create('retention_print_settings', fn (Blueprint $t) => [$t->increments('id'), $t->string('company_name')->nullable(), $t->string('company_address')->nullable(), $t->string('company_contact')->nullable(), $t->string('company_email')->nullable(), $t->string('default_noted_by')->nullable(), $t->string('employee_signature_label')->nullable(), $t->string('noted_by_signature_label')->nullable(), $t->boolean('show_logo')->default(true), $t->boolean('auto_print')->default(false), $t->boolean('show_signature_lines')->default(true), $t->text('footer_notes')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->unsignedInteger('updated_by')->nullable(), $t->timestamps()]);
        Schema::create('retention_withdrawal_print_settings', fn (Blueprint $t) => [$t->increments('id'), $t->string('company_name')->nullable(), $t->string('company_address')->nullable(), $t->string('company_contact')->nullable(), $t->string('company_email')->nullable(), $t->boolean('show_logo')->default(true), $t->boolean('auto_print')->default(false), $t->text('footer_notes')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->unsignedInteger('updated_by')->nullable(), $t->timestamps()]);
        Schema::create('employee_retention_requests', function (Blueprint $t): void {
            $t->increments('id'); $t->string('reference_no')->nullable(); $t->unsignedInteger('employee_id'); $t->unsignedInteger('approved_setting_id')->nullable(); $t->unsignedInteger('requested_by_user_id')->nullable(); $t->string('request_origin')->nullable(); $t->decimal('deduction_amount',12,2)->nullable(); $t->string('retention_type')->nullable(); $t->decimal('total_amount',12,2)->nullable(); $t->string('deduction_type')->nullable(); $t->string('mode_of_payment')->nullable(); $t->unsignedInteger('start_month')->nullable(); $t->unsignedInteger('start_year')->nullable(); $t->unsignedInteger('start_pay_period')->nullable(); $t->date('deduction_start_date')->nullable(); $t->date('deduction_end_date')->nullable(); $t->string('deduction_frequency')->nullable(); $t->unsignedInteger('operations_manager_employee_id')->nullable(); $t->unsignedInteger('department_approver_employee_id')->nullable(); $t->string('department_approver_source')->nullable(); $t->string('operations_manager_status')->nullable(); $t->dateTime('operations_manager_approved_at')->nullable(); $t->dateTime('operations_manager_rejected_at')->nullable(); $t->text('operations_manager_rejection_reason')->nullable(); $t->unsignedInteger('operations_manager_action_user_id')->nullable(); $t->string('operations_manager_action_ip')->nullable(); $t->string('operations_manager_action_user_agent')->nullable(); $t->text('purpose')->nullable(); $t->string('status')->nullable(); $t->dateTime('employee_approved_at')->nullable(); $t->dateTime('employee_rejected_at')->nullable(); $t->text('employee_rejection_reason')->nullable(); $t->unsignedInteger('employee_approval_user_id')->nullable(); $t->string('employee_approval_ip')->nullable(); $t->string('employee_approval_user_agent')->nullable(); $t->text('employee_approval_statement')->nullable(); $t->string('employee_acknowledgment_status')->nullable(); $t->dateTime('employee_acknowledged_at')->nullable(); $t->unsignedInteger('employee_acknowledgment_user_id')->nullable(); $t->dateTime('activation_at')->nullable(); $t->unsignedInteger('cancelled_by_user_id')->nullable(); $t->dateTime('cancelled_at')->nullable(); $t->text('cancelled_reason')->nullable(); $t->dateTime('completed_at')->nullable(); $t->string('company_name_snapshot')->nullable(); $t->string('company_address_snapshot')->nullable(); $t->string('company_contact_snapshot')->nullable(); $t->string('company_email_snapshot')->nullable(); $t->string('employee_name_snapshot')->nullable(); $t->string('employee_code_snapshot')->nullable(); $t->string('department_snapshot')->nullable(); $t->string('position_snapshot')->nullable(); $t->date('date_hired_snapshot')->nullable(); $t->string('noted_by_snapshot')->nullable(); $t->string('operations_manager_snapshot')->nullable(); $t->timestamps();
        });
        Schema::table('employee_retention_requests', function (Blueprint $t): void { $t->string('payment_schedule')->nullable(); });
        Schema::create('employee_retention_request_histories', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_retention_request_id'), $t->unsignedInteger('employee_id')->nullable(), $t->string('action'), $t->text('description')->nullable(), $t->json('old_values')->nullable(), $t->json('new_values')->nullable(), $t->unsignedInteger('actor_user_id')->nullable(), $t->string('ip_address')->nullable(), $t->text('user_agent')->nullable(), $t->timestamp('created_at')->nullable()]);
        Schema::create('employee_retention_settings', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_id'), $t->unsignedInteger('retention_request_id')->nullable(), $t->decimal('deduction_amount',12,2)->default(0), $t->string('deduction_frequency')->nullable(), $t->date('deduction_start_date')->nullable(), $t->string('deduction_type')->nullable(), $t->string('status')->nullable(), $t->dateTime('started_at')->nullable(), $t->dateTime('ended_at')->nullable(), $t->dateTime('stopped_at')->nullable(), $t->unsignedInteger('stopped_by')->nullable(), $t->unsignedInteger('stop_request_id')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->unsignedInteger('updated_by')->nullable(), $t->timestamps()]);
        Schema::create('employee_retention_stop_requests', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('retention_request_id')->nullable(), $t->unsignedInteger('retention_setting_id')->nullable(), $t->unsignedInteger('employee_id')->nullable(), $t->unsignedInteger('operations_manager_employee_id')->nullable(), $t->string('reference_no')->nullable(), $t->text('stop_reason')->nullable(), $t->string('status')->default('pending_manager'), $t->string('manager_status')->nullable(), $t->unsignedInteger('manager_action_user_id')->nullable(), $t->dateTime('manager_decided_at')->nullable(), $t->text('manager_rejection_reason')->nullable(), $t->string('hr_status')->nullable(), $t->unsignedInteger('hr_action_user_id')->nullable(), $t->dateTime('hr_decided_at')->nullable(), $t->text('hr_rejection_reason')->nullable(), $t->dateTime('approved_at')->nullable(), $t->dateTime('effective_at')->nullable(), $t->text('employee_snapshot')->nullable(), $t->text('operations_manager_snapshot')->nullable(), $t->timestamps()]);
        Schema::create('employee_retention_transactions', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_id'), $t->unsignedInteger('retention_setting_id')->nullable(), $t->unsignedInteger('retention_request_id')->nullable(), $t->unsignedInteger('withdrawal_request_id')->nullable(), $t->decimal('amount',12,2)->default(0), $t->string('transaction_type')->nullable(), $t->decimal('running_balance',12,2)->default(0), $t->string('payroll_month')->nullable(), $t->string('payroll_year')->nullable(), $t->string('payroll_period')->nullable(), $t->string('payroll_run_key')->nullable(), $t->string('payroll_coverage_type')->nullable(), $t->date('payroll_coverage_from')->nullable(), $t->date('payroll_coverage_to')->nullable(), $t->text('remarks')->nullable(), $t->string('source_type')->nullable(), $t->string('reference_no')->nullable(), $t->unsignedInteger('created_by')->nullable(), $t->date('transaction_date')->nullable(), $t->text('description')->nullable(), $t->timestamps()]);
        Schema::create('employee_retention_withdrawal_requests', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_id'), $t->decimal('requested_amount',12,2), $t->decimal('current_balance_at_request',12,2)->default(0), $t->string('withdrawal_type')->nullable(), $t->date('effective_retention_end_date')->nullable(), $t->unsignedInteger('operations_manager_employee_id')->nullable(), $t->unsignedInteger('department_approver_employee_id')->nullable(), $t->string('department_approver_source')->nullable(), $t->string('operations_manager_status')->nullable(), $t->dateTime('operations_manager_approved_at')->nullable(), $t->dateTime('operations_manager_rejected_at')->nullable(), $t->text('operations_manager_rejection_reason')->nullable(), $t->unsignedInteger('operations_manager_action_user_id')->nullable(), $t->string('operations_manager_action_ip')->nullable(), $t->string('operations_manager_action_user_agent')->nullable(), $t->date('snapshot_deduction_start_date')->nullable(), $t->date('snapshot_deduction_end_date')->nullable(), $t->string('employee_signature_path')->nullable(), $t->string('status')->nullable(), $t->text('request_reason')->nullable(), $t->text('rejection_reason')->nullable(), $t->unsignedInteger('approved_by')->nullable(), $t->dateTime('approved_at')->nullable(), $t->unsignedInteger('released_by')->nullable(), $t->dateTime('released_at')->nullable(), $t->timestamps()]);
        Schema::create('retention_percentage_policies', function (Blueprint $t): void {
            $t->increments('id');
            $t->string('scope_type');
            $t->string('scope_key')->unique();
            $t->unsignedInteger('branch_id')->nullable();
            $t->unsignedInteger('department_id')->nullable();
            $t->decimal('minimum_percentage', 7, 4);
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
        DB::table('retention_percentage_policies')->insert([
            'scope_type' => 'fallback',
            'scope_key' => 'fallback',
            'minimum_percentage' => 1.0000,
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Schema::create('employee_retention_period_selections', function (Blueprint $t): void {
            $t->increments('id');
            $t->unsignedInteger('employee_retention_request_id');
            $t->unsignedInteger('employee_retention_setting_id')->nullable();
            $t->string('payroll_coverage_type', 20)->default('weekly');
            $t->unsignedTinyInteger('payroll_period');
            $t->timestamps();
            $t->unique(['employee_retention_request_id', 'payroll_coverage_type', 'payroll_period'], 'erps_request_coverage_period_unique');
            $t->unique(['employee_retention_setting_id', 'payroll_coverage_type', 'payroll_period'], 'erps_setting_coverage_period_unique');
        });
        (require database_path('migrations/2026_08_24_000014_make_travel_pass_operations_manager_nullable.php'))->up();
        (require database_path('migrations/2026_08_25_000003_add_canonical_cutoff_scheduling_to_retention.php'))->up();
        // Keep this disposable fixture aligned with the applied production
        // schema so weekly coverage and canonical snapshot columns are tested.
        (require database_path('migrations/2026_09_19_000001_create_retention_percentage_policies_and_snapshots.php'))->up();
        (require database_path('migrations/2026_08_26_000004_normalize_muser_positions.php'))->up();
        // The feature fixture is intentionally minimal; the production-key
        // compatibility of these two migrations is covered separately by the
        // guarded arrears foundation test.
        Schema::create('payroll_deduction_policies', fn (Blueprint $t) => [$t->id(), $t->string('policy_key', 100)->unique(), $t->decimal('minimum_take_home', 12, 2)->default(500), $t->boolean('enabled')->default(true), $t->timestamps()]);
        Schema::create('payroll_deduction_arrears', fn (Blueprint $t) => [$t->id(), $t->integer('employee_id'), $t->string('source_type', 30), $t->unsignedBigInteger('employee_retention_schedule_id')->nullable(), $t->unsignedInteger('employee_account_charge_id')->nullable(), $t->unsignedInteger('employee_account_charge_schedule_id')->nullable(), $t->unsignedSmallInteger('original_year'), $t->unsignedTinyInteger('original_month'), $t->unsignedTinyInteger('original_cutoff'), $t->decimal('amount_deferred', 12, 2), $t->decimal('amount_resolved', 12, 2)->default(0), $t->decimal('remaining_amount', 12, 2), $t->string('reason_code', 50), $t->string('status', 20)->default('open'), $t->string('created_payroll_run_key', 180), $t->string('resolved_payroll_run_key', 180)->nullable(), $t->string('idempotency_key', 64)->unique(), $t->timestamps()]);
        Schema::create('payroll_deduction_arrear_resolutions', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('payroll_deduction_arrear_id'), $t->string('payroll_run_key', 180), $t->decimal('amount', 12, 2), $t->string('status', 20)->default('applied'), $t->timestamp('reversed_at')->nullable(), $t->timestamps(), $t->unique(['payroll_deduction_arrear_id', 'payroll_run_key'], 'pdar_arrear_run_unique')]);
        Schema::create('government_loan_agencies', fn (Blueprint $t) => [$t->id(), $t->string('code')->unique(), $t->string('name'), $t->boolean('active')->default(true), $t->unsignedSmallInteger('display_order')->default(0), $t->timestamps()]);
        Schema::create('government_loan_types', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('government_loan_agency_id'), $t->string('code'), $t->string('name'), $t->text('description')->nullable(), $t->boolean('active')->default(true), $t->unsignedSmallInteger('display_order')->default(0), $t->timestamps(), $t->unique(['government_loan_agency_id', 'code'])]);
        Schema::create('government_loans', function (Blueprint $t): void {
            $t->id(); $t->integer('employee_id'); $t->unsignedBigInteger('government_loan_agency_id'); $t->unsignedBigInteger('government_loan_type_id'); $t->string('application_reference')->nullable(); $t->date('application_date'); $t->decimal('requested_principal',14,2); $t->text('employee_remarks')->nullable(); $t->timestamp('filed_at'); $t->string('status'); $t->string('agency_status')->default('pending'); $t->timestamp('department_approved_at')->nullable(); $t->timestamp('rejected_at')->nullable(); $t->text('rejection_reason')->nullable(); $t->timestamp('cancelled_at')->nullable(); $t->text('cancellation_reason')->nullable(); $t->integer('department_approver_employee_id')->nullable(); $t->string('department_approver_source')->nullable(); $t->string('employee_name_snapshot')->nullable(); $t->string('department_snapshot')->nullable(); $t->unsignedInteger('employer_certified_by_user_id')->nullable(); $t->timestamp('employer_certified_at')->nullable(); $t->string('certification_reference')->nullable(); $t->text('certification_remarks')->nullable(); $t->timestamp('agency_approved_at')->nullable(); $t->string('official_loan_reference')->nullable(); $t->decimal('approved_principal',14,2)->nullable(); $t->decimal('interest_rate_percent',9,4)->nullable(); $t->decimal('interest_amount',14,2)->nullable(); $t->decimal('fees',14,2)->default(0); $t->decimal('penalties',14,2)->default(0); $t->decimal('prior_balance',14,2)->default(0); $t->decimal('official_total_payable',14,2)->nullable(); $t->decimal('official_monthly_amortization',14,2)->nullable(); $t->string('frequency')->nullable(); $t->unsignedSmallInteger('start_year')->nullable(); $t->unsignedTinyInteger('start_month')->nullable(); $t->unsignedTinyInteger('start_cutoff')->nullable(); $t->unsignedSmallInteger('planned_end_year')->nullable(); $t->unsignedTinyInteger('planned_end_month')->nullable(); $t->unsignedTinyInteger('planned_end_cutoff')->nullable(); $t->unsignedInteger('original_month_count')->nullable(); $t->unsignedInteger('original_cutoff_count')->nullable(); $t->timestamp('activated_at')->nullable(); $t->timestamp('completed_at')->nullable(); $t->timestamps();
        });
        Schema::create('government_loan_schedules', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('government_loan_id'), $t->unsignedSmallInteger('year'), $t->unsignedTinyInteger('month'), $t->unsignedTinyInteger('cutoff'), $t->decimal('scheduled_amount',14,2), $t->unsignedInteger('monthly_sequence'), $t->unsignedInteger('cutoff_sequence'), $t->string('status')->default('scheduled'), $t->timestamps(), $t->unique(['government_loan_id','year','month','cutoff'], 'gls_fixture_period_unique')]);
        (require database_path('migrations/2026_09_19_000003_add_government_loan_enhancement.php'))->up();
        (require database_path('migrations/2026_09_20_000001_add_government_loan_planned_end_mode.php'))->up();
        (require database_path('migrations/2026_09_20_000002_add_whole_month_protected_deduction_frequency.php'))->up();
        (require database_path('migrations/2026_09_23_000002_add_activation_processor_to_government_loans.php'))->up();
        Schema::create('government_loan_transactions', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('government_loan_id'), $t->unsignedBigInteger('government_loan_schedule_id')->nullable(), $t->integer('employee_id'), $t->unsignedSmallInteger('year'), $t->unsignedTinyInteger('month'), $t->unsignedTinyInteger('cutoff'), $t->decimal('amount',14,2), $t->string('transaction_type'), $t->string('payroll_run_key')->nullable(), $t->string('coverage_type')->nullable(), $t->date('coverage_from')->nullable(), $t->date('coverage_to')->nullable(), $t->unsignedBigInteger('reversal_of_id')->nullable(), $t->decimal('balance_after',14,2)->nullable(), $t->text('remarks')->nullable(), $t->string('idempotency_key')->unique(), $t->timestamps()]);
        Schema::create('government_loan_attachments', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('government_loan_id'), $t->string('category'), $t->string('storage_path'), $t->string('original_filename'), $t->string('mime_type'), $t->unsignedBigInteger('size_bytes'), $t->string('checksum_sha256'), $t->unsignedInteger('uploaded_by_user_id')->nullable(), $t->timestamps()]);
        (require database_path('migrations/2026_08_30_000001_add_government_loans_to_protected_payroll.php'))->up();
        $agencyId = DB::table('government_loan_agencies')->insertGetId(['code'=>'SSS','name'=>'Social Security System','active'=>1,'display_order'=>10,'created_at'=>now(),'updated_at'=>now()]);
        DB::table('government_loan_types')->insert(['government_loan_agency_id'=>$agencyId,'code'=>'SALARY','name'=>'Salary Loan','active'=>1,'display_order'=>10,'created_at'=>now(),'updated_at'=>now()]);
    }

    private function travelPassManagerColumnIsNullable(): bool
    {
        $column = DB::selectOne(
            'SELECT IS_NULLABLE AS is_nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [DB::getDatabaseName(), 'travel_passes', 'operations_manager_employee_id']
        );

        return strtoupper((string) ($column->is_nullable ?? 'NO')) === 'YES';
    }
}
