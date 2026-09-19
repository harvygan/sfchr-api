<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SETUP_PERMISSION = 'transaction cash advance setup manage';

    private const PURPOSE_SEEDS = [
        'travel' => [
            'name' => 'Travel',
            'is_priority' => false,
            'requires_specify' => false,
        ],
        'medical' => [
            'name' => 'Medical',
            'is_priority' => true,
            'requires_specify' => false,
        ],
        'school_fee' => [
            'name' => 'School Fee',
            'is_priority' => false,
            'requires_specify' => false,
        ],
        'others' => [
            'name' => 'Others',
            'is_priority' => false,
            'requires_specify' => true,
        ],
    ];

    public function up(): void
    {
        $this->createPurposeTable();
        $this->createFilingSettingsTable();
        $this->addRequestColumns();
        $this->addChargeColumns();
        $this->createPeriodSelectionTable();
        $this->addChecks();
        $this->seedPurposes();
        $this->seedFilingSetting();
        $this->seedPermission();
    }

    public function down(): void
    {
        $this->assertRollbackSafe();

        $this->dropChecks();

        if (Schema::hasTable('cash_advance_period_selections')) {
            Schema::drop('cash_advance_period_selections');
        }

        $this->dropChargeColumns();
        $this->dropRequestColumns();

        if (Schema::hasTable('cash_advance_filing_settings')) {
            Schema::drop('cash_advance_filing_settings');
        }

        if (Schema::hasTable('cash_advance_purposes')) {
            Schema::drop('cash_advance_purposes');
        }

        if (Schema::hasTable('permissions')) {
            $permissionId = DB::table('permissions')->where('name', self::SETUP_PERMISSION)->where('guard_name', 'web')->value('id');
            if ($permissionId && Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->where('permission_id', $permissionId)->delete();
            }
            DB::table('permissions')->where('name', self::SETUP_PERMISSION)->where('guard_name', 'web')->delete();
        }
    }

    private function createPurposeTable(): void
    {
        if (Schema::hasTable('cash_advance_purposes')) {
            return;
        }

        Schema::create('cash_advance_purposes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 160);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_priority')->default(false);
            $table->boolean('requires_specify')->default(false);
            $table->unsignedInteger('created_by_user_id')->nullable();
            $table->unsignedInteger('updated_by_user_id')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'is_priority']);
        });
    }

    private function createFilingSettingsTable(): void
    {
        if (Schema::hasTable('cash_advance_filing_settings')) {
            return;
        }

        Schema::create('cash_advance_filing_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type', 30)->default('global');
            $table->string('scope_key', 80)->unique();
            $table->string('filing_status', 20)->default('open');
            $table->unsignedInteger('changed_by_user_id')->nullable();
            $table->timestamps();
            $table->index(['scope_type', 'filing_status']);
        });
    }

    private function addRequestColumns(): void
    {
        if (! Schema::hasTable('cash_advances')) {
            return;
        }

        $purposeColumnAdded = false;

        Schema::table('cash_advances', function (Blueprint $table) use (&$purposeColumnAdded): void {
            if (! Schema::hasColumn('cash_advances', 'cash_advance_purpose_id')) {
                $table->unsignedBigInteger('cash_advance_purpose_id')->nullable();
                $purposeColumnAdded = true;
            }
            if (! Schema::hasColumn('cash_advances', 'purpose_name_snapshot')) {
                $table->string('purpose_name_snapshot', 160)->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'purpose_is_priority_snapshot')) {
                $table->boolean('purpose_is_priority_snapshot')->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'purpose_specify')) {
                $table->text('purpose_specify')->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'payable_term_months')) {
                $table->unsignedTinyInteger('payable_term_months')->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'filing_gate_status')) {
                $table->string('filing_gate_status', 20)->default('actionable');
            }
            if (! Schema::hasColumn('cash_advances', 'held_at')) {
                $table->dateTime('held_at')->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'released_at')) {
                $table->dateTime('released_at')->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'hold_reason')) {
                $table->string('hold_reason', 160)->nullable();
            }
            if (! Schema::hasColumn('cash_advances', 'released_by_user_id')) {
                $table->unsignedInteger('released_by_user_id')->nullable();
            }
        });

        if ($purposeColumnAdded && Schema::hasTable('cash_advance_purposes')) {
            Schema::table('cash_advances', function (Blueprint $table): void {
                $table->foreign('cash_advance_purpose_id', 'cash_advances_purpose_fk')
                    ->references('id')
                    ->on('cash_advance_purposes')
                    ->nullOnDelete();
            });
        }

        $this->addIndexIfMissing('cash_advances', 'cash_advances_purpose_id_index', ['cash_advance_purpose_id']);
        $this->addIndexIfMissing('cash_advances', 'cash_advances_filing_gate_status_index', ['filing_gate_status']);
        $this->addIndexIfMissing('cash_advances', 'cash_advances_released_at_index', ['released_at']);
    }

    private function addChargeColumns(): void
    {
        if (! Schema::hasTable('employee_account_charges')) {
            return;
        }

        Schema::table('employee_account_charges', function (Blueprint $table): void {
            if (! Schema::hasColumn('employee_account_charges', 'cash_advance_coverage_type')) {
                $table->string('cash_advance_coverage_type', 20)->nullable();
            }
            if (! Schema::hasColumn('employee_account_charges', 'cash_advance_payable_term_months')) {
                $table->unsignedTinyInteger('cash_advance_payable_term_months')->nullable();
            }
        });

        $this->addIndexIfMissing(
            'employee_account_charges',
            'employee_account_charges_cash_advance_coverage_type_index',
            ['cash_advance_coverage_type']
        );
    }

    private function createPeriodSelectionTable(): void
    {
        if (Schema::hasTable('cash_advance_period_selections')) {
            return;
        }

        Schema::create('cash_advance_period_selections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('employee_account_charge_id');
            $table->string('coverage_type', 20);
            $table->unsignedTinyInteger('payroll_period');
            $table->timestamps();

            $table->unique(
                ['employee_account_charge_id', 'coverage_type', 'payroll_period'],
                'cash_advance_period_selections_unique'
            );
            $table->index(
                ['employee_account_charge_id', 'coverage_type'],
                'cash_advance_period_selections_charge_coverage_index'
            );
            $table->foreign('employee_account_charge_id', 'cash_advance_period_selections_charge_fk')
                ->references('id')
                ->on('employee_account_charges')
                ->cascadeOnDelete();
        });
    }

    private function addChecks(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (Schema::hasTable('cash_advances')) {
            DB::statement("ALTER TABLE cash_advances ADD CONSTRAINT ca_request_term_check CHECK (payable_term_months IS NULL OR payable_term_months BETWEEN 4 AND 24)");
            DB::statement("ALTER TABLE cash_advances ADD CONSTRAINT ca_request_gate_check CHECK (filing_gate_status IN ('actionable', 'held'))");
        }
        if (Schema::hasTable('cash_advance_filing_settings')) {
            DB::statement("ALTER TABLE cash_advance_filing_settings ADD CONSTRAINT cafs_status_check CHECK (filing_status IN ('open', 'closed'))");
        }
        if (Schema::hasTable('employee_account_charges')) {
            DB::statement("ALTER TABLE employee_account_charges ADD CONSTRAINT eac_cash_advance_term_check CHECK (cash_advance_payable_term_months IS NULL OR cash_advance_payable_term_months BETWEEN 4 AND 24)");
        }
        if (Schema::hasTable('cash_advance_period_selections')) {
            DB::statement("ALTER TABLE cash_advance_period_selections ADD CONSTRAINT capse_coverage_period_check CHECK ((coverage_type = 'weekly' AND payroll_period BETWEEN 4 AND 8) OR (coverage_type = 'cutoff' AND payroll_period IN (1, 2)))");
        }
    }

    private function dropChecks(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (Schema::hasTable('cash_advances')) {
            DB::statement('ALTER TABLE cash_advances DROP CONSTRAINT ca_request_term_check');
            DB::statement('ALTER TABLE cash_advances DROP CONSTRAINT ca_request_gate_check');
        }
        if (Schema::hasTable('cash_advance_filing_settings')) {
            DB::statement('ALTER TABLE cash_advance_filing_settings DROP CONSTRAINT cafs_status_check');
        }
        if (Schema::hasTable('employee_account_charges')) {
            DB::statement('ALTER TABLE employee_account_charges DROP CONSTRAINT eac_cash_advance_term_check');
        }
        if (Schema::hasTable('cash_advance_period_selections')) {
            DB::statement('ALTER TABLE cash_advance_period_selections DROP CONSTRAINT capse_coverage_period_check');
        }
    }

    private function seedPurposes(): void
    {
        if (! Schema::hasTable('cash_advance_purposes')) {
            return;
        }

        foreach (self::PURPOSE_SEEDS as $code => $purpose) {
            if (DB::table('cash_advance_purposes')->where('code', $code)->exists()) {
                continue;
            }

            DB::table('cash_advance_purposes')->insert([
                'code' => $code,
                'name' => $purpose['name'],
                'is_active' => true,
                'is_priority' => $purpose['is_priority'],
                'requires_specify' => $purpose['requires_specify'],
                'created_by_user_id' => null,
                'updated_by_user_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function seedFilingSetting(): void
    {
        if (! Schema::hasTable('cash_advance_filing_settings')) {
            return;
        }

        if (DB::table('cash_advance_filing_settings')->where('scope_key', 'global')->exists()) {
            return;
        }

        DB::table('cash_advance_filing_settings')->insert([
            'scope_type' => 'global',
            'scope_key' => 'global',
            'filing_status' => 'open',
            'changed_by_user_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function seedPermission(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permission = [
            'name' => self::SETUP_PERMISSION,
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        foreach (['fname' => 'Manage Cash Advance Setup', 'sub_name' => 'Cash Advance', 'group' => 'transaction', 'sub_group' => 'Permission', 'permission_context' => 'admin'] as $column => $value) {
            if (Schema::hasColumn('permissions', $column)) {
                $permission[$column] = $value;
            }
        }

        DB::table('permissions')->updateOrInsert(
            ['name' => self::SETUP_PERMISSION, 'guard_name' => 'web'],
            $permission,
        );

        if (Schema::hasTable('roles') && Schema::hasTable('role_has_permissions')) {
            $permissionId = DB::table('permissions')->where('name', self::SETUP_PERMISSION)->where('guard_name', 'web')->value('id');
            foreach (['admin', 'administrator', 'super-admin', 'hr', 'hr_head', 'payroll'] as $roleName) {
                $roleId = DB::table('roles')->where('name', $roleName)->where('guard_name', 'web')->value('id');
                if ($permissionId && $roleId) {
                    DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }

        Cache::forget('spatie.permission.cache');
    }

    private function assertRollbackSafe(): void
    {
        if (Schema::hasTable('cash_advance_period_selections')
            && DB::table('cash_advance_period_selections')->exists()) {
            throw new RuntimeException('Cannot roll back Cash Advance enhancement while period selections exist.');
        }

        if (Schema::hasTable('cash_advances')) {
            $used = DB::table('cash_advances')
                ->whereNotNull('cash_advance_purpose_id')
                ->orWhereNotNull('purpose_name_snapshot')
                ->orWhereNotNull('purpose_is_priority_snapshot')
                ->orWhereNotNull('purpose_specify')
                ->orWhereNotNull('payable_term_months')
                ->orWhere('filing_gate_status', 'held')
                ->orWhereNotNull('held_at')
                ->orWhereNotNull('released_at')
                ->orWhereNotNull('hold_reason')
                ->orWhereNotNull('released_by_user_id')
                ->exists();

            if ($used) {
                throw new RuntimeException('Cannot roll back Cash Advance enhancement while request metadata is in use.');
            }
        }

        if (Schema::hasTable('employee_account_charges')) {
            $used = DB::table('employee_account_charges')
                ->whereNotNull('cash_advance_coverage_type')
                ->orWhereNotNull('cash_advance_payable_term_months')
                ->exists();

            if ($used) {
                throw new RuntimeException('Cannot roll back Cash Advance enhancement while enhanced charges exist.');
            }
        }

        if (Schema::hasTable('cash_advance_purposes')) {
            $rows = DB::table('cash_advance_purposes')->get();
            foreach ($rows as $row) {
                $seed = self::PURPOSE_SEEDS[$row->code] ?? null;
                if ($seed === null
                    || $row->name !== $seed['name']
                    || (bool) $row->is_active !== true
                    || (bool) $row->is_priority !== $seed['is_priority']
                    || (bool) $row->requires_specify !== $seed['requires_specify']) {
                    throw new RuntimeException('Cannot roll back modified Cash Advance purpose configuration.');
                }
            }
        }

        if (Schema::hasTable('cash_advance_filing_settings')) {
            $rows = DB::table('cash_advance_filing_settings')->get();
            foreach ($rows as $row) {
                if ($row->scope_type !== 'global'
                    || $row->scope_key !== 'global'
                    || $row->filing_status !== 'open'
                    || $row->changed_by_user_id !== null) {
                    throw new RuntimeException('Cannot roll back changed Cash Advance filing settings.');
                }
            }
        }
    }

    private function dropChargeColumns(): void
    {
        if (! Schema::hasTable('employee_account_charges')) {
            return;
        }

        Schema::table('employee_account_charges', function (Blueprint $table): void {
            if (Schema::hasColumn('employee_account_charges', 'cash_advance_coverage_type')) {
                $table->dropColumn('cash_advance_coverage_type');
            }
            if (Schema::hasColumn('employee_account_charges', 'cash_advance_payable_term_months')) {
                $table->dropColumn('cash_advance_payable_term_months');
            }
        });
    }

    private function dropRequestColumns(): void
    {
        if (! Schema::hasTable('cash_advances')) {
            return;
        }

        Schema::table('cash_advances', function (Blueprint $table): void {
            if (Schema::hasColumn('cash_advances', 'cash_advance_purpose_id')) {
                $table->dropForeign('cash_advances_purpose_fk');
                $table->dropColumn('cash_advance_purpose_id');
            }
            foreach ([
                'purpose_name_snapshot',
                'purpose_is_priority_snapshot',
                'purpose_specify',
                'payable_term_months',
                'filing_gate_status',
                'held_at',
                'released_at',
                'hold_reason',
                'released_by_user_id',
            ] as $column) {
                if (Schema::hasColumn('cash_advances', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }

    private function addIndexIfMissing(string $tableName, string $indexName, array $columns): void
    {
        if (! Schema::hasTable($tableName)) {
            return;
        }

        $indexes = collect(Schema::getIndexes($tableName));
        if ($indexes->contains(fn (array $index): bool => ($index['name'] ?? null) === $indexName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
            $table->index($columns, $indexName);
        });
    }
};
