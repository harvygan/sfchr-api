<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        ['name' => 'view employee retention', 'fname' => 'Retention / Savings', 'sub_name' => 'Retention / Savings', 'group' => 'retention', 'sub_group' => 'Page'],
        ['name' => 'transaction retention withdrawals', 'fname' => 'Retention Withdrawals', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Page'],
        ['name' => 'transaction retention withdrawals approve', 'fname' => 'Approve Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction retention withdrawals reject', 'fname' => 'Reject Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'transaction retention withdrawals release', 'fname' => 'Release Retention Withdrawal', 'sub_name' => 'Retention Withdrawals', 'group' => 'transaction', 'sub_group' => 'Permission'],
        ['name' => 'report retention view', 'fname' => 'Retention Savings', 'sub_name' => 'Retention Savings', 'group' => 'reports', 'sub_group' => 'Page'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('employee_retention_settings')) {
            Schema::create('employee_retention_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->decimal('deduction_amount', 12, 2)->default(0);
                $table->string('deduction_type', 30)->default('fixed_amount');
                $table->string('status', 30)->default('active')->index();
                $table->dateTime('started_at')->nullable();
                $table->dateTime('ended_at')->nullable();
                $table->unsignedInteger('created_by')->nullable()->index();
                $table->unsignedInteger('updated_by')->nullable()->index();
                $table->timestamps();

                $table->index(['employee_id', 'status'], 'ers_employee_status_idx');
            });
        }

        if (!Schema::hasTable('employee_retention_withdrawal_requests')) {
            Schema::create('employee_retention_withdrawal_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->decimal('requested_amount', 12, 2);
                $table->decimal('current_balance_at_request', 12, 2)->default(0);
                $table->string('status', 30)->default('pending')->index();
                $table->text('request_reason')->nullable();
                $table->text('rejection_reason')->nullable();
                $table->unsignedInteger('approved_by')->nullable()->index();
                $table->dateTime('approved_at')->nullable();
                $table->unsignedInteger('released_by')->nullable()->index();
                $table->dateTime('released_at')->nullable();
                $table->timestamps();

                $table->index(['employee_id', 'status'], 'erwr_employee_status_idx');
            });
        }

        if (!Schema::hasTable('employee_retention_transactions')) {
            Schema::create('employee_retention_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('employee_id')->index();
                $table->unsignedBigInteger('withdrawal_request_id')->nullable()->index('ert_withdrawal_idx');
                $table->unsignedTinyInteger('payroll_month')->nullable();
                $table->unsignedSmallInteger('payroll_year')->nullable();
                $table->unsignedTinyInteger('payroll_period')->nullable();
                $table->string('transaction_type', 40)->index();
                $table->decimal('amount', 12, 2);
                $table->decimal('running_balance', 12, 2)->default(0);
                $table->text('remarks')->nullable();
                $table->string('source_type', 50)->nullable()->index();
                $table->string('reference_no', 100)->nullable()->index();
                $table->unsignedInteger('created_by')->nullable()->index();
                $table->timestamps();

                $table->index(['employee_id', 'payroll_month', 'payroll_year', 'payroll_period'], 'ert_employee_period_idx');
            });
        }

        if (Schema::hasTable('payrelease')) {
            $retentionAfterColumn = Schema::hasColumn('payrelease', 'charge_source_type') ? 'charge_source_type' : 'lnid';

            if (!Schema::hasColumn('payrelease', 'employee_retention_transaction_id')) {
                Schema::table('payrelease', function (Blueprint $table) use ($retentionAfterColumn) {
                    $table->unsignedBigInteger('employee_retention_transaction_id')->nullable()->after($retentionAfterColumn)->index('payrelease_retention_tx_idx');
                });
            }

            if (!Schema::hasColumn('payrelease', 'retention_source_type')) {
                Schema::table('payrelease', function (Blueprint $table) {
                    $table->string('retention_source_type', 50)->nullable()->after('employee_retention_transaction_id')->index('payrelease_retention_src_idx');
                });
            }
        }

        $this->seedRetentionDeduction();
        $this->seedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('payrelease')) {
            Schema::table('payrelease', function (Blueprint $table) {
                if (Schema::hasColumn('payrelease', 'retention_source_type')) {
                    $table->dropIndex('payrelease_retention_src_idx');
                    $table->dropColumn('retention_source_type');
                }

                if (!Schema::hasColumn('payrelease', 'employee_retention_transaction_id')) {
                    return;
                }

                $table->dropIndex('payrelease_retention_tx_idx');
                $table->dropColumn('employee_retention_transaction_id');
            });
        }

        Schema::dropIfExists('employee_retention_transactions');
        Schema::dropIfExists('employee_retention_withdrawal_requests');
        Schema::dropIfExists('employee_retention_settings');

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->whereIn('name', array_column($this->permissions, 'name'))
                ->where('guard_name', 'web')
                ->delete();
        }
    }

    private function seedRetentionDeduction(): void
    {
        if (!Schema::hasTable('deduction')) {
            return;
        }

        $exists = DB::table('deduction')
            ->where('code', 'RETENTION_SAVINGS')
            ->orWhere('name', 'Retention / Employee Savings')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('deduction')->insert([
            'code' => 'RETENTION_SAVINGS',
            'name' => 'Retention / Employee Savings',
            'obliga' => '0',
            'deductype' => '0',
            'contritype' => '2',
            'groupto' => '0',
            'taxable' => '0',
            'ssscon' => 0,
        ]);
    }

    private function seedPermissions(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        foreach ($this->permissions as $permission) {
            $exists = DB::table('permissions')
                ->where('name', $permission['name'])
                ->where('guard_name', 'web')
                ->exists();

            if ($exists) {
                DB::table('permissions')
                    ->where('name', $permission['name'])
                    ->where('guard_name', 'web')
                    ->update(array_merge($permission, [
                        'updated_at' => now(),
                    ]));

                continue;
            }

            DB::table('permissions')->insert(array_merge($permission, [
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }

        if (Schema::hasTable('cache')) {
            DB::table('cache')->where('key', 'like', '%spatie.permission.cache%')->delete();
        }
    }
};
