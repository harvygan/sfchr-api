<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('emresigned', function (Blueprint $table) {
            if (! Schema::hasColumn('emresigned', 'status')) {
                $table->string('status', 30)->default('pending')->after('clearance');
            }

            if (! Schema::hasColumn('emresigned', 'filed_by')) {
                $table->unsignedBigInteger('filed_by')->nullable()->after('status');
            }

            if (! Schema::hasColumn('emresigned', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable()->after('filed_by');
            }

            if (! Schema::hasColumn('emresigned', 'approved_at')) {
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            }

            if (! Schema::hasColumn('emresigned', 'disapproved_by')) {
                $table->unsignedBigInteger('disapproved_by')->nullable()->after('approved_at');
            }

            if (! Schema::hasColumn('emresigned', 'disapproved_at')) {
                $table->timestamp('disapproved_at')->nullable()->after('disapproved_by');
            }

            if (! Schema::hasColumn('emresigned', 'cancelled_by')) {
                $table->unsignedBigInteger('cancelled_by')->nullable()->after('disapproved_at');
            }

            if (! Schema::hasColumn('emresigned', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
            }

            if (! Schema::hasColumn('emresigned', 'action_remarks')) {
                $table->text('action_remarks')->nullable()->after('cancelled_at');
            }
        });

        Schema::table('employee', function (Blueprint $table) {
            if (! Schema::hasColumn('employee', 'inactive_date')) {
                $table->date('inactive_date')->nullable()->after('lastdaywork');
            }

            if (! Schema::hasColumn('employee', 'inactive_reason')) {
                $table->string('inactive_reason', 255)->nullable()->after('inactive_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('emresigned', function (Blueprint $table) {
            $columns = [
                'action_remarks',
                'cancelled_at',
                'cancelled_by',
                'disapproved_at',
                'disapproved_by',
                'approved_at',
                'approved_by',
                'filed_by',
                'status',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('emresigned', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('employee', function (Blueprint $table) {
            foreach (['inactive_reason', 'inactive_date'] as $column) {
                if (Schema::hasColumn('employee', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
