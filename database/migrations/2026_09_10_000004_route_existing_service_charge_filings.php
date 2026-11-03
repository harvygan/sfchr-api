<?php

declare(strict_types=1);

use App\Models\EmployeeModel;
use App\Models\ServiceChargeFiling;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('service_charge_filings')
            || !Schema::hasColumn('service_charge_filings', 'department_approver_employee_id')
            || !Schema::hasColumn('service_charge_filings', 'department_approver_source')) {
            return;
        }

        $resolver = app(DepartmentApproverResolver::class);

        DB::table('service_charge_filings')
            ->where('status', ServiceChargeFiling::STATUS_PENDING)
            ->where(function ($query): void {
                $query->whereNull('department_approver_employee_id')
                    ->orWhereNull('department_approver_source');
            })
            ->orderBy('id')
            ->get(['id', 'employee_id'])
            ->each(function (object $filing) use ($resolver): void {
                $employee = EmployeeModel::query()->find((int) $filing->employee_id);
                if (!$employee) {
                    return;
                }

                $resolution = $resolver->resolve($employee, 'service_charge', now()->toDateString(), null, [], allowSelfApproval: false);
                if (!$resolution->approver) {
                    return;
                }

                DB::table('service_charge_filings')
                    ->where('id', (int) $filing->id)
                    ->where('status', ServiceChargeFiling::STATUS_PENDING)
                    ->update([
                        'department_approver_employee_id' => (int) $resolution->approver->id,
                        'department_approver_source' => $resolution->approverType,
                        'updated_at' => now(),
                    ]);
            });
    }

    public function down(): void
    {
        // Routing is a filing snapshot; it must not be removed during rollback.
    }
};
