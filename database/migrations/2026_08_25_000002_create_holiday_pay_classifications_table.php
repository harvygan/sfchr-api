<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('holiday_pay_classifications')) {
            return;
        }

        Schema::create('holiday_pay_classifications', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->decimal('default_worked_pay_percentage', 7, 2)->nullable();
            $table->string('default_no_work_pay_mode', 30)->default('no_pay');
            $table->decimal('default_no_work_pay_percentage', 7, 2)->nullable();
            $table->decimal('default_ot_percentage', 7, 2)->nullable();
            $table->decimal('default_rest_day_percentage', 7, 2)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $now = now();
        Illuminate\Support\Facades\DB::table('holiday_pay_classifications')->insert([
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
                'created_at' => $now,
                'updated_at' => $now,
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
                'created_at' => $now,
                'updated_at' => $now,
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
                'created_at' => $now,
                'updated_at' => $now,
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
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_pay_classifications');
    }
};
