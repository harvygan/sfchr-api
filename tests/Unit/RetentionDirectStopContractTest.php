<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class RetentionDirectStopContractTest extends TestCase
{
    private function read(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function test_direct_stop_backend_is_transactional_and_fail_closed_for_audit(): void
    {
        $service = $this->read('app/Services/RetentionStopService.php');
        $controller = $this->read('app/Http/Controllers/Pages/Transactions/RetentionRequestController.php');
        $route = $this->read('routes/web.php');

        self::assertStringContainsString('function directStopByAdmin', $service);
        self::assertStringContainsString('DB::transaction', $service);
        self::assertGreaterThanOrEqual(3, substr_count($service, 'lockForUpdate'));
        self::assertStringContainsString('assertDirectStopTraceabilityAvailable', $service);
        self::assertStringContainsString('retention_admin_direct_stopped', $service);
        self::assertStringContainsString("'confirmed' => ['accepted']", $controller);
        self::assertStringContainsString('transaction retention direct stop', $controller);
        self::assertStringContainsString("/{id}/direct-stop", $route);
    }

    public function test_direct_stop_traceability_and_admin_permission_contract_are_present(): void
    {
        $model = $this->read('app/Models/EmployeeRetentionStopRequest.php');
        $migration = $this->read('database/migrations/2026_11_02_000001_add_direct_stop_traceability_to_retention_stop_requests.php');
        $seeder = $this->read('database/seeders/DirectStopRetentionPermissionSeeder.php');

        self::assertStringContainsString("ORIGIN_ADMIN_DIRECT = 'admin_direct'", $model);
        self::assertStringContainsString('direct_actor_user_id', $model);
        self::assertStringContainsString("'origin'", $migration);
        self::assertStringContainsString("'direct_actor_user_id'", $migration);
        self::assertStringContainsString("where('name', self::ADMIN_ROLE)", $seeder);
        self::assertStringContainsString("where('guard_name', self::GUARD)", $seeder);
        self::assertStringContainsString('updateOrInsert', $seeder);
        self::assertStringNotContainsString("where('name', 'like'", $seeder);
        self::assertStringNotContainsString("where('name', 'hr')", $seeder);
    }

    public function test_direct_stop_is_only_available_from_details_and_issued_items_monitoring_is_guarded(): void
    {
        $view = $this->read('resources/views/pages/transaction/retention_requests.blade.php');
        $javascript = $this->read('public/js/transaction/retention_requests.js');
        $routes = $this->read('routes/web.php');

        self::assertStringContainsString('retentionRequestDetailsStopButton', $view);
        self::assertStringContainsString('retentionDirectStopModal', $view);
        self::assertStringContainsString('openDirectStopFromDetails', $javascript);
        self::assertStringContainsString('direct_stop_eligible', $javascript);
        self::assertStringContainsString("middleware('permission:report company issued items')", $routes);
    }
}
