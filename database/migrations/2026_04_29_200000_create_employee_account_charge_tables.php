<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('cash_advances')) {
            Schema::create('cash_advances', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->decimal('requested_amount', 12, 2);
                $table->decimal('approved_amount', 12, 2)->nullable();
                $table->text('purpose');
                $table->string('preferred_terms', 255)->nullable();
                $table->dateTime('requested_at')->index();
                $table->boolean('authorized_for_deduction')->default(false);
                $table->dateTime('authorized_at')->nullable();
                $table->unsignedInteger('authorized_by_user_id')->nullable()->index();
                $table->string('status', 30)->default('pending')->index();
                $table->unsignedInteger('approved_by_user_id')->nullable()->index();
                $table->dateTime('approved_at')->nullable();
                $table->unsignedInteger('rejected_by_user_id')->nullable()->index();
                $table->dateTime('rejected_at')->nullable();
                $table->text('rejected_reason')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'status']);
            });
        }

        if (!Schema::hasTable('employee_account_charges')) {
            Schema::create('employee_account_charges', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->string('source_type', 50)->index();
                $table->unsignedBigInteger('source_id')->nullable()->index();
                $table->unsignedInteger('deduction_id')->nullable()->index();
                $table->decimal('original_amount', 12, 2)->default(0);
                $table->decimal('approved_amount', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->decimal('remaining_balance', 12, 2)->default(0);
                $table->decimal('deduction_per_payroll', 12, 2)->default(0);
                $table->unsignedSmallInteger('number_of_payments')->default(0);
                $table->decimal('retention_amount', 12, 2)->default(0);
                $table->unsignedTinyInteger('start_month')->nullable();
                $table->unsignedSmallInteger('start_year')->nullable();
                $table->unsignedTinyInteger('start_pay_period')->nullable();
                $table->unsignedTinyInteger('end_month')->nullable();
                $table->unsignedSmallInteger('end_year')->nullable();
                $table->unsignedTinyInteger('end_pay_period')->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->boolean('authorized_for_deduction')->default(false);
                $table->dateTime('authorized_at')->nullable();
                $table->unsignedInteger('authorized_by_user_id')->nullable()->index();
                $table->unsignedInteger('approved_by_user_id')->nullable()->index();
                $table->dateTime('approved_at')->nullable();
                $table->unsignedInteger('rejected_by_user_id')->nullable()->index();
                $table->dateTime('rejected_at')->nullable();
                $table->text('rejected_reason')->nullable();
                $table->text('remarks')->nullable();
                $table->unsignedInteger('created_by')->nullable()->index();
                $table->unsignedInteger('updated_by')->nullable()->index();
                $table->timestamps();

                $table->index(['employee_id', 'status']);
                $table->index(['source_type', 'source_id']);
            });
        }

        if (!Schema::hasTable('employee_account_charge_schedules')) {
            Schema::create('employee_account_charge_schedules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_account_charge_id')->index('eac_sched_charge_idx');
                $table->unsignedTinyInteger('payroll_month');
                $table->unsignedSmallInteger('payroll_year');
                $table->unsignedTinyInteger('payroll_period');
                $table->decimal('scheduled_amount', 12, 2)->default(0);
                $table->decimal('deducted_amount', 12, 2)->default(0);
                $table->decimal('remaining_after', 12, 2)->default(0);
                $table->string('status', 30)->default('pending')->index();
                $table->date('due_date')->nullable();
                $table->timestamps();

                $table->unique(
                    ['employee_account_charge_id', 'payroll_month', 'payroll_year', 'payroll_period'],
                    'eac_schedule_period_unique'
                );
                $table->index(['payroll_month', 'payroll_year', 'payroll_period'], 'eac_sched_payroll_period_idx');
            });
        }

        if (
            Schema::hasTable('employee_account_charge_schedules')
            && !$this->indexExists('employee_account_charge_schedules', 'eac_sched_payroll_period_idx')
        ) {
            Schema::table('employee_account_charge_schedules', function (Blueprint $table) {
                $table->index(['payroll_month', 'payroll_year', 'payroll_period'], 'eac_sched_payroll_period_idx');
            });
        }

        if (!Schema::hasTable('employee_account_charge_deductions')) {
            Schema::create('employee_account_charge_deductions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_account_charge_id')->index('eac_ded_charge_idx');
                $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable()->index('eac_ded_schedule_idx');
                $table->unsignedInteger('employee_id')->index();
                $table->unsignedTinyInteger('payroll_month');
                $table->unsignedSmallInteger('payroll_year');
                $table->unsignedTinyInteger('payroll_period');
                $table->unsignedInteger('deduction_id')->nullable()->index();
                $table->decimal('amount', 12, 2)->default(0);
                $table->unsignedInteger('payrelease_emid')->nullable();
                $table->unsignedInteger('payrelease_payid')->nullable();
                $table->unsignedSmallInteger('payrelease_paytype')->nullable();
                $table->string('status', 30)->default('posted')->index();
                $table->dateTime('posted_at')->nullable();
                $table->dateTime('reversed_at')->nullable();
                $table->unsignedInteger('created_by')->nullable()->index();
                $table->timestamps();

                $table->unique(
                    ['employee_account_charge_id', 'payroll_month', 'payroll_year', 'payroll_period'],
                    'eac_deduction_period_unique'
                );
                $table->index(['employee_id', 'payroll_month', 'payroll_year', 'payroll_period'], 'eac_ded_emp_period_idx');
            });
        }

        if (
            Schema::hasTable('employee_account_charge_deductions')
            && !$this->indexExists('employee_account_charge_deductions', 'eac_ded_schedule_idx')
        ) {
            Schema::table('employee_account_charge_deductions', function (Blueprint $table) {
                $table->index('employee_account_charge_schedule_id', 'eac_ded_schedule_idx');
            });
        }

        if (!Schema::hasTable('employee_account_charge_histories')) {
            Schema::create('employee_account_charge_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('employee_account_charge_id')->nullable()->index('eac_hist_charge_idx');
                $table->unsignedBigInteger('cash_advance_id')->nullable()->index();
                $table->unsignedInteger('employee_id')->nullable()->index();
                $table->string('action', 60)->index();
                $table->text('description');
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->unsignedInteger('actor_user_id')->nullable()->index();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (!Schema::hasColumn('payrelease', 'employee_account_charge_id')) {
                    $table->unsignedBigInteger('employee_account_charge_id')->nullable()->after('lnid')->index('payrelease_eac_id_idx');
                }

                if (!Schema::hasColumn('payrelease', 'employee_account_charge_schedule_id')) {
                    $table->unsignedBigInteger('employee_account_charge_schedule_id')->nullable()->after('employee_account_charge_id')->index('payrelease_eac_sched_idx');
                }

                if (!Schema::hasColumn('payrelease', 'charge_source_type')) {
                    $table->string('charge_source_type', 50)->nullable()->after('employee_account_charge_schedule_id')->index('payrelease_charge_source_idx');
                }
            });
        }

        if (Schema::hasTable('deduction')) {
            $exists = DB::table('deduction')
                ->where('name', 'Cash Advance/Bale Deduction')
                ->orWhere('code', 'CASH_ADVANCE')
                ->exists();

            if (!$exists) {
                DB::table('deduction')->insert([
                    'code' => 'CASH_ADVANCE',
                    'name' => 'Cash Advance/Bale Deduction',
                    'obliga' => '0',
                    'deductype' => '0',
                    'contritype' => '2',
                    'groupto' => '0',
                    'taxable' => '0',
                    'ssscon' => 0,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (Schema::hasColumn('payrelease', 'charge_source_type')) {
                    $table->dropIndex('payrelease_charge_source_idx');
                    $table->dropColumn('charge_source_type');
                }

                if (Schema::hasColumn('payrelease', 'employee_account_charge_schedule_id')) {
                    $table->dropIndex('payrelease_eac_sched_idx');
                    $table->dropColumn('employee_account_charge_schedule_id');
                }

                if (Schema::hasColumn('payrelease', 'employee_account_charge_id')) {
                    $table->dropIndex('payrelease_eac_id_idx');
                    $table->dropColumn('employee_account_charge_id');
                }
            });
        }

        Schema::dropIfExists('employee_account_charge_histories');
        Schema::dropIfExists('employee_account_charge_deductions');
        Schema::dropIfExists('employee_account_charge_schedules');
        Schema::dropIfExists('employee_account_charges');
        Schema::dropIfExists('cash_advances');
    }

    private function indexExists(string $table, string $index): bool
    {
        $indexes = DB::select('SHOW INDEX FROM `' . $table . '`');

        foreach ($indexes as $row) {
            if (($row->Key_name ?? null) === $index) {
                return true;
            }
        }

        return false;
    }
};
