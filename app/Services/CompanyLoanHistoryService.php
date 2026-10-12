<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyLoanRequest;
use App\Models\CompanyLoanRequestHistory;

final class CompanyLoanHistoryService
{
    public function write(
        CompanyLoanRequest $loan,
        string $action,
        string $description,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $actorUserId = null,
    ): void {
        CompanyLoanRequestHistory::query()->create([
            'company_loan_request_id' => (int) $loan->id,
            'employee_id' => (int) $loan->employee_id,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'actor_user_id' => $actorUserId,
            'created_at' => now(),
        ]);
    }
}
