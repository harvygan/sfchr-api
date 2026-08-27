<?php

declare(strict_types=1);

namespace Tests\Feature\DepartmentApprover;

use App\Http\Controllers\Approval\DepartmentApproverPreviewController;
use App\Http\Controllers\Employee_Pages\EmployeeCashAdvanceController;
use App\Models\CashAdvance;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Permission;
use App\Models\Role;
use App\Models\UserManagement\UserModel;
use App\Services\Approval\DepartmentApproverResolver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_resolver_head_pending_disapproved_and_approved_leave_modes(): void
    {
        $available = $this->resolver->resolve($this->filer, 'cash_advance', '2026-08-25');
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, $available->mode);
        self::assertSame($this->head->id, $available->approver?->id);

        $this->leave($this->head, '2026-08-25', '2026-08-25', 0, 0, null);
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, $this->resolver->resolve($this->filer, 'cash_advance', '2026-08-25')->mode);

        DB::table('leavefile')->update(['apprec' => 2]);
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, $this->resolver->resolve($this->filer, 'cash_advance', '2026-08-25')->mode);

        DB::table('leavefile')->update(['apprec' => 1, 'hrrev' => 1]);
        DB::table('leavehrapp')->update(['rem' => 1]);
        $approved = $this->resolver->resolve($this->filer, 'cash_advance', '2026-08-25');
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_SUBSTITUTE, $approved->mode);
        self::assertSame($this->substitute->id, $approved->approver?->id);
    }

    public function test_multi_day_overlap_self_filing_and_substitute_self_filing(): void
    {
        $this->leave($this->head, '2026-08-26', '2026-08-26', 1, 1, 1);
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_SUBSTITUTE, $this->resolver->resolve($this->filer, 'official_business', '2026-08-25', '2026-08-27')->mode);

        $headSelf = $this->resolver->resolve($this->head, 'cash_advance', '2026-08-25');
        self::assertSame(DepartmentApproverResolver::MODE_MANUAL_REQUIRED, $headSelf->mode);
        self::assertNotContains($this->head->id, collect($headSelf->fallbackCandidates)->pluck('id')->all());
        self::assertNotContains($this->substitute->id, collect($headSelf->fallbackCandidates)->pluck('id')->all());

        DB::table('leavefile')->delete();
        $subSelf = $this->resolver->resolve($this->substitute, 'cash_advance', '2026-08-25');
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, $subSelf->mode);

        $this->leave($this->head, '2026-08-25', '2026-08-25', 1, 1, 1);
        self::assertSame(DepartmentApproverResolver::MODE_MANUAL_REQUIRED, $this->resolver->resolve($this->substitute, 'cash_advance', '2026-08-25')->mode);
    }

    public function test_fallback_candidates_are_filtered_and_deduplicated(): void
    {
        $this->department->update(['department_head_employee_id' => $this->head->id, 'substitute_head_employee_id' => $this->substitute->id]);
        $secondDepartment = DepartmentModel::create(['name' => 'Second', 'department_head_employee_id' => $this->fallbackHead->id]);
        DepartmentModel::create(['name' => 'Third', 'department_head_employee_id' => $this->fallbackHead->id]);
        $this->head->update(['emrem' => 0]);
        $this->leave($this->fallbackHead, '2026-08-25', '2026-08-25', 1, 1, 1);

        $this->head->update(['emrem' => 1]);
        $today = now()->toDateString();
        $this->leave($this->head, $today, $today, 1, 1, 1);
        $result = $this->resolver->resolve($this->head, 'cash_advance', '2026-08-25');
        $ids = collect($result->fallbackCandidates)->pluck('id')->all();

        self::assertSame(DepartmentApproverResolver::MODE_MANUAL_REQUIRED, $result->mode);
        self::assertNotContains($this->head->id, $ids);
        self::assertNotContains($this->substitute->id, $ids);
        self::assertNotContains($this->fallbackHead->id, $ids);
        self::assertCount(count(array_unique($ids)), $ids);
        self::assertNotSame($secondDepartment->id, $this->department->id);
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
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, $payload['data']['mode']);
        self::assertArrayNotHasKey('muser_id', $payload['data']['automatic_approver'] ?? []);
    }

    public function test_preview_endpoint_returns_substitute_and_manual_modes(): void
    {
        $this->leave($this->head, '2026-08-25', '2026-08-25', 1, 1, 1);
        $substituteRequest = Request::create('/approval/department-approver-preview', 'POST', [
            'employee_id' => $this->filer->id, 'filing_type' => 'cash_advance', 'from' => '2026-08-25', 'to' => '2026-08-25',
        ]);
        $substituteRequest->setUserResolver(fn () => $this->filerAccount);
        $substitutePayload = app(DepartmentApproverPreviewController::class)($substituteRequest)->getData(true);
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_SUBSTITUTE, $substitutePayload['data']['mode']);
        self::assertSame($this->substitute->id, $substitutePayload['data']['automatic_approver']['employee_id']);

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        $manualRequest = Request::create('/approval/department-approver-preview', 'POST', [
            'employee_id' => $this->head->id, 'filing_type' => 'cash_advance', 'from' => '2026-08-25', 'to' => '2026-08-25',
        ]);
        $manualRequest->setUserResolver(fn () => $headAccount);
        $manualPayload = app(DepartmentApproverPreviewController::class)($manualRequest)->getData(true);
        self::assertSame(DepartmentApproverResolver::MODE_MANUAL_REQUIRED, $manualPayload['data']['mode']);
        self::assertNotContains($this->head->id, collect($manualPayload['data']['fallback_candidates'])->pluck('employee_id')->all());
    }

    public function test_official_business_employee_store_uses_head_and_ignores_manipulated_approver(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $ob->department_approver_source);
        self::assertSame(1, (int) $ob->noteapp);
    }

    public function test_official_business_employee_store_uses_substitute_for_approved_leave_and_overlap(): void
    {
        Auth::login($this->filerAccount);
        $from = now()->addDay()->toDateString();
        $overlap = now()->addDays(2)->toDateString();
        $to = now()->addDays(3)->toDateString();
        $this->leave($this->head, $overlap, $overlap, 1, 1, 1);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest(null, $from, $to));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $ob->department_approver_source);
        self::assertSame(3.0, (float) $ob->noday);
    }

    public function test_official_business_pending_and_disapproved_head_leave_keep_head(): void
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

    public function test_official_business_head_self_filing_uses_manual_fallback(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest($this->fallbackHead->id, null, null, $headAccount));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $ob->department_approver_source);
        self::assertNotSame($this->substitute->id, $ob->noteid);
    }

    public function test_official_business_back_office_store_uses_selected_employee_department(): void
    {
        Auth::login($this->backOfficeAccount);
        $response = app(\App\Http\Controllers\Pages\Transactions\DtrFilling\ObTimeController::class)->store($this->officialBusinessBackOfficeRequest($this->filer->id, $this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->filer->dtrid, $ob->dtremid);
        self::assertSame($this->head->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $ob->department_approver_source);
    }

    public function test_official_business_back_office_store_uses_substitute_for_selected_employee(): void
    {
        Auth::login($this->backOfficeAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 1, 1, 1);
        $response = app(\App\Http\Controllers\Pages\Transactions\DtrFilling\ObTimeController::class)->store($this->officialBusinessBackOfficeRequest($this->filer->id, null, $date));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $ob->department_approver_source);
    }

    public function test_official_business_back_office_self_subject_uses_manual_fallback(): void
    {
        Auth::login($this->backOfficeAccount);
        $response = app(\App\Http\Controllers\Pages\Transactions\DtrFilling\ObTimeController::class)->store($this->officialBusinessBackOfficeRequest($this->head->id, $this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $ob = \App\Models\OBTime::query()->officialBusiness()->latest('id')->firstOrFail();
        self::assertSame($this->head->dtrid, $ob->dtremid);
        self::assertSame($this->fallbackHead->id, $ob->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $ob->department_approver_source);
    }

    public function test_official_business_no_fallback_and_historical_noteid_are_preserved(): void
    {
        $legacyId = DB::table('obtime')->insertGetId(['dtremid' => $this->filer->dtrid, 'typerec' => 2, 'dfdate' => now()->addDay()->toDateString(), 'dtdate' => now()->addDay()->toDateString(), 'noteid' => $this->substitute->id, 'department_approver_source' => null]);
        $this->department->update(['department_head_employee_id' => $this->head->id]);
        self::assertSame($this->substitute->id, (int) DB::table('obtime')->where('id', $legacyId)->value('noteid'));

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $this->fallbackHead->update(['emrem' => 0]);
        $before = \App\Models\OBTime::query()->officialBusiness()->count();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeOfficialBusinessController::class)->store($this->officialBusinessRequest(null, null, null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\OBTime::query()->officialBusiness()->count());
        }
    }

    public function test_travel_pass_store_uses_head_and_ignores_legacy_operations_manager(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $pass = \App\Models\TravelPass::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $pass->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $pass->department_approver_source);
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
        self::assertSame(200, $controller->print($pass->id)->getStatusCode());
    }

    public function test_travel_pass_store_uses_substitute_for_approved_leave(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest(null, $date))->getStatusCode());
        $pass = \App\Models\TravelPass::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $pass->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $pass->department_approver_source);
    }

    public function test_travel_pass_pending_and_disapproved_leave_keep_head(): void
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

    public function test_travel_pass_head_self_filing_and_substitute_self_filing(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest($this->fallbackHead->id, null, $headAccount))->getStatusCode());
        $pass = \App\Models\TravelPass::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $pass->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $pass->department_approver_source);

        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->firstOrFail();
        Auth::login($substituteAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest(null, null, $substituteAccount))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\TravelPass::query()->latest('id')->firstOrFail()->department_approver_employee_id);
    }

    public function test_travel_pass_invalid_and_no_fallback_candidates_are_rejected(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $before = \App\Models\TravelPass::query()->count();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest($this->head->id, null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\TravelPass::query()->count());
        }
    }

    public function test_travel_pass_no_fallback_is_rejected_without_creating_a_row(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $this->fallbackHead->update(['emrem' => 0]);
        $before = \App\Models\TravelPass::query()->count();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeTravelPassController::class)->store($this->travelPassRequest(null, null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\TravelPass::query()->count());
        }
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
            'department_approver_source' => DepartmentApproverResolver::SOURCE_HEAD,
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

    public function test_travel_order_employee_store_uses_head_and_preserves_manager_stage(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $row->department_approver_source);
        self::assertSame($this->fallbackHead->id, $row->approvid);
        self::assertSame(1, (int) $row->noteapp);
    }

    public function test_travel_order_employee_store_uses_substitute_for_partial_overlap(): void
    {
        Auth::login($this->filerAccount);
        $from = now()->addDay()->toDateString();
        $overlap = now()->addDays(2)->toDateString();
        $to = now()->addDays(3)->toDateString();
        $this->leave($this->head, $overlap, $overlap, 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest(null, $from, $to))->getStatusCode());
        $row = \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $row->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $row->department_approver_source);
    }

    public function test_travel_order_pending_and_disapproved_leave_keep_head(): void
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

    public function test_travel_order_head_self_and_backoffice_selected_employee_fallback(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest($this->fallbackHead->id, null, null, $headAccount, $this->substitute->id))->getStatusCode());
        $row = \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $row->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $row->department_approver_source);
        self::assertNotSame((int) $row->noteid, (int) $row->approvid);

        Auth::login($this->backOfficeAccount);
        self::assertSame(200, app(\App\Http\Controllers\Pages\Transactions\DtrFilling\TravelOrderController::class)->store($this->travelOrderBackOfficeRequest($this->head->id, $this->fallbackHead->id))->getStatusCode());
        $row = \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail();
        self::assertSame($this->head->dtrid, $row->dtremid);
        self::assertSame($this->fallbackHead->id, $row->noteid);
    }

    public function test_travel_order_backoffice_auto_head_and_substitute(): void
    {
        Auth::login($this->backOfficeAccount);
        self::assertSame(200, app(\App\Http\Controllers\Pages\Transactions\DtrFilling\TravelOrderController::class)->store($this->travelOrderBackOfficeRequest($this->filer->id, $this->fallbackHead->id))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail()->noteid);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Pages\Transactions\DtrFilling\TravelOrderController::class)->store($this->travelOrderBackOfficeRequest($this->filer->id, null, $date))->getStatusCode());
        $row = \App\Models\OBTime::query()->travelOrder()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $row->noteid);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $row->department_approver_source);
    }

    public function test_travel_order_historical_and_no_fallback_are_preserved(): void
    {
        $legacy = DB::table('obtime')->insertGetId(['dtremid' => $this->filer->dtrid, 'typerec' => 3, 'dfdate' => now()->addDay()->toDateString(), 'dtdate' => now()->addDay()->toDateString(), 'noteid' => $this->substitute->id, 'approvid' => $this->fallbackHead->id, 'department_approver_source' => null]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $old = DB::table('obtime')->where('id', $legacy)->first();
        self::assertSame($this->substitute->id, (int) $old->noteid);
        self::assertSame($this->fallbackHead->id, (int) $old->approvid);

        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $this->fallbackHead->update(['emrem' => 0]);
        $before = \App\Models\OBTime::query()->travelOrder()->count();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeTravelOrderController::class)->store($this->travelOrderRequest(null, null, null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\OBTime::query()->travelOrder()->count());
        }
    }

    public function test_overtime_request_store_uses_head_as_the_only_employee_side_approver(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->notedby);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $row->department_approver_source);
        self::assertNull($row->hrhead);
        self::assertNull($row->appro);
        self::assertSame(0, (int) ($row->appnoted ?? 0));
    }

    public function test_overtime_request_store_uses_substitute_and_pending_leave_keeps_head(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        $this->leave($this->head, $date, $date, 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null, $date, null, null, $this->head->id))->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $row->notedby);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $row->department_approver_source);
        self::assertNull($row->hrhead);
        self::assertNull($row->appro);

        DB::table('leavefile')->delete();
        $this->leave($this->head, $date, $date, 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null, $date))->getStatusCode());
        self::assertSame($this->head->id, \App\Models\Ovtimereq::query()->latest('id')->firstOrFail()->notedby);
    }

    public function test_overtime_head_self_filing_and_invalid_no_fallback(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest($this->fallbackHead->id, null, $headAccount, $this->substitute->id, $this->filer->id))->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $row->notedby);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $row->department_approver_source);
        self::assertNull($row->hrhead);
        self::assertNull($row->appro);

        $this->fallbackHead->update(['emrem' => 0]);
        $before = \App\Models\Ovtimereq::query()->count();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null, null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\Ovtimereq::query()->count());
        }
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

    public function test_overtime_department_approver_owns_the_only_approval_then_admin_processes_it(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->addDay()->toDateString();
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null, $date))->getStatusCode());
        $row = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $notificationService = app(\App\Services\Employee\ApprovalNotificationService::class);

        self::assertSame(1, $notificationService->pendingApprovalCounts($headAccount)['overtime_request']);
        self::assertSame(0, $notificationService->pendingApprovalCounts($substituteAccount)['overtime_request']);

        Auth::login($substituteAccount);
        $approval = Request::create('/employee/overtime-request/approval/'.$row->id.'/approve', 'POST', [
            'approved_payable_segments' => [['start' => $date.' 18:00:00', 'end' => $date.' 20:00:00']],
        ]);
        $approval->setUserResolver(fn () => $substituteAccount);
        self::assertSame(404, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->approve($approval, (int) $row->id)->getStatusCode());

        Auth::login($headAccount);
        $approval->setUserResolver(fn () => $headAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->approve($approval, (int) $row->id)->getStatusCode());
        $approved = $row->fresh();
        self::assertSame('1', (string) $approved->appnoted);
        self::assertSame('1', (string) $approved->apphead);
        self::assertSame('1', (string) $approved->appreq);
        self::assertNull($approved->appro);
        self::assertSame(0, $notificationService->pendingApprovalCounts($headAccount)['overtime_request']);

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

    public function test_overtime_substitute_and_manual_department_approvers_can_complete_the_single_approval(): void
    {
        $date = now()->addDay()->toDateString();
        Auth::login($this->filerAccount);
        $this->leave($this->head, $date, $date, 1, 1, 1);
        app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest(null, $date));
        $substituteRow = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, (int) $substituteRow->notedby);
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($substituteAccount);
        $approval = Request::create('/employee/overtime-request/approval/'.$substituteRow->id.'/approve', 'POST', [
            'approved_payable_segments' => [['start' => $date.' 18:00:00', 'end' => $date.' 20:00:00']],
        ]);
        $approval->setUserResolver(fn () => $substituteAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->approve($approval, (int) $substituteRow->id)->getStatusCode());
        self::assertSame('1', (string) $substituteRow->fresh()->appreq);

        DB::table('leavefile')->delete();
        DB::table('leavehrapp')->delete();
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($headAccount);
        app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestController::class)->store($this->overtimeRequest($this->fallbackHead->id, $date, $headAccount));
        $manualRow = \App\Models\Ovtimereq::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, (int) $manualRow->notedby);
        self::assertNull($manualRow->appro);
        $fallbackAccount = UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        Auth::login($fallbackAccount);
        $manualApproval = Request::create('/employee/overtime-request/approval/'.$manualRow->id.'/approve', 'POST', [
            'approved_payable_segments' => [['start' => $date.' 18:00:00', 'end' => $date.' 20:00:00']],
        ]);
        $manualApproval->setUserResolver(fn () => $fallbackAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeOvertimeRequestApprovalController::class)->approve($manualApproval, (int) $manualRow->id)->getStatusCode());
        self::assertSame('1', (string) $manualRow->fresh()->appreq);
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

    public function test_retention_employee_store_uses_head_and_ignores_manager_input(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->operations_manager_employee_id);
        self::assertSame($this->head->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $row->department_approver_source);
        self::assertSame('pending', $row->operations_manager_status);
        self::assertNull($row->employee_acknowledged_at);
    }

    public function test_retention_employee_store_uses_substitute_and_pending_leave_keeps_head(): void
    {
        Auth::login($this->filerAccount);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $row->department_approver_source);

        DB::table('employee_retention_requests')->delete();
        DB::table('employee_retention_request_histories')->delete();
        DB::table('leavefile')->delete();
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 0, 0, null);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest())->getStatusCode());
        self::assertSame($this->head->id, \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail()->department_approver_employee_id);
    }

    public function test_retention_employee_head_self_and_no_fallback_paths(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($this->fallbackHead->id, $headAccount))->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $row->department_approver_source);

        DB::table('employee_retention_requests')->delete();
        DB::table('employee_retention_request_histories')->delete();
        $this->fallbackHead->update(['emrem' => 0]);
        $before = \App\Models\EmployeeRetentionRequest::query()->count();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest(null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\EmployeeRetentionRequest::query()->count());
        }
    }

    public function test_retention_backoffice_selected_employee_drives_head_resolution(): void
    {
        Auth::login($this->backOfficeAccount);
        $response = app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($this->filer->id, $this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->filer->id, $row->employee_id);
        self::assertSame($this->head->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $row->department_approver_source);
    }

    public function test_retention_backoffice_substitute_and_manual_selected_employee_paths(): void
    {
        Auth::login($this->backOfficeAccount);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($this->filer->id))->getStatusCode());
        self::assertSame($this->substitute->id, \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail()->department_approver_employee_id);

        DB::table('employee_retention_requests')->delete(); DB::table('employee_retention_request_histories')->delete(); DB::table('leavefile')->delete();
        self::assertSame(200, app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($this->head->id, $this->fallbackHead->id))->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->employee_id);
        self::assertSame($this->fallbackHead->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $row->department_approver_source);
    }

    public function test_retention_withdrawal_store_uses_head_and_substitute(): void
    {
        $this->ensureRetentionBalance($this->filer);
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $row = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->operations_manager_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $row->department_approver_source);

        DB::table('employee_retention_withdrawal_requests')->delete(); DB::table('leavefile')->delete();
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest())->getStatusCode());
        self::assertSame($this->substitute->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);
    }

    public function test_retention_withdrawal_head_self_fallback_and_historical_preservation(): void
    {
        $this->ensureRetentionBalance($this->head);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id, $headAccount, $this->head))->getStatusCode());
        $row = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $row->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $row->department_approver_source);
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

    public function test_backoffice_retention_selected_employee_projection_drives_current_approver(): void
    {
        $employeeB = $this->employee('Employee B', 1);
        $employeeB->update(['accname' => 'B2', 'dept' => 2]);
        DepartmentModel::create(['name' => 'Second Retention Department', 'department_head_employee_id' => $this->fallbackHead->id, 'substitute_head_employee_id' => null]);
        Auth::login($this->backOfficeAccount);
        $preview = app(\App\Http\Controllers\Approval\DepartmentApproverPreviewController::class)(Request::create('/approval/department-approver-preview', 'POST', ['employee_id' => $employeeB->id, 'filing_type' => 'retention', 'from' => now()->toDateString(), 'to' => now()->toDateString()]))->getData(true);
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, $preview['data']['mode']);
        self::assertSame($this->fallbackHead->id, $preview['data']['automatic_approver']['employee_id']);
        self::assertSame(200, app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($employeeB->id, $this->head->id))->getStatusCode());
        $row = \App\Models\EmployeeRetentionRequest::query()->latest('id')->firstOrFail();
        self::assertSame($employeeB->id, $row->employee_id);
        self::assertSame($this->fallbackHead->id, $row->department_approver_employee_id);
    }

    public function test_retention_invalid_manual_candidates_are_rejected_and_no_fallback_is_controlled(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        foreach ([$this->head->id, $this->substitute->id, $this->filer->id] as $candidate) {
            try {
                app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($candidate, $headAccount));
                self::fail('Invalid retention fallback was accepted.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
            self::assertSame(0, DB::table('employee_retention_requests')->count());
        }
        $this->fallbackHead->update(['emrem' => 0]);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($this->fallbackHead->id, $headAccount));
            self::fail('Inactive retention fallback was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        self::assertSame(0, DB::table('employee_retention_requests')->count());
        $this->fallbackHead->update(['emrem' => 1]);
        $this->leave($this->fallbackHead, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest($this->fallbackHead->id, $headAccount));
            self::fail('Unavailable retention fallback was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        self::assertSame(0, DB::table('employee_retention_requests')->count());
        DB::table('leavefile')->delete();
        $this->fallbackHead->update(['emrem' => 0]);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionFilingController::class)->store($this->retentionRequest(null, $headAccount));
            self::fail('Retention no-fallback submission was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertStringContainsString('No available Department Head', collect($e->errors())->flatten()->implode(' '));
        }
        self::assertSame(0, DB::table('employee_retention_requests')->count());
    }

    public function test_backoffice_retention_invalid_and_no_fallback_paths_are_rejected(): void
    {
        Auth::login($this->backOfficeAccount);
        foreach ([$this->head->id, $this->substitute->id, $this->filer->id] as $candidate) {
            try {
                app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($this->head->id, $candidate));
                self::fail('Invalid Back Office retention fallback was accepted.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
            self::assertSame(0, DB::table('employee_retention_requests')->count());
        }
        $this->fallbackHead->update(['emrem' => 0]);
        try {
            app(\App\Http\Controllers\Pages\Transactions\RetentionRequestController::class)->store($this->retentionBackOfficeRequest($this->head->id));
            self::fail('Back Office retention no-fallback submission was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertStringContainsString('No available Department Head', collect($e->errors())->flatten()->implode(' '));
        }
        self::assertSame(0, DB::table('employee_retention_requests')->count());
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

    public function test_withdrawal_pending_disapproved_and_substitute_self_filing_paths(): void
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

    public function test_withdrawal_substitute_self_when_head_unavailable_and_both_unavailable_fallback(): void
    {
        $subAccount = UserModel::query()->where('employee_id', $this->substitute->id)->firstOrFail();
        $this->ensureRetentionBalance($this->substitute);
        Auth::login($subAccount);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id, $subAccount))->getStatusCode());
        $row = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $row->operations_manager_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $row->department_approver_source);

        DB::table('employee_retention_withdrawal_requests')->delete(); DB::table('leavefile')->delete();
        $this->ensureRetentionBalance($this->filer);
        $this->substitute->update(['emrem' => 0]);
        $this->leave($this->head, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        Auth::login($this->filerAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->fallbackHead->id))->getStatusCode());
        self::assertSame($this->fallbackHead->id, \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail()->operations_manager_employee_id);
    }

    public function test_withdrawal_manipulation_later_stage_and_historical_preservation(): void
    {
        $this->ensureRetentionBalance($this->filer);
        Auth::login($this->filerAccount);
        self::assertSame(200, app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($this->substitute->id))->getStatusCode());
        $row = \App\Models\EmployeeRetentionWithdrawalRequest::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $row->operations_manager_employee_id);
        self::assertSame('pending', $row->operations_manager_status);
        self::assertNull($row->approved_by);
        self::assertNull($row->approved_at);
        self::assertNull($row->released_by);
        self::assertNull($row->released_at);

        DB::table('employee_retention_withdrawal_requests')->delete();
        $id = DB::table('employee_retention_withdrawal_requests')->insertGetId(['employee_id' => $this->filer->id, 'requested_amount' => 50, 'current_balance_at_request' => 100, 'operations_manager_employee_id' => $this->substitute->id, 'operations_manager_status' => 'pending', 'status' => 'pending', 'approved_by' => null, 'released_by' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $old = DB::table('employee_retention_withdrawal_requests')->where('id', $id)->first();
        self::assertSame($this->substitute->id, (int) $old->operations_manager_employee_id);
        self::assertNull($old->department_approver_source);
        self::assertNull($old->approved_by);
        self::assertNull($old->released_by);

        DB::table('employee_retention_withdrawal_requests')->delete();
        $this->ensureRetentionBalance($this->head);
        $this->department->update(['department_head_employee_id' => $this->head->id, 'substitute_head_employee_id' => $this->substitute->id]);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        foreach ([$this->head->id, $this->substitute->id, $this->filer->id] as $candidate) {
            try {
                app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest($candidate, $headAccount));
                self::fail('Invalid withdrawal fallback was accepted.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
            self::assertSame(0, DB::table('employee_retention_withdrawal_requests')->count());
        }
        $this->fallbackHead->update(['emrem' => 0]);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeRetentionWithdrawalFilingController::class)->store($this->withdrawalRequest(null, $headAccount));
            self::fail('Withdrawal no-fallback submission was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        self::assertSame(0, DB::table('employee_retention_withdrawal_requests')->count());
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
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $cashAdvance->department_approver_source);
        self::assertSame('department_head_substitute_v1', $cashAdvance->workflow_version);
        self::assertNull($cashAdvance->operations_manager_employee_id);

        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        $print = app(EmployeeCashAdvanceController::class)->print((int) $cashAdvance->id)->render();
        self::assertStringContainsString($this->head->full_name, $print);
        self::assertStringContainsString('VERIFIED BY', $print);
        self::assertStringContainsString('APPROVED BY', $print);
        self::assertStringContainsString('NOTED BY', $print);
        self::assertStringNotContainsString('CHECKED BY', $print);
    }

    public function test_cash_advance_store_uses_substitute_after_final_head_leave(): void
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
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $cashAdvance->department_approver_source);
        self::assertNull($cashAdvance->operations_manager_employee_id);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id, 'substitute_head_employee_id' => $this->head->id]);
        $print = app(\App\Services\CashAdvancePrintService::class)->buildPrintablePayload($cashAdvance);
        $html = view('pages.print.cash_advance_request_print', $print)->render();
        self::assertStringContainsString($this->substitute->full_name, $html);
        self::assertStringNotContainsString('CHECKED BY', $html);
    }

    public function test_cash_advance_head_self_filing_accepts_manual_department_head_fallback(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);

        $request = Request::create('/employee/cash-advance/store', 'POST', [
            'requested_amount' => 175,
            'purpose' => 'Head self-filing fallback integration test',
            'authorized_for_deduction' => '1',
            'department_approver_employee_id' => $this->fallbackHead->id,
        ]);
        $request->setUserResolver(fn () => $headAccount);

        self::assertSame(200, app(EmployeeCashAdvanceController::class)->store($request)->getStatusCode());
        $cashAdvance = CashAdvance::query()->latest('id')->firstOrFail();

        self::assertSame($this->head->id, $cashAdvance->employee_id);
        self::assertSame($this->fallbackHead->id, $cashAdvance->department_approver_employee_id);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $cashAdvance->department_approver_source);
        self::assertSame('department_head_substitute_v1', $cashAdvance->workflow_version);
        self::assertNull($cashAdvance->operations_manager_employee_id);
        self::assertNotSame($this->head->id, $cashAdvance->department_approver_employee_id);
        self::assertNotSame($this->substitute->id, $cashAdvance->department_approver_employee_id);
        $this->department->update(['department_head_employee_id' => $this->substitute->id]);
        $manualHtml = view('pages.print.cash_advance_request_print', app(\App\Services\CashAdvancePrintService::class)->buildPrintablePayload($cashAdvance->fresh()))->render();
        self::assertStringContainsString($this->fallbackHead->full_name, $manualHtml);
    }

    public function test_cash_advance_both_unavailable_accepts_cross_department_manual_fallback(): void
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
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $cashAdvance->department_approver_source);
        self::assertSame('department_head_substitute_v1', $cashAdvance->workflow_version);
        self::assertNull($cashAdvance->operations_manager_employee_id);
    }

    public function test_cash_advance_manual_fallback_rejects_filing_employee_candidate(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $before = CashAdvance::query()->count();
        $request = Request::create('/employee/cash-advance/store', 'POST', [
            'requested_amount' => 185,
            'purpose' => 'Invalid fallback integration test',
            'authorized_for_deduction' => '1',
            'department_approver_employee_id' => $this->head->id,
        ]);
        $request->setUserResolver(fn () => $headAccount);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(EmployeeCashAdvanceController::class)->store($request);
        } finally {
            self::assertSame($before, CashAdvance::query()->count());
        }
    }

    public function test_cash_advance_manual_fallback_rejects_currently_ineligible_candidates(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $today = now()->toDateString();
        $this->leave($this->fallbackHead, $today, $today, 1, 1, 1);
        $inactiveHead = $this->employee('InactiveFallback', 0);
        $this->account($inactiveHead);
        DepartmentModel::create(['name' => 'Inactive Fallback', 'department_head_employee_id' => $inactiveHead->id]);

        $candidates = [
            $this->substitute->id, // configured Substitute is excluded
            $this->filer->id,      // not configured as a Department Head
            $this->fallbackHead->id, // unavailable due to approved Leave
            $inactiveHead->id,     // inactive Department Head
        ];

        foreach ($candidates as $candidateId) {
            $before = CashAdvance::query()->count();
            $request = Request::create('/employee/cash-advance/store', 'POST', [
                'requested_amount' => 186,
                'purpose' => 'Invalid fallback candidate integration test',
                'authorized_for_deduction' => '1',
                'department_approver_employee_id' => $candidateId,
            ]);
            $request->setUserResolver(fn () => $headAccount);

            try {
                app(EmployeeCashAdvanceController::class)->store($request);
                self::fail('An ineligible manual fallback candidate was accepted.');
            } catch (\Illuminate\Validation\ValidationException) {
                self::assertSame($before, CashAdvance::query()->count());
            }
        }
    }

    public function test_leave_store_uses_auto_head_and_ignores_manipulated_headapp(): void
    {
        Auth::login($this->filerAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest($this->fallbackHead->id));
        self::assertSame(200, $response->getStatusCode());
        $leave = \App\Models\LeaveFile::query()->latest('id')->firstOrFail();
        self::assertSame($this->head->id, $leave->headapp);
        self::assertSame(DepartmentApproverResolver::SOURCE_HEAD, $leave->department_approver_source);
        self::assertSame(0, (int) $leave->hrrev);
    }

    public function test_leave_store_uses_auto_substitute_for_final_head_leave(): void
    {
        Auth::login($this->filerAccount);
        $today = now()->toDateString();
        $this->leave($this->head, $today, $today, 1, 1, 1);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, $today));
        self::assertSame(200, $response->getStatusCode());
        $leave = \App\Models\LeaveFile::query()->latest('id')->firstOrFail();
        self::assertSame($this->substitute->id, $leave->headapp);
        self::assertSame(DepartmentApproverResolver::SOURCE_SUBSTITUTE, $leave->department_approver_source);
    }

    public function test_leave_pending_and_disapproved_head_leave_keep_head(): void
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

    public function test_leave_partial_multi_day_approved_overlap_uses_substitute(): void
    {
        Auth::login($this->filerAccount);
        $from = now()->addDay()->toDateString();
        $overlap = now()->addDays(2)->toDateString();
        $to = now()->addDays(3)->toDateString();
        $this->leave($this->head, $overlap, $overlap, 1, 1, 1);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, $from, $to));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->substitute->id, \App\Models\LeaveFile::query()->latest('id')->firstOrFail()->headapp);
    }

    public function test_leave_head_self_filing_accepts_only_eligible_manual_head(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest($this->fallbackHead->id, null, null, $headAccount));
        self::assertSame(200, $response->getStatusCode());
        $leave = \App\Models\LeaveFile::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $leave->headapp);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $leave->department_approver_source);
        self::assertNotSame($this->substitute->id, $leave->headapp);
    }

    public function test_leave_substitute_self_filing_uses_head_then_manual_fallback(): void
    {
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->firstOrFail();
        Auth::login($substituteAccount);
        $date = now()->addDay()->toDateString();

        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, $date, null, $substituteAccount));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->head->id, \App\Models\LeaveFile::query()->latest('id')->firstOrFail()->headapp);

        $this->leave($this->head, $date, $date, 1, 1, 1);
        $response = app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest($this->fallbackHead->id, $date, null, $substituteAccount));
        self::assertSame(200, $response->getStatusCode());
        $leave = \App\Models\LeaveFile::query()->latest('id')->firstOrFail();
        self::assertSame($this->fallbackHead->id, $leave->headapp);
        self::assertSame(DepartmentApproverResolver::SOURCE_MANUAL, $leave->department_approver_source);
    }

    public function test_leave_manual_mode_rejects_non_head_candidate_without_creating_row(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $before = \App\Models\LeaveFile::query()->count();
        $request = $this->leaveStoreRequest($this->filer->id, null, null, $headAccount);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($request);
        } finally {
            self::assertSame($before, \App\Models\LeaveFile::query()->count());
        }
    }

    public function test_leave_manual_mode_with_no_eligible_fallback_is_rejected(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $this->fallbackHead->update(['emrem' => 0]);
        $before = \App\Models\LeaveFile::query()->count();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(\App\Http\Controllers\Employee_Pages\EmployeeLeaveController::class)->store($this->leaveStoreRequest(null, now()->addDay()->toDateString(), null, $headAccount));
        } finally {
            self::assertSame($before, \App\Models\LeaveFile::query()->count());
        }
    }

    public function test_historical_leave_headapp_is_preserved_after_department_reconfiguration(): void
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

    public function test_cash_advance_store_rejects_when_no_fallback_exists(): void
    {
        Auth::login($this->filerAccount);
        $this->department->update(['department_head_employee_id' => $this->filer->id, 'substitute_head_employee_id' => $this->substitute->id]);
        $this->fallbackHead->update(['emrem' => 0]);

        $request = Request::create('/employee/cash-advance/store', 'POST', [
            'requested_amount' => 100,
            'purpose' => 'No fallback test',
            'authorized_for_deduction' => '1',
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            app(EmployeeCashAdvanceController::class)->store($request);
        } finally {
            self::assertSame(0, CashAdvance::query()->count());
        }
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

    public function test_department_setup_controller_persists_employee_ids_and_rejects_same_employee(): void
    {
        Auth::login($this->filerAccount);
        $controller = app(\App\Http\Controllers\Pages\Setup\DepartmentController::class);
        $request = Request::create('/setup/department/create', 'POST', [
            'code' => 'CRUD-1',
            'name' => 'CRUD Department',
            'department_head_employee_id' => $this->head->id,
            'substitute_head_employee_id' => $this->substitute->id,
        ]);
        $request->setUserResolver(fn () => $this->filerAccount);
        $response = $controller->createDepartment($request);
        self::assertSame(201, $response->getStatusCode());
        $created = DepartmentModel::query()->where('code', 'CRUD-1')->firstOrFail();
        self::assertSame($this->head->id, $created->department_head_employee_id);
        self::assertSame($this->substitute->id, $created->substitute_head_employee_id);

        $same = Request::create('/setup/department/create', 'POST', [
            'code' => 'CRUD-2',
            'name' => 'Invalid',
            'department_head_employee_id' => $this->head->id,
            'substitute_head_employee_id' => $this->head->id,
        ]);
        $same->setUserResolver(fn () => $this->filerAccount);
        self::assertSame(422, $controller->createDepartment($same)->getStatusCode());
    }

    public function test_department_setup_edit_preserves_legacy_headid_and_rejects_invalid_accounts(): void
    {
        Auth::login($this->filerAccount);
        $controller = app(\App\Http\Controllers\Pages\Setup\DepartmentController::class);
        $legacyHeadId = (int) $this->department->headid;
        $update = Request::create('/setup/department/update', 'POST', ['id' => $this->department->id, 'code' => 'PRIMARY', 'name' => 'Primary Updated', 'department_head_employee_id' => $this->fallbackHead->id, 'substitute_head_employee_id' => $this->head->id]);
        $update->setUserResolver(fn () => $this->filerAccount);
        self::assertSame(200, $controller->updateDepartment($update)->getStatusCode());
        $fresh = $this->department->fresh();
        self::assertSame($this->fallbackHead->id, $fresh->department_head_employee_id);
        self::assertSame($this->head->id, $fresh->substitute_head_employee_id);
        self::assertSame($legacyHeadId, (int) $fresh->headid);

        $inactive = $this->employee('Inactive Setup', 0);
        $missingAccount = $this->employee('Missing Account', 1);
        $wrongContext = $this->employee('Wrong Context', 1);
        $this->account($wrongContext, UserModel::CONTEXT_BACK_OFFICE, 'wrong');
        foreach ([$inactive->id, $missingAccount->id, $wrongContext->id, 999999] as $invalidId) {
            $request = Request::create('/setup/department/create', 'POST', ['code' => 'BAD-'.$invalidId, 'name' => 'Invalid', 'department_head_employee_id' => $invalidId, 'substitute_head_employee_id' => $this->substitute->id]);
            $request->setUserResolver(fn () => $this->filerAccount);
            self::assertSame(422, $controller->createDepartment($request)->getStatusCode());

            $invalidSubstitute = Request::create('/setup/department/create', 'POST', ['code' => 'BAD-SUB-'.$invalidId, 'name' => 'Invalid Substitute', 'department_head_employee_id' => $this->head->id, 'substitute_head_employee_id' => $invalidId]);
            $invalidSubstitute->setUserResolver(fn () => $this->filerAccount);
            self::assertSame(422, $controller->createDepartment($invalidSubstitute)->getStatusCode());
        }
        $legacyNull = DepartmentModel::create(['code' => 'NULLS', 'name' => 'Legacy Null', 'headid' => $legacyHeadId]);
        self::assertNull($legacyNull->department_head_employee_id);
        self::assertNull($legacyNull->substitute_head_employee_id);
        self::assertSame(200, $controller->loadDepartment()->getStatusCode());
    }

    public function test_resolver_excludes_unusable_heads_and_ignores_headid_superid_and_titles(): void
    {
        $missing = $this->employee('Missing Account Head', 1);
        $wrong = $this->employee('Operations Manager', 1);
        $this->account($wrong, UserModel::CONTEXT_BACK_OFFICE, 'ctx');
        $inactive = $this->employee('Inactive Head', 0);
        $permissionless = $this->employee('Permissionless Head', 1);
        $limitedRole = Role::create(['name' => 'limited-employee', 'guard_name' => 'web', 'is_employee_role' => true]);
        $limitedAccount = UserModel::create(['employee_id' => $permissionless->id, 'account_context' => UserModel::CONTEXT_EMPLOYEE, 'username' => 'limited'.$permissionless->id, 'uname' => 'limited'.$permissionless->id, 'fullname' => $permissionless->fname, 'position' => '', 'spassword' => bcrypt('secret')]);
        $limitedAccount->assignRole($limitedRole);
        DepartmentModel::create(['name' => 'Missing', 'department_head_employee_id' => $missing->id]);
        DepartmentModel::create(['name' => 'Wrong', 'department_head_employee_id' => $wrong->id]);
        DepartmentModel::create(['name' => 'Inactive', 'department_head_employee_id' => $inactive->id]);
        DepartmentModel::create(['name' => 'Permissionless', 'department_head_employee_id' => $permissionless->id]);
        $this->department->update(['department_head_employee_id' => null, 'substitute_head_employee_id' => null, 'headid' => $this->head->id]);
        $this->filer->update(['superid' => $this->substitute->id]);
        $result = $this->resolver->resolve($this->filer->fresh(), 'cash_advance', now()->toDateString());
        $ids = collect($result->fallbackCandidates)->pluck('id')->all();
        self::assertSame(DepartmentApproverResolver::MODE_MANUAL_REQUIRED, $result->mode);
        self::assertContains($this->fallbackHead->id, $ids);
        self::assertNotContains($missing->id, $ids);
        self::assertNotContains($wrong->id, $ids);
        self::assertNotContains($inactive->id, $ids);
        self::assertNotContains($permissionless->id, $ids);
        self::assertNotSame($this->head->id, $result->approver?->id);
        self::assertNotSame($this->substitute->id, $result->approver?->id);
    }

    public function test_preview_submit_recomputes_head_to_substitute_and_automatic_to_manual(): void
    {
        Auth::login($this->filerAccount);
        $date = now()->toDateString();
        $preview = Request::create('/approval/department-approver-preview', 'POST', ['employee_id' => $this->filer->id, 'filing_type' => 'cash_advance', 'from' => $date, 'to' => $date]);
        $preview->setUserResolver(fn () => $this->filerAccount);
        self::assertSame(DepartmentApproverResolver::MODE_AUTO_HEAD, app(DepartmentApproverPreviewController::class)($preview)->getData(true)['data']['mode']);
        $this->leave($this->head, $date, $date, 1, 1, 1);
        $request = Request::create('/employee/cash-advance/store', 'POST', ['requested_amount' => 100, 'purpose' => 'Concurrency substitute', 'authorized_for_deduction' => '1', 'department_approver_employee_id' => $this->fallbackHead->id]);
        $request->setUserResolver(fn () => $this->filerAccount);
        app(EmployeeCashAdvanceController::class)->store($request);
        self::assertSame($this->substitute->id, CashAdvance::query()->latest('id')->firstOrFail()->department_approver_employee_id);

        CashAdvance::query()->delete();
        $this->substitute->update(['emrem' => 0]);
        $manualRequest = Request::create('/employee/cash-advance/store', 'POST', ['requested_amount' => 100, 'purpose' => 'Concurrency manual refresh', 'authorized_for_deduction' => '1']);
        $manualRequest->setUserResolver(fn () => $this->filerAccount);
        try {
            app(EmployeeCashAdvanceController::class)->store($manualRequest);
            self::fail('Automatic-to-manual concurrency created a filing without a current fallback.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        self::assertSame(0, CashAdvance::query()->count());
    }

    public function test_notification_counts_preserve_snapshot_ownership_and_cash_advance_split(): void
    {
        DB::table('leavefile')->insert(['emid' => $this->filer->id, 'headapp' => $this->head->id, 'apprec' => 0]);
        DB::table('obtime')->insert(['dtremid' => $this->filer->dtrid, 'typerec' => 1, 'noteid' => $this->head->id, 'noteapp' => 1]);
        DB::table('travel_passes')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('obtime')->insert(['dtremid' => $this->filer->dtrid, 'typerec' => 3, 'noteid' => $this->head->id, 'approvid' => $this->fallbackHead->id, 'saplv' => 1]);
        DB::table('ovtimereq')->insert(['emid' => $this->filer->id, 'notedby' => (string) $this->head->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_HEAD, 'appreq' => 0, 'delclaim' => 0]);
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

    public function test_notification_counts_follow_stored_snapshot_owners_for_migrated_and_historical_pages(): void
    {
        DB::table('travel_passes')->insert([
            'employee_id' => $this->filer->id,
            'department_approver_employee_id' => $this->substitute->id,
            'department_approver_source' => DepartmentApproverResolver::SOURCE_SUBSTITUTE,
            'operations_manager_employee_id' => null,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('obtime')->insert(['dtremid' => $this->filer->dtrid, 'typerec' => 1, 'noteid' => $this->fallbackHead->id, 'noteapp' => 1, 'department_approver_source' => DepartmentApproverResolver::SOURCE_MANUAL]);
        DB::table('employee_retention_requests')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'department_approver_employee_id' => $this->head->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_HEAD, 'request_origin' => 'employee_filed', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('employee_retention_withdrawal_requests')->insert(['employee_id' => $this->filer->id, 'requested_amount' => 10, 'operations_manager_employee_id' => $this->head->id, 'department_approver_employee_id' => $this->head->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_HEAD, 'operations_manager_status' => 'pending', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        $service = app(\App\Services\Employee\ApprovalNotificationService::class);
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $substituteAccount = UserModel::query()->where('employee_id', $this->substitute->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();
        $fallbackAccount = UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->firstOrFail();

        self::assertSame(1, $service->pendingApprovalCounts($substituteAccount)['travel_pass']);
        self::assertSame(0, $service->pendingApprovalCounts($headAccount)['travel_pass']);
        self::assertSame(1, $service->pendingApprovalCounts($fallbackAccount)['official_business']);
        self::assertSame(0, $service->pendingApprovalCounts($headAccount)['official_business']);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['employee_retention_requests']);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['retention_withdrawal_requests']);

        DB::table('travel_passes')->insert(['employee_id' => $this->filer->id, 'operations_manager_employee_id' => $this->head->id, 'department_approver_employee_id' => null, 'department_approver_source' => null, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $this->department->update(['department_head_employee_id' => $this->fallbackHead->id]);
        self::assertSame(1, $service->pendingApprovalCounts($headAccount)['travel_pass']);
        self::assertSame(1, $service->pendingApprovalCounts($fallbackAccount)['official_business']);
    }

    public function test_notification_counts_keep_overtime_claim_vale_atd_and_service_charge_on_their_own_pages(): void
    {
        DB::table('ovtimereq')->insert(['emid' => $this->filer->id, 'notedby' => $this->head->id, 'department_approver_source' => DepartmentApproverResolver::SOURCE_HEAD, 'appnoted' => 0, 'apphead' => 0, 'appreq' => 0, 'reqclaim' => 0, 'appreqclaim' => 0, 'hrrecclaim' => 0, 'delclaim' => 0]);
        DB::table('employee_retention_requests')->insert(['employee_id' => $this->head->id, 'request_origin' => 'admin_created', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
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

    public function test_manual_preview_revalidates_current_mode_candidate_leave_and_account(): void
    {
        $headAccount = UserModel::query()->where('employee_id', $this->head->id)->firstOrFail();
        Auth::login($headAccount);
        $manual = Request::create('/approval/department-approver-preview', 'POST', ['employee_id' => $this->head->id, 'filing_type' => 'cash_advance', 'from' => now()->toDateString(), 'to' => now()->toDateString()]);
        $manual->setUserResolver(fn () => $headAccount);
        self::assertSame(DepartmentApproverResolver::MODE_MANUAL_REQUIRED, app(DepartmentApproverPreviewController::class)($manual)->getData(true)['data']['mode']);

        $this->department->update(['department_head_employee_id' => $this->substitute->id, 'substitute_head_employee_id' => $this->head->id]);
        $request = Request::create('/employee/cash-advance/store', 'POST', ['requested_amount' => 100, 'purpose' => 'Manual became automatic', 'authorized_for_deduction' => '1', 'department_approver_employee_id' => $this->fallbackHead->id]);
        $request->setUserResolver(fn () => $headAccount);
        app(EmployeeCashAdvanceController::class)->store($request);
        self::assertSame($this->substitute->id, CashAdvance::query()->latest('id')->firstOrFail()->department_approver_employee_id);

        CashAdvance::query()->delete();
        $this->department->update(['department_head_employee_id' => $this->head->id, 'substitute_head_employee_id' => $this->substitute->id]);
        $this->leave($this->fallbackHead, now()->toDateString(), now()->toDateString(), 1, 1, 1);
        try {
            app(EmployeeCashAdvanceController::class)->store($request);
            self::fail('A fallback Head who became unavailable was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        DB::table('leavefile')->delete();
        UserModel::query()->where('employee_id', $this->fallbackHead->id)->where('account_context', UserModel::CONTEXT_EMPLOYEE)->update(['account_context' => UserModel::CONTEXT_BACK_OFFICE]);
        try {
            app(EmployeeCashAdvanceController::class)->store($request);
            self::fail('A fallback Head who lost Employee account eligibility was accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertNotEmpty($e->errors());
        }
        self::assertSame(0, CashAdvance::query()->count());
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
        self::assertNotNull($retentionRelease->employee_retention_transaction_id);
        self::assertNotEmpty($retentionRelease->payroll_run_key);

        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)->where('payid', $retentionDeductionId)->where('eeamt', 1000)->count());
        self::assertSame(75.0, (float) DB::table('payrelease')->where('emid', $this->filer->id)->where('payid', $otherDeductionId)->value('eeamt'));

        $cashRelease = DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('employee_account_charge_id', $chargeId)->where('employee_account_charge_schedule_id', $cashScheduleId)->sole();
        self::assertSame(1000.0, (float) $cashRelease->eeamt);
        self::assertSame('custom', $cashRelease->payroll_coverage_type);
        self::assertSame('2026-08-12', (string) $cashRelease->payroll_coverage_from);
        self::assertSame('2026-08-27', (string) $cashRelease->payroll_coverage_to);

        $transaction = \App\Models\EmployeeRetentionTransaction::query()->whereKey($retentionRelease->employee_retention_transaction_id)->firstOrFail();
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
        self::assertSame('August 2026 / 30th Cutoff', $transactionPayload['payroll_period_label']);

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

        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
        self::assertSame(200.0, app(\App\Services\Report\RetentionPayrollSummaryReportDataService::class)
            ->build(['month' => 8, 'year' => 2026, 'period_id' => 2])['total']);
        self::assertSame(1, DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('retention_source_type', 'payroll_deduction')->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->count());
        self::assertSame(1, DB::table('employee_account_charge_deductions')->where('employee_account_charge_id', $chargeId)->where('status', 'posted')->count());

        Auth::login($this->backOfficeAccount);
        $releaseRequest = Request::create('/transaction/payroll-sheet/release', 'POST', $filters + [
            'employee_id' => $this->filer->id,
        ]);
        $releaseRequest->setUserResolver(fn () => $this->backOfficeAccount);
        app(\App\Http\Controllers\Pages\Transactions\Payroll\PayrollSheetController::class)
            ->release($releaseRequest);
        self::assertSame(0, DB::table('payrelease')->where('emid', $this->filer->id)
            ->where('lmnth', 8)->where('lyr', 2026)->where('payprd', 2)->where('payrel', 0)->count());

        $this->expectException(\App\Exceptions\ReleasedPayrollLockedException::class);
        app(\App\Services\Payroll\PayrollSalaryGenerationService::class)->generate($filters);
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
        self::assertSame(['year' => 2026, 'month' => 8, 'cutoff' => 1, 'label' => 'August 2026 — 15th Cutoff'], $payload['start']);
        self::assertSame(10, $payload['schedule_count']);
    }

    private function seedFixtures(): void
    {
        $this->head = $this->employee('Head', 1);
        $this->substitute = $this->employee('Substitute', 1);
        $this->fallbackHead = $this->employee('Fallback', 1);
        $this->filer = $this->employee('Filer', 1);
        $this->department = DepartmentModel::create(['name' => 'Primary', 'department_head_employee_id' => $this->head->id, 'substitute_head_employee_id' => $this->substitute->id, 'headid' => 9001]);
        DepartmentModel::create(['name' => 'Fallback', 'department_head_employee_id' => $this->fallbackHead->id]);
        $this->filer->update(['dept' => $this->department->id]);
        $this->head->update(['dept' => $this->department->id]);
        $this->substitute->update(['dept' => $this->department->id]);
        $this->fallbackHead->update(['dept' => $this->department->id]);
        $this->roleAndPermissions();
        $this->filerAccount = $this->account($this->filer);
        $this->account($this->head);
        $this->account($this->substitute);
        $this->account($this->fallbackHead);
        $this->backOfficeAccount = $this->account($this->fallbackHead, UserModel::CONTEXT_BACK_OFFICE, 'bo');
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
            'operations manager cash advance approvals approve',
            'operations manager cash advance approvals view',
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
            'employee retention withdrawal filing',
            'operations manager retention approvals view',
            'operations manager retention approvals approve',
            'operations manager retention withdrawal approvals view',
            'operations manager retention withdrawal approvals approve',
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
        Schema::create('employee', fn (Blueprint $t) => [$t->increments('id'), $t->string('ecode')->nullable(), $t->string('fname')->nullable(), $t->string('mname')->nullable(), $t->string('lname')->nullable(), $t->string('accname')->nullable(), $t->string('designation')->nullable(), $t->string('bankacc')->nullable(), $t->string('employee_type')->nullable(), $t->integer('dept')->nullable(), $t->integer('branch')->nullable(), $t->integer('emrem')->default(1), $t->integer('dtrid')->nullable(), $t->integer('empos')->nullable(), $t->integer('superid')->nullable(), $t->string('work_category', 30)->default('office')]);
        Schema::create('emposition', fn (Blueprint $t) => [$t->increments('id'), $t->string('title')->nullable()]);
        Schema::create('combranch', fn (Blueprint $t) => [$t->increments('id'), $t->string('code')->nullable(), $t->string('name')->nullable(), $t->string('address')->nullable(), $t->string('telno')->nullable(), $t->integer('headid')->nullable()]);
        Schema::create('comoffice', fn (Blueprint $t) => [$t->increments('id'), $t->string('code')->nullable(), $t->string('name')->nullable(), $t->integer('headid')->nullable(), $t->unsignedInteger('department_head_employee_id')->nullable(), $t->unsignedInteger('substitute_head_employee_id')->nullable()]);
        Schema::create('muser', fn (Blueprint $t) => [$t->increments('id'), $t->integer('employee_id')->nullable(), $t->string('account_context')->nullable(), $t->string('username')->unique(), $t->string('uname')->nullable(), $t->string('fullname')->nullable(), $t->string('position')->nullable(), $t->string('spassword')->nullable()]);
        Schema::create('roles', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->boolean('is_employee_role')->default(false), $t->timestamps(), $t->unique(['name', 'guard_name'])]);
        Schema::create('permissions', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('guard_name'), $t->string('permission_context')->nullable(), $t->string('fname')->nullable(), $t->string('group')->nullable(), $t->string('sub_group')->nullable(), $t->string('sub_name')->nullable(), $t->timestamps(), $t->unique(['name', 'guard_name'])]);
        Schema::create('model_has_roles', fn (Blueprint $t) => [$t->unsignedBigInteger('role_id'), $t->string('model_type'), $t->unsignedBigInteger('model_id'), $t->primary(['role_id', 'model_id', 'model_type'])]);
        Schema::create('model_has_permissions', fn (Blueprint $t) => [$t->unsignedBigInteger('permission_id'), $t->string('model_type'), $t->unsignedBigInteger('model_id'), $t->primary(['permission_id', 'model_id', 'model_type'])]);
        Schema::create('role_has_permissions', fn (Blueprint $t) => [$t->unsignedBigInteger('permission_id'), $t->unsignedBigInteger('role_id'), $t->primary(['permission_id', 'role_id'])]);
        Schema::create('leavefile', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('emdtrid')->nullable(), $t->date('filingdate')->nullable(), $t->string('modleave')->nullable(), $t->string('modname')->nullable(), $t->integer('spentleave')->nullable(), $t->string('spentname')->nullable(), $t->decimal('noworkday', 10, 2)->nullable(), $t->date('dincfdate')->nullable(), $t->date('dinctdate')->nullable(), $t->decimal('slnoday', 10, 2)->nullable(), $t->decimal('vlnoday', 10, 2)->nullable(), $t->decimal('leavenoday', 10, 2)->nullable(), $t->text('purpose')->nullable(), $t->integer('commu')->nullable(), $t->decimal('appday', 10, 2)->nullable(), $t->decimal('appwpay', 10, 2)->nullable(), $t->string('appdayname')->nullable(), $t->decimal('appother', 10, 2)->nullable(), $t->integer('apprec')->nullable(), $t->string('apprecname')->nullable(), $t->integer('hrapp')->nullable(), $t->integer('headapp')->nullable(), $t->decimal('remslnoday', 10, 2)->nullable(), $t->decimal('remvlnoday', 10, 2)->nullable(), $t->integer('hrrev')->nullable(), $t->string('department_approver_source')->nullable()]);
        Schema::create('leavehrapp', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('leavefile'), $t->integer('rem')->nullable()]);
        Schema::create('leavesuperapp', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('leavefile'), $t->integer('rem')->nullable()]);
        Schema::create('emleaverec', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->decimal('remvleave', 10, 2)->default(10), $t->decimal('remsleave', 10, 2)->default(10)]);
        Schema::create('leaveconsume', fn (Blueprint $t) => [$t->increments('int'), $t->unsignedInteger('leavefile')->nullable(), $t->date('dateeffect')->nullable(), $t->decimal('sl', 10, 2)->default(0), $t->decimal('vl', 10, 2)->default(0), $t->unsignedInteger('emid')->nullable()]);
        Schema::create('ulog', fn (Blueprint $t) => [$t->increments('logid'), $t->text('activity')->nullable(), $t->string('module_key')->nullable(), $t->string('action_key')->nullable(), $t->unsignedInteger('actor_user_id')->nullable(), $t->unsignedInteger('employee_id')->nullable(), $t->timestamp('logged_at')->nullable()]);
        Schema::create('salarygrade', fn (Blueprint $t) => [$t->increments('id'), $t->decimal('sgamount', 12, 2)->default(0), $t->decimal('sghalf', 12, 2)->default(0), $t->decimal('dayamt', 12, 2)->default(0)]);
        Schema::create('emsalary', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('salid')->nullable(), $t->integer('emstat')->default(0), $t->integer('ohs')->default(0), $t->decimal('salary', 12, 2)->default(0)]);
        Schema::create('payrelease', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('emid'), $t->unsignedInteger('payid')->default(1), $t->unsignedInteger('paytype')->default(1), $t->unsignedTinyInteger('lmnth'), $t->unsignedSmallInteger('lyr'), $t->unsignedTinyInteger('payprd'), $t->boolean('payrel')->default(false), $t->boolean('onhold')->default(false), $t->decimal('eeamt', 12, 2)->default(0), $t->decimal('eramt', 12, 2)->default(0), $t->decimal('amount', 12, 2)->default(0), $t->unsignedInteger('lnid')->default(0), $t->unsignedInteger('empro')->default(0), $t->string('payroll_coverage_type', 30)->nullable(), $t->date('payroll_coverage_from')->nullable(), $t->date('payroll_coverage_to')->nullable(), $t->unsignedInteger('employee_account_charge_id')->nullable(), $t->unsignedInteger('employee_account_charge_schedule_id')->nullable(), $t->string('charge_source_type')->nullable(), $t->string('payroll_run_key')->nullable(), $t->unsignedInteger('employee_retention_transaction_id')->nullable(), $t->string('retention_source_type')->nullable()]);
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
        Schema::create('cash_advance_additional_deduction_requests', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_account_charge_id'), $t->unsignedInteger('employee_id'), $t->decimal('requested_amount', 12, 2), $t->decimal('approved_amount', 12, 2)->nullable(), $t->date('requested_effective_date'), $t->date('approved_effective_date')->nullable(), $t->boolean('authorization_confirmed')->default(false), $t->text('employee_reason')->nullable(), $t->string('status', 30)->default('pending'), $t->text('rejection_reason')->nullable(), $t->unsignedInteger('reviewed_by_user_id')->nullable(), $t->dateTime('reviewed_at')->nullable(), $t->timestamps()]);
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
        Schema::create('benefit', fn (Blueprint $t) => [$t->increments('id'), $t->string('code')->nullable(), $t->string('name')->nullable(), $t->integer('typebeni')->nullable(), $t->decimal('ratebeni', 12, 2)->nullable(), $t->integer('ssscon')->default(0)]);
        Schema::create('ovtime', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('dtremid')->nullable(), $t->date('dfdate')->nullable(), $t->date('dtdate')->nullable(), $t->text('lpurpos')->nullable(), $t->string('inam')->nullable(), $t->string('outam')->nullable(), $t->string('inpm')->nullable(), $t->string('outpm')->nullable(), $t->decimal('ratehr', 12, 2)->nullable(), $t->unsignedInteger('benifid')->nullable(), $t->unsignedInteger('otreq')->nullable()]);
        Schema::create('ovtimerec', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('dtremid')->nullable(), $t->unsignedInteger('ovtimeid')->nullable(), $t->date('ddate')->nullable(), $t->string('ftime')->nullable(), $t->decimal('ratehr', 12, 2)->nullable(), $t->unsignedInteger('benifid')->nullable(), $t->decimal('nohrs', 10, 3)->nullable(), $t->string('inam')->nullable(), $t->string('outam')->nullable(), $t->string('inpm')->nullable(), $t->string('outpm')->nullable(), $t->unsignedInteger('otreq')->nullable()]);
        Schema::create('service_charge_filings', fn (Blueprint $t) => [$t->increments('id'), $t->unsignedInteger('employee_id'), $t->date('filing_date'), $t->decimal('service_charge_amount', 12, 2), $t->string('status')->default('pending'), $t->unsignedInteger('approved_by')->nullable(), $t->boolean('applied_to_payroll')->default(false), $t->timestamps()]);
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

        (require database_path('migrations/2026_08_24_000014_make_travel_pass_operations_manager_nullable.php'))->up();
        (require database_path('migrations/2026_08_25_000003_add_canonical_cutoff_scheduling_to_retention.php'))->up();
        (require database_path('migrations/2026_08_26_000004_normalize_muser_positions.php'))->up();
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
