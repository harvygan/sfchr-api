<?php

declare(strict_types=1);

use App\Models\GovernmentLoan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('government_loans')) {
            return;
        }

        DB::table('government_loans')
            ->where('status', GovernmentLoan::STATUS_PENDING_DEPARTMENT_APPROVAL)
            ->update([
                'status' => GovernmentLoan::STATUS_PENDING_ADMIN,
                'department_approver_employee_id' => null,
                'department_approver_source' => null,
                'department_approved_at' => null,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Existing records are intentionally not moved back to a retired department queue.
    }
};
