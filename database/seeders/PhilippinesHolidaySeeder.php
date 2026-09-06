<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PhilippinesHolidaySeeder extends Seeder
{
    /**
     * Seed the nationwide Philippine holidays for 2026.
     *
     * Holiday settings are explicit for both cases:
     * - pay_percentage: rate when the employee works on the holiday;
     * - no_work_pay_mode: treatment when the employee has no work;
     * - ot_percentage: OT factor multiplied by the worked-holiday rate.
     * - rest_day_percentage: total first-eight-hours rate for rest-day work
     *   (130% for regular holidays, 150% for special non-working holidays).
     */
    public function run(): void
    {
        $this->seedPayClassifications();

        if (! Schema::hasTable('holiday')) {
            $this->command?->warn('Skipping Philippine holidays: the holiday table does not exist.');
            return;
        }

        $regularHoliday = [
            'holiday_type' => 'regular',
            'pay_mode' => 'percentage',
            'pay_percentage' => 200.00,
            'no_work_pay_mode' => 'regular_rate',
            'no_work_pay_percentage' => null,
            'ot_percentage' => 130.00,
            'rest_day_percentage' => 130.00,
            'is_paid' => true,
        ];

        $specialNonWorkingDay = [
            'holiday_type' => 'special_non_working',
            'pay_mode' => 'percentage',
            'pay_percentage' => 130.00,
            'no_work_pay_mode' => 'no_pay',
            'no_work_pay_percentage' => null,
            'ot_percentage' => 130.00,
            'rest_day_percentage' => 150.00,
            'is_paid' => true,
        ];

        $holidays = [
            // Regular holidays under Proclamation No. 1006, including the
            // separately proclaimed 2026 Eid'l Fitr and Eid'l Adha dates.
            ['date' => '2026-01-01', 'description' => "New Year's Day", 'rules' => $regularHoliday],
            ['date' => '2026-03-20', 'description' => "Eid'l Fitr (Feast of Ramadhan)", 'rules' => $regularHoliday],
            ['date' => '2026-04-02', 'description' => 'Maundy Thursday', 'rules' => $regularHoliday],
            ['date' => '2026-04-03', 'description' => 'Good Friday', 'rules' => $regularHoliday],
            ['date' => '2026-04-09', 'description' => 'Araw ng Kagitingan', 'rules' => $regularHoliday],
            ['date' => '2026-05-01', 'description' => 'Labor Day', 'rules' => $regularHoliday],
            ['date' => '2026-05-27', 'description' => "Eid'l Adha (Feast of Sacrifice)", 'rules' => $regularHoliday],
            ['date' => '2026-06-12', 'description' => 'Independence Day', 'rules' => $regularHoliday],
            ['date' => '2026-08-31', 'description' => 'National Heroes Day', 'rules' => $regularHoliday],
            ['date' => '2026-11-30', 'description' => 'Bonifacio Day', 'rules' => $regularHoliday],
            ['date' => '2026-12-25', 'description' => 'Christmas Day', 'rules' => $regularHoliday],
            ['date' => '2026-12-30', 'description' => 'Rizal Day', 'rules' => $regularHoliday],

            // Special non-working days under Proclamation No. 1006.
            ['date' => '2026-02-17', 'description' => 'Chinese New Year', 'rules' => $specialNonWorkingDay],
            ['date' => '2026-04-04', 'description' => 'Black Saturday', 'rules' => $specialNonWorkingDay],
            ['date' => '2026-08-21', 'description' => 'Ninoy Aquino Day', 'rules' => $specialNonWorkingDay],
            ['date' => '2026-11-01', 'description' => "All Saints' Day", 'rules' => $specialNonWorkingDay],
            ['date' => '2026-11-02', 'description' => "All Souls' Day", 'rules' => $specialNonWorkingDay],
            ['date' => '2026-12-08', 'description' => 'Feast of the Immaculate Conception of Mary', 'rules' => $specialNonWorkingDay],
            ['date' => '2026-12-24', 'description' => 'Christmas Eve', 'rules' => $specialNonWorkingDay],
            ['date' => '2026-12-31', 'description' => 'Last Day of the Year', 'rules' => $specialNonWorkingDay],
        ];

        foreach ($holidays as $holiday) {
            DB::table('holiday')->updateOrInsert(
                [
                    'ddate' => $holiday['date'],
                    'branchhol' => 0,
                ],
                array_merge(
                    [
                        'typehol' => 0,
                        'title' => $holiday['description'],
                    ],
                    $holiday['rules']
                )
            );
        }

        $this->command?->info(sprintf('Seeded %d nationwide Philippine holidays for 2026.', count($holidays)));
    }

    private function seedPayClassifications(): void
    {
        if (! Schema::hasTable('holiday_pay_classifications')) {
            $this->command?->warn('Skipping holiday pay classifications: the classification table does not exist.');
            return;
        }

        $now = now();
        $classifications = [
            [
                'code' => 'regular',
                'name' => 'Regular Holiday',
                'description' => 'Regular holiday rules. Work is paid at the configured holiday rate; no-work treatment is configured separately.',
                'default_worked_pay_percentage' => 200.00,
                'default_no_work_pay_mode' => 'regular_rate',
                'default_no_work_pay_percentage' => null,
                'default_ot_percentage' => 130.00,
                'default_rest_day_percentage' => 130.00,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'special_non_working',
                'name' => 'Special Non-Working Holiday',
                'description' => 'Special non-working holiday rules. No-work treatment is normally no pay; configure as required by company policy.',
                'default_worked_pay_percentage' => 130.00,
                'default_no_work_pay_mode' => 'no_pay',
                'default_no_work_pay_percentage' => null,
                'default_ot_percentage' => 130.00,
                'default_rest_day_percentage' => 150.00,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'code' => 'company',
                'name' => 'Company Holiday',
                'description' => 'Company-defined holiday policy.',
                'default_worked_pay_percentage' => 100.00,
                'default_no_work_pay_mode' => 'no_pay',
                'default_no_work_pay_percentage' => null,
                'default_ot_percentage' => 130.00,
                'default_rest_day_percentage' => 0.00,
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'other',
                'name' => 'Other',
                'description' => 'Other organization-specific holiday classification.',
                'default_worked_pay_percentage' => null,
                'default_no_work_pay_mode' => 'no_pay',
                'default_no_work_pay_percentage' => null,
                'default_ot_percentage' => 130.00,
                'default_rest_day_percentage' => 0.00,
                'sort_order' => 4,
                'is_active' => true,
            ],
        ];

        foreach ($classifications as $classification) {
            DB::table('holiday_pay_classifications')->insertOrIgnore(array_merge(
                $classification,
                [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            ));
        }

        $this->command?->info(sprintf('Ensured %d default holiday pay classifications.', count($classifications)));
    }
}
