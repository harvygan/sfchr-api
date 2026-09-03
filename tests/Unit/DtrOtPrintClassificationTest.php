<?php

namespace Tests\Unit;

use App\Http\Controllers\Pages\Transactions\DailyTimeRecord\DtrRecordController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class DtrOtPrintClassificationTest extends TestCase
{
    #[DataProvider('benefitClassifications')]
    public function test_processed_ot_benefit_controls_print_suffix(string $benefitCode, ?string $holiday, bool $restDay): void
    {
        $controller = (new ReflectionClass(DtrRecordController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(DtrRecordController::class, 'resolveDtrOtClassification');

        self::assertSame([$holiday, $restDay], $method->invoke($controller, [$benefitCode], 'rh', true));
    }

    public static function benefitClassifications(): array
    {
        return [
            'regular holiday' => ['RH-OT', 'rh', false],
            'regular holiday rest day' => ['RH-RD-OT', 'rh', true],
            'special holiday' => ['SH-OT', 'snw', false],
            'special holiday rest day' => ['SH-RD-OT', 'snw', true],
            'rest day' => ['RD-OT', null, true],
            'regular day' => ['R-OT', null, false],
        ];
    }

    public function test_holiday_attendance_is_not_excluded_from_printed_undertime(): void
    {
        $appPath = dirname(__DIR__, 2) . '/app';
        $controller = file_get_contents($appPath . '/Http/Controllers/Pages/Transactions/DailyTimeRecord/DtrRecordController.php');
        $service = file_get_contents($appPath . '/Services/DTR/DtrEvaluationService.php');

        self::assertStringNotContainsString(
            'isset($approvedObDates[$normalizedEvalDate]) || isset($holidayMap[$normalizedEvalDate])',
            $controller
        );
        self::assertStringNotContainsString(
            'isset($approvedObDates[$date]) || isset($holidayMap[$date])',
            $controller
        );
        self::assertStringContainsString(
            'A holiday changes the pay classification, but it does not erase an',
            $service
        );
    }
}
