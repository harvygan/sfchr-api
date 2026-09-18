<?php

declare(strict_types=1);

use App\Support\Leave\LeaveCreditSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'payrelease';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            throw new RuntimeException('payrelease is required before monetization payroll linkage can be added.');
        }
        LeaveCreditSchema::ensureColumn(self::TABLE, 'leave_credit_monetization_id', fn (Blueprint $table): mixed => $table->unsignedBigInteger('leave_credit_monetization_id')->nullable(), [
            'data_type' => 'bigint', 'unsigned' => true, 'nullable' => true,
        ]);
        LeaveCreditSchema::ensureIndex(self::TABLE, 'payrelease_leave_credit_monetization_idx', ['leave_credit_monetization_id']);
    }

    public function down(): void
    {
        if (Schema::hasColumn(self::TABLE, 'leave_credit_monetization_id')
            && DB::table(self::TABLE)->whereNotNull('leave_credit_monetization_id')->exists()) {
            throw new RuntimeException('Cannot remove payroll monetization linkage while payroll rows reference monetization events.');
        }
        if (Schema::hasColumn(self::TABLE, 'leave_credit_monetization_id')) {
            Schema::table(self::TABLE, fn (Blueprint $table): mixed => $table->dropColumn('leave_credit_monetization_id'));
        }
    }
};
