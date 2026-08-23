<?php

namespace Tests\Feature\Authorization;

use App\Services\Authorization\AuthorizationContextDeploymentInspector;
use App\Services\Authorization\AuthorizationContextReadinessService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class BenefitMigrationAuthorizationCompatibilityTest extends AuthorizationContextTestCase
{
    protected function seedLegacyAuthorizationData(): void
    {
        Schema::create('benefit', function (Blueprint $table): void {
            $table->id();
            $table->string('computation_type')->nullable();
        });

        $benefit = require database_path('migrations/2026_08_22_000001_add_half_day_mode_to_benefit_table.php');
        $benefit->up();
    }

    public function test_benefit_migration_can_precede_authorization_stage_one_and_two(): void
    {
        $this->assertTrue(Schema::hasColumn('benefit', 'per_day_half_day_mode'));
        $this->assertTrue(app(AuthorizationContextReadinessService::class)->inspect(true)['ready']);
        $this->assertTrue(app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true)['ready']);
        $this->assertTrue(app(AuthorizationContextDeploymentInspector::class)->inspectCutoverReadiness(true)['ready']);
    }

    public function test_pending_benefit_migration_can_run_after_stage_two_without_authorization_drift(): void
    {
        $benefit = require database_path('migrations/2026_08_22_000001_add_half_day_mode_to_benefit_table.php');
        $benefit->down();
        $this->assertFalse(Schema::hasColumn('benefit', 'per_day_half_day_mode'));

        $benefit->up();

        $this->assertTrue(Schema::hasColumn('benefit', 'per_day_half_day_mode'));
        $this->assertTrue(app(AuthorizationContextReadinessService::class)->inspect(true)['ready']);
        $this->assertTrue(app(AuthorizationContextDeploymentInspector::class)->inspectEnforcementReadiness(true)['ready']);
        $this->assertTrue(app(AuthorizationContextDeploymentInspector::class)->inspectCutoverReadiness(true)['ready']);
    }
}
