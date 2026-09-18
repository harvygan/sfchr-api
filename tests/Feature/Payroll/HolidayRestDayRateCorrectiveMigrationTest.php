<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Authorization\DestructiveDatabaseGuard;
use Tests\TestCase;

final class HolidayRestDayRateCorrectiveMigrationTest extends TestCase
{
    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('AUTH_CTX_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Holiday corrective migration tests require disposable MariaDB.');
        }

        DestructiveDatabaseGuard::assertSafeLaravelConnection(app()->environment(), DB::connection());
        Schema::dropAllTables();
        $this->createSchema();
        $this->migration = require database_path('migrations/2026_09_13_000001_normalize_legacy_holiday_rest_day_total_rates.php');
    }

    public function test_it_normalizes_only_known_legacy_holiday_and_classification_signatures(): void
    {
        $this->insertHoliday('regular', '78.00');
        $this->insertHoliday('special_non_working', '26.00');
        $this->insertClassification('regular', '78.00');
        $this->insertClassification('special_non_working', '26.00');

        $this->migration->up();

        self::assertSame('130.00', $this->holidayValue('regular'));
        self::assertSame('150.00', $this->holidayValue('special_non_working'));
        self::assertSame('130.00', $this->classificationValue('regular'));
        self::assertSame('150.00', $this->classificationValue('special_non_working'));
    }

    public function test_it_preserves_already_correct_custom_null_and_unrelated_values_in_a_mixed_dataset(): void
    {
        $this->insertHoliday('regular', '78.00');
        $this->insertHoliday('regular', '130.00');
        $this->insertHoliday('regular', '140.00');
        $this->insertHoliday('special_non_working', '26.00');
        $this->insertHoliday('special_non_working', '150.00');
        $this->insertHoliday('special_non_working', '160.00');
        $this->insertHoliday('company', '78.00');
        $this->insertHoliday('other', null);

        $this->insertClassification('regular', '78.00');
        $this->insertClassification('special_non_working', '26.00');
        $this->insertClassification('company', '78.00');
        $this->insertClassification('other', null);

        $this->migration->up();

        self::assertSame(['130.00', '130.00', '140.00'], $this->holidayValues('regular'));
        self::assertSame(['150.00', '150.00', '160.00'], $this->holidayValues('special_non_working'));
        self::assertSame('78.00', $this->holidayValue('company'));
        self::assertNull($this->holidayValue('other'));
        self::assertSame('130.00', $this->classificationValue('regular'));
        self::assertSame('150.00', $this->classificationValue('special_non_working'));
        self::assertSame('78.00', $this->classificationValue('company'));
        self::assertNull($this->classificationValue('other'));
    }

    public function test_it_is_idempotent_without_obsolete_factor_columns(): void
    {
        self::assertFalse(Schema::hasColumn('holiday', 'rest_day_factor_percentage'));
        self::assertFalse(Schema::hasColumn('holiday_pay_classifications', 'default_rest_day_factor_percentage'));
        $this->insertHoliday('regular', '78.00');
        $this->insertClassification('special_non_working', '26.00');

        $this->migration->up();
        $first = [$this->holidayValue('regular'), $this->classificationValue('special_non_working')];
        $this->migration->up();

        self::assertSame(['130.00', '150.00'], $first);
        self::assertSame($first, [$this->holidayValue('regular'), $this->classificationValue('special_non_working')]);
        self::assertSame(0, DB::table('holiday')->where('holiday_type', 'regular')->where('rest_day_percentage', 78.00)->count());
        self::assertSame(0, DB::table('holiday_pay_classifications')->where('code', 'special_non_working')->where('default_rest_day_percentage', 26.00)->count());

        $this->migration->down();
        self::assertSame('130.00', $this->holidayValue('regular'));
        self::assertSame('150.00', $this->classificationValue('special_non_working'));
    }

    public function test_classification_defaults_are_independent_and_preserve_current_or_custom_values(): void
    {
        $this->insertClassification('regular', '130.00');
        $this->insertClassification('special_non_working', '150.00');

        $this->migration->up();
        self::assertSame('130.00', $this->classificationValue('regular'));
        self::assertSame('150.00', $this->classificationValue('special_non_working'));

        DB::table('holiday_pay_classifications')->where('code', 'regular')
            ->update(['default_rest_day_percentage' => 140.00]);
        DB::table('holiday_pay_classifications')->where('code', 'special_non_working')
            ->update(['default_rest_day_percentage' => 160.00]);

        $this->migration->up();
        self::assertSame('140.00', $this->classificationValue('regular'));
        self::assertSame('160.00', $this->classificationValue('special_non_working'));
        self::assertSame(0, DB::table('holiday')->count());
    }

    public function test_it_coexists_with_the_prior_cleanup_when_obsolete_factor_columns_exist(): void
    {
        Schema::table('holiday', function (Blueprint $table): void {
            $table->decimal('rest_day_factor_percentage', 7, 2)->nullable();
        });
        Schema::table('holiday_pay_classifications', function (Blueprint $table): void {
            $table->decimal('default_rest_day_factor_percentage', 7, 2)->nullable();
        });
        DB::table('holiday')->insert([
            'holiday_type' => 'regular', 'rest_day_percentage' => 78.00, 'rest_day_factor_percentage' => 130.00,
        ]);
        DB::table('holiday_pay_classifications')->insert([
            'code' => 'special_non_working', 'default_rest_day_percentage' => 26.00,
            'default_rest_day_factor_percentage' => 150.00,
        ]);

        $prior = require database_path('migrations/2026_09_06_000002_remove_rest_day_factor_percentage.php');
        $prior->up();
        $this->migration->up();

        self::assertFalse(Schema::hasColumn('holiday', 'rest_day_factor_percentage'));
        self::assertFalse(Schema::hasColumn('holiday_pay_classifications', 'default_rest_day_factor_percentage'));
        self::assertSame('130.00', $this->holidayValue('regular'));
        self::assertSame('150.00', $this->classificationValue('special_non_working'));
    }

    public function test_empty_and_no_matching_tables_succeed_without_changes(): void
    {
        $this->migration->up();
        self::assertSame(0, DB::table('holiday')->count());
        self::assertSame(0, DB::table('holiday_pay_classifications')->count());

        $this->insertHoliday('regular', '140.00');
        $this->insertClassification('special_non_working', '160.00');
        $this->migration->up();

        self::assertSame('140.00', $this->holidayValue('regular'));
        self::assertSame('160.00', $this->classificationValue('special_non_working'));
    }

    private function createSchema(): void
    {
        Schema::create('holiday', function (Blueprint $table): void {
            $table->id();
            $table->string('holiday_type', 50)->nullable();
            $table->decimal('rest_day_percentage', 7, 2)->nullable();
        });
        Schema::create('holiday_pay_classifications', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->decimal('default_rest_day_percentage', 7, 2)->nullable();
        });
    }

    private function insertHoliday(string $type, ?string $value): void
    {
        DB::table('holiday')->insert(['holiday_type' => $type, 'rest_day_percentage' => $value]);
    }

    private function insertClassification(string $code, ?string $value): void
    {
        DB::table('holiday_pay_classifications')->insert(['code' => $code, 'default_rest_day_percentage' => $value]);
    }

    private function holidayValue(string $type): ?string
    {
        $value = DB::table('holiday')->where('holiday_type', $type)->value('rest_day_percentage');

        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    /** @return array<int, string> */
    private function holidayValues(string $type): array
    {
        return DB::table('holiday')->where('holiday_type', $type)->orderBy('id')->pluck('rest_day_percentage')
            ->map(fn ($value): string => number_format((float) $value, 2, '.', ''))->all();
    }

    private function classificationValue(string $code): ?string
    {
        $value = DB::table('holiday_pay_classifications')->where('code', $code)->value('default_rest_day_percentage');

        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }
}
