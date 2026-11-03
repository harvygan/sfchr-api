<?php

declare(strict_types=1);

use App\Models\CompanyLoanRequest;
use App\Services\Approval\DepartmentApproverResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_loan_requests')
            || ! Schema::hasColumn('company_loan_requests', 'department_approver_employee_id')
            || ! Schema::hasColumn('company_loan_requests', 'department_approval_status')) {
            return;
        }

        $resolver = app(DepartmentApproverResolver::class);
        CompanyLoanRequest::query()
            ->where('status', 'pending')
            ->whereNull('department_approval_status')
            ->with('employee')
            ->chunkById(100, function ($requests) use ($resolver): void {
                foreach ($requests as $request) {
                    $approverId = (int) ($request->department_approver_employee_id ?? 0);
                    $assignmentId = $request->department_approver_assignment_id;
                    $source = $request->department_approver_source;

                    if ($approverId <= 0 && $request->employee) {
                        $resolution = $resolver->resolve($request->employee, 'company_loan', now(), null, [], allowSelfApproval: false);
                        if (! $resolution->approver) {
                            continue;
                        }

                        $approverId = (int) $resolution->approver->id;
                        $assignmentId = $resolution->assignment?->id;
                        $source = $resolution->approverType;
                    }

                    if ($approverId <= 0) {
                        continue;
                    }

                    $request->forceFill([
                        'department_approver_employee_id' => $approverId,
                        'department_approver_assignment_id' => $assignmentId,
                        'department_approver_source' => $source,
                        'department_approval_status' => 'pending',
                    ])->save();
                }
            });
    }

    public function down(): void
    {
        // Keep routed requests in the department queue if this migration is rolled back.
    }
};
