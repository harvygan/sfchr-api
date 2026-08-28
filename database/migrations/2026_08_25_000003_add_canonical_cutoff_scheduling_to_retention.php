<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addRequestColumns();
        $this->addSettingsColumns();
        $this->createSchedulesTable();
        $this->addTransactionScheduleColumns();
        $this->addWithdrawalSnapshotColumns();
        $this->addAccountChargeScheduleUniqueIndex();
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_account_charge_schedules') && $this->hasIndex('employee_account_charge_schedules', 'eac_schedule_canonical_period_unique')) {
            Schema::table('employee_account_charge_schedules', fn (Blueprint $table) => $table->dropUnique('eac_schedule_canonical_period_unique'));
        }

        if (Schema::hasTable('employee_retention_transactions')) {
            Schema::table('employee_retention_transactions', function (Blueprint $table): void {
                if (Schema::hasColumn('employee_retention_transactions', 'employee_retention_schedule_id')) {
                    $table->dropIndex('ert_schedule_run_type_idx');
                    $table->dropIndex('ert_schedule_idx');
                    $table->dropColumn('employee_retention_schedule_id');
                }
            });
        }

        if (Schema::hasTable('employee_retention_withdrawal_requests')) {
            Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table): void {
                $columns = [
                    'snapshot_start_year', 'snapshot_start_month', 'snapshot_start_pay_period',
                    'snapshot_end_year', 'snapshot_end_month', 'snapshot_end_pay_period',
                ];
                $existing = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn('employee_retention_withdrawal_requests', $column)));
                if ($existing !== []) {
                    $table->dropColumn($existing);
                }
            });
        }
        Schema::dropIfExists('employee_retention_schedules');
        $this->dropSettingsColumns();
        $this->dropRequestColumns();
    }

    private function addRequestColumns(): void
    {
        if (!Schema::hasTable('employee_retention_requests')) {
            return;
        }

        Schema::table('employee_retention_requests', function (Blueprint $table): void {
            if (!Schema::hasColumn('employee_retention_requests', 'deduction_method')) {
                $table->string('deduction_method', 30)->default('fixed_amount')->after('deduction_type');
            }
            if (!Schema::hasColumn('employee_retention_requests', 'deduction_percentage')) {
                $table->decimal('deduction_percentage', 7, 4)->nullable()->after('deduction_amount');
            }
            if (!Schema::hasColumn('employee_retention_requests', 'end_year')) {
                $table->unsignedSmallInteger('end_year')->nullable()->after('start_pay_period');
            }
            if (!Schema::hasColumn('employee_retention_requests', 'end_month')) {
                $table->unsignedTinyInteger('end_month')->nullable()->after('end_year');
            }
            if (!Schema::hasColumn('employee_retention_requests', 'end_pay_period')) {
                $table->unsignedTinyInteger('end_pay_period')->nullable()->after('end_month');
            }
            if (!Schema::hasColumn('employee_retention_requests', 'scheduled_installment_count')) {
                $table->unsignedInteger('scheduled_installment_count')->default(0)->after('end_pay_period');
            }
        });

        if (!$this->hasIndex('employee_retention_requests', 'err_end_period_idx')) {
            Schema::table('employee_retention_requests', fn (Blueprint $table) => $table->index(['end_year', 'end_month', 'end_pay_period'], 'err_end_period_idx'));
        }
    }

    private function addSettingsColumns(): void
    {
        if (!Schema::hasTable('employee_retention_settings')) {
            return;
        }

        Schema::table('employee_retention_settings', function (Blueprint $table): void {
            if (!Schema::hasColumn('employee_retention_settings', 'deduction_method')) {
                $table->string('deduction_method', 30)->default('fixed_amount')->after('deduction_type');
            }
            if (!Schema::hasColumn('employee_retention_settings', 'deduction_percentage')) {
                $table->decimal('deduction_percentage', 7, 4)->nullable()->after('deduction_amount');
            }
            foreach (['start_year', 'start_month', 'start_pay_period', 'end_year', 'end_month', 'end_pay_period'] as $column) {
                if (!Schema::hasColumn('employee_retention_settings', $column)) {
                    $definition = match ($column) {
                        'start_year', 'end_year' => fn (Blueprint $table) => $table->unsignedSmallInteger($column)->nullable(),
                        default => fn (Blueprint $table) => $table->unsignedTinyInteger($column)->nullable(),
                    };
                    $definition($table);
                }
            }
        });

        if (!$this->hasIndex('employee_retention_settings', 'ers_start_period_idx')) {
            Schema::table('employee_retention_settings', fn (Blueprint $table) => $table->index(['start_year', 'start_month', 'start_pay_period'], 'ers_start_period_idx'));
        }
        if (!$this->hasIndex('employee_retention_settings', 'ers_end_period_idx')) {
            Schema::table('employee_retention_settings', fn (Blueprint $table) => $table->index(['end_year', 'end_month', 'end_pay_period'], 'ers_end_period_idx'));
        }
    }

    private function createSchedulesTable(): void
    {
        if (Schema::hasTable('employee_retention_schedules')) {
            return;
        }

        Schema::create('employee_retention_schedules', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_retention_setting_id');
            $table->unsignedBigInteger('employee_retention_request_id');
            $table->unsignedInteger('installment_sequence');
            $table->unsignedSmallInteger('payroll_year');
            $table->unsignedTinyInteger('payroll_month');
            $table->unsignedTinyInteger('payroll_period');
            $table->string('deduction_method', 30);
            $table->decimal('scheduled_amount', 12, 2)->nullable();
            $table->decimal('deducted_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('pending');
            $table->string('payroll_run_key', 180)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['employee_retention_setting_id', 'payroll_year', 'payroll_month', 'payroll_period'], 'ersched_setting_period_unique');
            $table->index(['payroll_year', 'payroll_month', 'payroll_period', 'status'], 'ersched_payroll_due_idx');
            $table->index(['employee_retention_request_id', 'installment_sequence'], 'ersched_request_sequence_idx');
        });
    }

    private function addTransactionScheduleColumns(): void
    {
        if (!Schema::hasTable('employee_retention_transactions')) {
            return;
        }

        if (!Schema::hasColumn('employee_retention_transactions', 'employee_retention_schedule_id')) {
            Schema::table('employee_retention_transactions', fn (Blueprint $table) => $table->unsignedBigInteger('employee_retention_schedule_id')->nullable()->after('retention_setting_id'));
        }
        if (!$this->hasIndex('employee_retention_transactions', 'ert_schedule_idx')) {
            Schema::table('employee_retention_transactions', fn (Blueprint $table) => $table->index('employee_retention_schedule_id', 'ert_schedule_idx'));
        }
        if (!$this->hasIndex('employee_retention_transactions', 'ert_schedule_run_type_idx')) {
            Schema::table('employee_retention_transactions', fn (Blueprint $table) => $table->index(['employee_retention_schedule_id', 'payroll_run_key', 'transaction_type'], 'ert_schedule_run_type_idx'));
        }
    }

    private function addWithdrawalSnapshotColumns(): void
    {
        if (!Schema::hasTable('employee_retention_withdrawal_requests')) {
            return;
        }

        Schema::table('employee_retention_withdrawal_requests', function (Blueprint $table): void {
            foreach (['snapshot_start_year', 'snapshot_end_year'] as $column) {
                if (!Schema::hasColumn('employee_retention_withdrawal_requests', $column)) {
                    $table->unsignedSmallInteger($column)->nullable();
                }
            }
            foreach (['snapshot_start_month', 'snapshot_start_pay_period', 'snapshot_end_month', 'snapshot_end_pay_period'] as $column) {
                if (!Schema::hasColumn('employee_retention_withdrawal_requests', $column)) {
                    $table->unsignedTinyInteger($column)->nullable();
                }
            }
        });
    }

    private function addAccountChargeScheduleUniqueIndex(): void
    {
        if (Schema::hasTable('employee_account_charge_schedules') && !$this->hasIndex('employee_account_charge_schedules', 'eac_schedule_canonical_period_unique')) {
            Schema::table('employee_account_charge_schedules', fn (Blueprint $table) => $table->unique(['employee_account_charge_id', 'payroll_year', 'payroll_month', 'payroll_period'], 'eac_schedule_canonical_period_unique'));
        }
    }

    private function dropSettingsColumns(): void
    {
        if (!Schema::hasTable('employee_retention_settings')) {
            return;
        }

        Schema::table('employee_retention_settings', function (Blueprint $table): void {
            if ($this->hasIndex('employee_retention_settings', 'ers_start_period_idx')) {
                $table->dropIndex('ers_start_period_idx');
            }
            if ($this->hasIndex('employee_retention_settings', 'ers_end_period_idx')) {
                $table->dropIndex('ers_end_period_idx');
            }
            $columns = ['deduction_method', 'deduction_percentage', 'start_year', 'start_month', 'start_pay_period', 'end_year', 'end_month', 'end_pay_period'];
            $existing = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn('employee_retention_settings', $column)));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }

    private function dropRequestColumns(): void
    {
        if (!Schema::hasTable('employee_retention_requests')) {
            return;
        }

        Schema::table('employee_retention_requests', function (Blueprint $table): void {
            if ($this->hasIndex('employee_retention_requests', 'err_end_period_idx')) {
                $table->dropIndex('err_end_period_idx');
            }
            $columns = ['deduction_method', 'deduction_percentage', 'end_year', 'end_month', 'end_pay_period', 'scheduled_installment_count'];
            $existing = array_values(array_filter($columns, fn (string $column): bool => Schema::hasColumn('employee_retention_requests', $column)));
            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        return Schema::hasTable($table)
            && collect(Schema::getIndexes($table))->contains(fn (array $index): bool => ($index['name'] ?? null) === $name);
    }
};
