<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Controllers\MobileApiController;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

final class MobileApiDateValidationTest extends TestCase
{
    public function test_status_date_accepts_a_canonical_valid_calendar_date(): void
    {
        self::assertSame('2026-09-24', $this->validatedDate('2026-09-24'));
    }

    #[DataProvider('invalidDates')]
    public function test_status_date_rejects_noncanonical_or_impossible_dates(mixed $date): void
    {
        $this->expectException(ValidationException::class);

        $this->validatedDate($date);
    }

    public static function invalidDates(): array
    {
        return [
            'impossible day' => ['2026-02-31'],
            'invalid month' => ['2026-13-01'],
            'text' => ['not-a-date'],
            'trailing text' => ['2026-09-24anything'],
            'SQL-shaped input' => ["' OR 1=1 --"],
            'empty string' => [''],
            'null' => [null],
        ];
    }

    public function test_status_endpoints_remain_backoffice_scoped_and_keep_bound_date_query(): void
    {
        $routes = file_get_contents(base_path('routes/api.php'));
        $controller = file_get_contents(app_path('Http/Mobile/Controllers/MobileApiController.php'));

        self::assertIsString($routes);
        self::assertIsString($controller);
        $start = strpos($controller, 'public function statusToday(');
        $end = strpos($controller, 'public function monthStatus(', $start ?: 0);
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $statusMethods = substr($controller, $start, $end - $start);

        self::assertStringContainsString("'mobile.auth:backoffice'", $routes);
        self::assertStringContainsString("Route::post('employees/status-today', 'statusToday')", $routes);
        self::assertStringContainsString("Route::post('overview/counts-today', 'countsToday')", $routes);
        self::assertStringContainsString('->whereDate(\'d.dtrdate\', $date)', $statusMethods);
        self::assertStringContainsString('->selectRaw("e.id as emid, TRIM(CONCAT_WS', $statusMethods);
        self::assertStringNotContainsString('substr((string) $request->dtrdate, 0, 10)', $statusMethods);
    }

    private function validatedDate(mixed $date): string
    {
        $controller = (new ReflectionClass(MobileApiController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(MobileApiController::class, 'validatedStatusDate');
        $method->setAccessible(true);

        return $method->invoke($controller, Request::create('/api/employees/status-today', 'POST', [
            'dtrdate' => $date,
        ]));
    }
}
