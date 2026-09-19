<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CashAdvanceFilingService;
use App\Services\CashAdvancePurposeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class CashAdvancePurposeFilingIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Cash Advance purpose filing tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropIfExists('cash_advance_purposes');
        Schema::dropIfExists('cash_advance_filing_settings');

        Schema::create('cash_advance_purposes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 160);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_priority')->default(false);
            $table->boolean('requires_specify')->default(false);
            $table->unsignedInteger('created_by_user_id')->nullable();
            $table->unsignedInteger('updated_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_advance_filing_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type', 30)->default('global');
            $table->string('scope_key', 80)->unique();
            $table->string('filing_status', 20)->default('open');
            $table->unsignedInteger('changed_by_user_id')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('cash_advance_purposes')->insert([
            ['code' => 'travel', 'name' => 'Travel', 'is_active' => true, 'is_priority' => false, 'requires_specify' => false, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'medical', 'name' => 'Medical', 'is_active' => true, 'is_priority' => true, 'requires_specify' => false, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'school_fee', 'name' => 'School Fee', 'is_active' => true, 'is_priority' => false, 'requires_specify' => false, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'others', 'name' => 'Others', 'is_active' => true, 'is_priority' => false, 'requires_specify' => true, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'inactive', 'name' => 'Inactive Purpose', 'is_active' => false, 'is_priority' => true, 'requires_specify' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('cash_advance_filing_settings')->insert([
            'scope_type' => 'global',
            'scope_key' => 'global',
            'filing_status' => 'open',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function test_active_purposes_resolve_by_database_id_and_inactive_purposes_are_rejected(): void
    {
        $travel = DB::table('cash_advance_purposes')->where('code', 'travel')->first();
        $medical = DB::table('cash_advance_purposes')->where('code', 'medical')->first();
        $inactive = DB::table('cash_advance_purposes')->where('code', 'inactive')->first();

        $resolvedTravel = app(CashAdvancePurposeService::class)->resolveForFiling((int) $travel->id);
        self::assertSame((int) $travel->id, (int) $resolvedTravel->id);
        self::assertSame('Travel', $resolvedTravel->name);
        self::assertFalse($resolvedTravel->is_priority);
        self::assertFalse($resolvedTravel->requires_specify);

        $resolvedMedical = app(CashAdvancePurposeService::class)->resolveForFiling((int) $medical->id);
        self::assertTrue($resolvedMedical->is_priority);
        self::assertFalse($resolvedMedical->requires_specify);

        try {
            app(CashAdvancePurposeService::class)->resolveForFiling((int) $inactive->id);
            self::fail('Inactive purpose should not be valid for a new filing.');
        } catch (ValidationException $exception) {
            self::assertSame('Select a valid active Cash Advance purpose.', $exception->errors()['purpose_id'][0]);
        }
    }

    public function test_specify_is_server_authoritative_and_trimmed_only_for_configured_purposes(): void
    {
        $othersId = (int) DB::table('cash_advance_purposes')->where('code', 'others')->value('id');
        $travelId = (int) DB::table('cash_advance_purposes')->where('code', 'travel')->value('id');
        $service = app(CashAdvancePurposeService::class);

        foreach ([null, '', '   '] as $blank) {
            try {
                $service->resolveForFiling($othersId, $blank);
                self::fail('Blank Specify value should be rejected for a requiring purpose.');
            } catch (ValidationException $exception) {
                self::assertArrayHasKey('purpose_specify', $exception->errors());
            }
        }

        $resolved = $service->resolveForFiling($othersId, '  Family emergency  ');
        self::assertSame('Others', $resolved->name);
        self::assertTrue($resolved->requires_specify);

        try {
            $service->resolveForFiling($travelId, 'Spoofed Specify');
            self::fail('Specify should not be accepted for a purpose that does not require it.');
        } catch (ValidationException $exception) {
            self::assertSame('Specify is only available for purposes configured to require it.', $exception->errors()['purpose_specify'][0]);
        }
    }

    public function test_open_closed_gate_and_snapshot_contract_use_resolved_purpose_configuration(): void
    {
        $controller = file_get_contents(base_path('app/Http/Controllers/Employee_Pages/EmployeeCashAdvanceController.php'));
        self::assertStringContainsString('$this->filingService->isOpen() || $purpose->is_priority', $controller);
        self::assertStringContainsString("'cash_advance_purpose_id' => \$purpose->id", $controller);
        self::assertStringContainsString("'purpose_name_snapshot' => \$purpose->name", $controller);
        self::assertStringContainsString("'purpose_is_priority_snapshot' => (bool) \$purpose->is_priority", $controller);
        self::assertStringContainsString("'purpose_specify' => \$purpose->requires_specify", $controller);
        self::assertStringContainsString("'filing_gate_status' => \$filingGateStatus", $controller);

        $filingService = app(CashAdvanceFilingService::class);
        self::assertTrue($filingService->isOpen());

        DB::table('cash_advance_filing_settings')->update(['filing_status' => 'closed']);
        self::assertFalse($filingService->isOpen());

        $travel = DB::table('cash_advance_purposes')->where('code', 'travel')->first();
        $medical = DB::table('cash_advance_purposes')->where('code', 'medical')->first();
        $gate = static fn (string $status, bool $priority): string => $status === CashAdvanceFilingService::STATUS_OPEN || $priority ? 'actionable' : 'held';

        self::assertSame('held', $gate($filingService->status(), (bool) $travel->is_priority));
        self::assertSame('actionable', $gate($filingService->status(), (bool) $medical->is_priority));
    }

    public function test_employee_markup_and_submitter_bind_the_configured_database_id(): void
    {
        $blade = file_get_contents(base_path('resources/views/pages/employee_page/filling/cash_advance/index.blade.php'));
        $javascript = file_get_contents(base_path('public/js/employee_page/filling/cash_advance/cash_advance.js'));

        self::assertStringContainsString('name="purpose_id" id="purposeId"', $blade);
        self::assertStringContainsString('value="{{ $purpose->id }}"', $blade);
        self::assertStringNotContainsString('name="purpose"', $blade);
        self::assertStringContainsString('id="purposeSpecifyGroup" hidden', $blade);
        self::assertStringContainsString('data-requires-specify', $blade);
        self::assertStringContainsString("const purposeId = String($('#purposeId').val() || '').trim();", $javascript);
        self::assertStringContainsString("payload.set('purpose_id', purposeId);", $javascript);
        self::assertStringContainsString('syncPurposeSpecify();', $javascript);
        self::assertStringContainsString("'purpose_id.required' => 'Please select a Purpose / Reason.'", file_get_contents(base_path('app/Http/Controllers/Employee_Pages/EmployeeCashAdvanceController.php')));
    }
}
