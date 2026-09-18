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
        if (! Schema::hasTable('dtr_minute_allocations')) {
            Schema::create('dtr_minute_allocations', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('employee_id');
                $table->string('employee_dtr_id', 64);
                $table->unsignedInteger('dtr_record_id');
                $table->date('source_date');
                $table->date('base_date_from');
                $table->date('base_date_to');
                $table->unsignedInteger('source_minutes');
                $table->unsignedInteger('allocated_minutes');
                $table->string('allocation_mode', 20);
                $table->string('bucket', 3)->nullable();
                $table->unsignedBigInteger('leave_conversion_id')->nullable();
                $table->unsignedInteger('salary_post_id')->nullable();
                $table->unsignedSmallInteger('credit_year')->nullable();
                $table->unsignedTinyInteger('credit_month')->nullable();
                $table->string('credit_cutoff', 8)->nullable();
                $table->char('batch_fingerprint', 64);
                $table->char('posting_fingerprint', 64);
                $table->unsignedInteger('actor_id')->nullable();
                $table->string('status', 16)->default('active');
                $table->timestamp('voided_at')->nullable();
                $table->timestamps();

                $table->index(['employee_dtr_id', 'dtr_record_id', 'status'], 'dlma_source_status_idx');
                $table->index(['employee_dtr_id', 'source_date', 'status'], 'dlma_employee_date_idx');
                $table->index(['employee_dtr_id', 'base_date_from', 'base_date_to', 'status'], 'dlma_frame_status_idx');
                $table->index(['employee_dtr_id', 'batch_fingerprint'], 'dlma_batch_idx');
                $table->index(['leave_conversion_id', 'allocation_mode', 'status'], 'dlma_leave_conversion_idx');
                $table->index(['salary_post_id', 'allocation_mode', 'status'], 'dlma_salary_post_idx');
                $table->index(['employee_dtr_id', 'credit_year', 'credit_month', 'credit_cutoff', 'status'], 'dlma_period_status_idx');
                $table->unique('posting_fingerprint', 'dlma_fingerprint_uq');
            });
        }

        $this->ensureCheck('dlma_mode_chk',
            "CHECK (BINARY `allocation_mode` IN ('leave_credit', 'salary'))");
        $this->ensureCheck('dlma_bucket_chk',
            "CHECK (`bucket` IS NULL OR BINARY `bucket` IN ('vl', 'sl', 'sil'))");
        $this->ensureCheck('dlma_amount_chk',
            'CHECK (`allocated_minutes` <= `source_minutes`)');
        $this->ensureCheck('dlma_positive_amount_chk',
            'CHECK (`allocated_minutes` > 0)');
        $this->ensureCheck('dlma_mode_bucket_chk',
            "CHECK ((BINARY `allocation_mode` = 'leave_credit' AND `bucket` IS NOT NULL AND BINARY `bucket` IN ('vl', 'sl', 'sil')) OR (BINARY `allocation_mode` = 'salary' AND `bucket` IS NULL))");
        $this->ensureCheck('dlma_status_chk',
            "CHECK (BINARY `status` IN ('active', 'voided'))");
        $this->ensureCheck('dlma_frame_date_chk',
            'CHECK (`base_date_from` <= `base_date_to`)');
        $this->ensureCheck('dlma_period_month_chk',
            'CHECK (`credit_month` IS NULL OR (`credit_month` BETWEEN 1 AND 12))');
        $this->ensureCheck('dlma_period_cutoff_chk',
            "CHECK (`credit_cutoff` IS NULL OR `credit_cutoff` IN ('1', '2', '3'))");
        $this->ensureCheck('dlma_period_year_chk',
            'CHECK (`credit_year` IS NULL OR (`credit_year` BETWEEN 2000 AND 2100))');
    }

    public function down(): void
    {
        if (! Schema::hasTable('dtr_minute_allocations')) {
            return;
        }

        if (DB::table('dtr_minute_allocations')->exists()) {
            throw new RuntimeException(
                'Cannot roll back DTR minute allocations while allocation history exists.'
            );
        }

        foreach ([
            'dlma_period_cutoff_chk',
            'dlma_period_month_chk',
            'dlma_frame_date_chk',
            'dlma_status_chk',
            'dlma_mode_bucket_chk',
            'dlma_positive_amount_chk',
            'dlma_amount_chk',
            'dlma_bucket_chk',
            'dlma_mode_chk',
            'dlma_period_year_chk',
        ] as $constraint) {
            if ($this->checkExists($constraint)) {
                DB::statement("ALTER TABLE `dtr_minute_allocations` DROP CONSTRAINT `{$constraint}`");
            }
        }

        Schema::drop('dtr_minute_allocations');
    }

    private function ensureCheck(string $name, string $clause): void
    {
        if ($this->checkExists($name)) {
            return;
        }

        DB::statement("ALTER TABLE `dtr_minute_allocations` ADD CONSTRAINT `{$name}` {$clause}");
    }

    private function checkExists(string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'dtr_minute_allocations')
            ->where('CONSTRAINT_NAME', $name)
            ->where('CONSTRAINT_TYPE', 'CHECK')
            ->exists();
    }
};
