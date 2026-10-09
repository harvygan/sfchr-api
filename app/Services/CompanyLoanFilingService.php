<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyLoanRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CompanyLoanFilingService
{
    public const OPEN = 'open';
    public const CLOSED = 'closed';

    public function __construct(private readonly CompanyLoanHistoryService $history)
    {
    }

    public function employeeFilingStatus(): string
    {
        if (! Schema::hasTable('company_loan_filing_settings')) return self::OPEN;
        return (string) (DB::table('company_loan_filing_settings')->where('scope_key', 'global')->value('filing_status') ?: self::OPEN);
    }

    public function approvalGateStatus(): string
    {
        if (! Schema::hasTable('company_loan_filing_settings')) return self::OPEN;
        return (string) (DB::table('company_loan_filing_settings')->where('scope_key', 'global')->value('approval_gate_status') ?: self::OPEN);
    }

    public function employeeFilingIsOpen(): bool
    {
        return $this->employeeFilingStatus() === self::OPEN;
    }

    public function approvalGateIsOpen(): bool
    {
        return $this->approvalGateStatus() === self::OPEN;
    }

    public function updateEmployeeFilingStatus(string $status, ?int $actorUserId): void
    {
        $this->validateStatus($status, 'filing_status');
        $this->updateSettings(['filing_status' => strtolower(trim($status))], $actorUserId);
    }

    public function updateApprovalGateStatus(string $status, ?int $actorUserId): int
    {
        $this->validateStatus($status, 'approval_gate_status');
        $status = strtolower(trim($status));

        return DB::transaction(function () use ($status, $actorUserId): int {
            $setting = DB::table('company_loan_filing_settings')->where('scope_key', 'global')->lockForUpdate()->first();
            $previous = (string) ($setting?->approval_gate_status ?: self::OPEN);
            $now = now();
            if ($setting) {
                DB::table('company_loan_filing_settings')->where('id', $setting->id)->update([
                    'approval_gate_status' => $status,
                    'changed_by_user_id' => $actorUserId,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('company_loan_filing_settings')->insert([
                    'scope_type' => 'global', 'scope_key' => 'global',
                    'filing_status' => self::OPEN, 'approval_gate_status' => $status,
                    'changed_by_user_id' => $actorUserId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            if ($previous !== self::CLOSED || $status !== self::OPEN) return 0;

            $released = 0;
            CompanyLoanRequest::query()
                ->where('filing_gate_status', CompanyLoanRequest::FILING_GATE_HELD)
                ->where('status', 'pending')
                ->where('department_approval_status', 'pending')
                ->lockForUpdate()
                ->get()
                ->each(function (CompanyLoanRequest $loan) use (&$released, $actorUserId, $now): void {
                    $loan->forceFill([
                        'filing_gate_status' => CompanyLoanRequest::FILING_GATE_ACTIONABLE,
                        'released_at' => $now,
                        'released_by_user_id' => $actorUserId,
                    ])->save();
                    $this->history->write(
                        $loan,
                        'filing_gate_released',
                        'Company Loan request released to the department approver after the approval queue reopened.',
                        ['filing_gate_status' => CompanyLoanRequest::FILING_GATE_HELD],
                        ['filing_gate_status' => CompanyLoanRequest::FILING_GATE_ACTIONABLE],
                        $actorUserId,
                    );
                    $released++;
                });

            return $released;
        }, 3);
    }

    private function updateSettings(array $values, ?int $actorUserId): void
    {
        DB::transaction(function () use ($values, $actorUserId): void {
            $setting = DB::table('company_loan_filing_settings')->where('scope_key', 'global')->lockForUpdate()->first();
            $now = now();
            $payload = $values + ['changed_by_user_id' => $actorUserId, 'updated_at' => $now];
            if ($setting) {
                DB::table('company_loan_filing_settings')->where('id', $setting->id)->update($payload);
            } else {
                DB::table('company_loan_filing_settings')->insert($payload + [
                    'scope_type' => 'global', 'scope_key' => 'global',
                    'filing_status' => self::OPEN, 'approval_gate_status' => self::OPEN,
                    'created_at' => $now,
                ]);
            }
        }, 3);
    }

    private function validateStatus(string $status, string $field): void
    {
        if (! in_array(strtolower(trim($status)), [self::OPEN, self::CLOSED], true)) {
            throw ValidationException::withMessages([$field => 'Select Open or Closed.']);
        }
        if (! Schema::hasTable('company_loan_filing_settings')) {
            throw ValidationException::withMessages([$field => 'Company Loan setup requires the latest migration.']);
        }
    }
}
