<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MobileApiSecurityContractTest extends TestCase
{
    public function test_private_mobile_routes_have_persisted_token_middleware(): void
    {
        $routes = $this->source('routes/api.php');
        self::assertStringContainsString("'mobile.auth'", $routes);
        self::assertStringContainsString("'mobile.auth:backoffice'", $routes);
        self::assertStringContainsString("Route::post('login', 'login')", $routes);
        self::assertStringContainsString("Route::post('attendance/record', 'attendanceRecord')", $routes);
        self::assertStringContainsString("Route::post('attendance/history-all'", $routes);
    }

    public function test_token_contract_is_persisted_and_revocable(): void
    {
        $middleware = $this->source('app/Http/Mobile/Middleware/AuthenticateMobileToken.php');
        $controller = $this->source('app/Http/Mobile/Controllers/MobileApiController.php');
        $migration = $this->source('database/migrations/2026_09_18_000001_create_mobile_api_tokens_table.php');

        self::assertStringContainsString("hash('sha256', \$matches[1])", $middleware);
        self::assertStringContainsString("whereNull('revoked_at')", $middleware);
        self::assertStringContainsString("where('expires_at', '>', now())", $middleware);
        self::assertStringContainsString("'revoked_at' => now()", $controller);
        self::assertStringContainsString("'token_hash' => hash('sha256', \$plainToken)", $controller);
        self::assertStringNotContainsString('md5(', $controller);
        self::assertStringContainsString("\$table->char('token_hash', 64)->unique()", $migration);
        self::assertStringContainsString("\$table->dateTime('expires_at')", $migration);
        self::assertStringNotContainsString("\$table->timestamp('expires_at')", $migration);
    }

    public function test_mobile_identity_is_server_derived_and_cross_employee_ids_are_rejected(): void
    {
        $middleware = $this->source('app/Http/Mobile/Middleware/AuthenticateMobileToken.php');
        self::assertStringContainsString('requested resource is not owned by this account', $middleware);
        self::assertStringContainsString("'emid' => (string) \$employee->id", $middleware);
        self::assertStringContainsString("'dtrid' => (string) \$employee->dtrid", $middleware);
    }

    public function test_mobile_attendance_uses_idempotency_locking_and_canonical_evaluation(): void
    {
        $service = $this->source('app/Services/MobileAttendanceIngestionService.php');
        self::assertStringContainsString("where('idempotency_key', \$key)", $service);
        self::assertStringContainsString('lockForUpdate()', $service);
        self::assertStringContainsString('reevaluateStoredDay', $service);
        self::assertStringContainsString('mobile_attendance_requests', $service);
        self::assertStringContainsString("between:-90,90", $this->source('app/Http/Mobile/Controllers/MobileApiController.php'));
        self::assertStringContainsString("between:-180,180", $this->source('app/Http/Mobile/Controllers/MobileApiController.php'));
    }

    public function test_mobile_events_and_notifications_are_owner_scoped(): void
    {
        $controller = $this->source('app/Http/Mobile/Controllers/MobileApiController.php');
        self::assertStringContainsString("->where('a.employee_id', (int) \$r['emid'])", $controller);
        self::assertStringContainsString("->where('emid',(int)\$request->emid)", $controller);
        self::assertStringNotContainsString('Auto-create the assignment row', $controller);
    }

    public function test_backoffice_login_and_event_attendance_keep_runtime_context_safe(): void
    {
        $controller = $this->source('app/Http/Mobile/Controllers/MobileApiController.php');
        self::assertStringContainsString("'employee' => \$employee === null", $controller);
        self::assertStringContainsString("use (\$event, \$request, \$serverTime, \$lat, \$lng, \$distance, \$prefix)", $controller);
    }

    public function test_weekly_periods_are_documented_as_a_distinct_domain(): void
    {
        $valueObject = $this->source('app/ValueObjects/WeeklyPayrollPeriod.php');
        $controller = $this->source('app/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        self::assertStringContainsString('class WeeklyPayrollPeriod', $valueObject);
        self::assertStringContainsString("'4' =>", $controller);
        self::assertStringContainsString("'8' =>", $controller);
    }

    private function source(string $relativePath): string
    {
        $source = file_get_contents(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        self::assertIsString($source);

        return $source;
    }
}
