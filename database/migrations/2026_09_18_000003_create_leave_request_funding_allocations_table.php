<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'leave_request_funding_allocations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('leavefile_id');
            $table->string('stage', 16);
            $table->unsignedInteger('version');
            $table->string('funding_kind', 16);
            $table->string('bucket', 3)->nullable();
            $table->string('bucket_key', 16);
            $table->decimal('days', 10, 3);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedInteger('actor_employee_id')->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 16)->default('active');
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->char('idempotency_key', 64)->nullable();
            $table->dateTime('finalized_at')->nullable();
            $table->dateTime('reversed_at')->nullable();
            $table->timestamps();

            $table->unique(['leavefile_id', 'stage', 'version', 'bucket_key'], 'lrf_leave_stage_version_bucket_uq');
            $table->unique('idempotency_key', 'lrf_idempotency_uq');
            $table->index(['leavefile_id', 'stage', 'status'], 'lrf_leave_stage_status_idx');
            $table->index(['leavefile_id', 'stage', 'version'], 'lrf_leave_stage_version_idx');
            $table->index(['funding_kind', 'bucket', 'status'], 'lrf_kind_bucket_status_idx');
            $table->index(['actor_employee_id', 'created_at'], 'lrf_actor_created_idx');
        });

        DB::statement("ALTER TABLE `".self::TABLE."` ADD CONSTRAINT `lrf_stage_chk` CHECK (BINARY stage IN ('requested','final'))");
        DB::statement("ALTER TABLE `".self::TABLE."` ADD CONSTRAINT `lrf_kind_chk` CHECK (BINARY funding_kind IN ('leave_credit','unpaid','other'))");
        DB::statement("ALTER TABLE `".self::TABLE."` ADD CONSTRAINT `lrf_bucket_chk` CHECK (bucket IS NULL OR BINARY bucket IN ('vl','sl','sil'))");
        DB::statement("ALTER TABLE `".self::TABLE."` ADD CONSTRAINT `lrf_kind_bucket_chk` CHECK ((funding_kind = 'leave_credit' AND bucket IS NOT NULL) OR (funding_kind IN ('unpaid','other') AND bucket IS NULL))");
        DB::statement("ALTER TABLE `".self::TABLE."` ADD CONSTRAINT `lrf_days_chk` CHECK (days > 0)");
        DB::statement("ALTER TABLE `".self::TABLE."` ADD CONSTRAINT `lrf_status_chk` CHECK (BINARY status IN ('active','superseded','voided'))");
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Cannot roll back leave-request funding allocations while allocation history exists.');
        }

        foreach ([
            'lrf_status_chk',
            'lrf_days_chk',
            'lrf_kind_bucket_chk',
            'lrf_bucket_chk',
            'lrf_kind_chk',
            'lrf_stage_chk',
        ] as $constraint) {
            try {
                DB::statement('ALTER TABLE `'.self::TABLE.'` DROP CONSTRAINT `'.$constraint.'`');
            } catch (Throwable) {
                // MariaDB reports an error for a missing check; the table is
                // still protected by the empty-history rollback guard.
            }
        }

        Schema::dropIfExists(self::TABLE);
    }
};
