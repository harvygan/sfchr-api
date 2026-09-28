<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvance;
use App\Models\EmployeeAccountChargeHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CashAdvanceFilingService
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    /** Employee-side filing availability. */
    public function status(): string
    {
        if (! Schema::hasTable('cash_advance_filing_settings')) {
            return self::STATUS_OPEN;
        }

        return (string) (DB::table('cash_advance_filing_settings')
            ->where('scope_key', 'global')
            ->value('filing_status') ?: self::STATUS_OPEN);
    }

    /** Approval-queue gate state, retained as the existing workflow check. */
    public function isOpen(): bool
    {
        return $this->approvalGateStatus() === self::STATUS_OPEN;
    }

    public function employeeFilingIsOpen(): bool
    {
        return $this->status() === self::STATUS_OPEN;
    }

    public function approvalGateStatus(): string
    {
        if (! Schema::hasTable('cash_advance_filing_settings')) {
            return self::STATUS_OPEN;
        }

        if (! Schema::hasColumn('cash_advance_filing_settings', 'approval_gate_status')) {
            return $this->status();
        }

        return (string) (DB::table('cash_advance_filing_settings')
            ->where('scope_key', 'global')
            ->value('approval_gate_status') ?: self::STATUS_OPEN);
    }

    public function label(): string
    {
        return $this->employeeFilingIsOpen() ? 'Open' : 'Closed';
    }

    public function updateStatus(string $status, ?int $actorUserId = null): void
    {
        $status = strtolower(trim($status));
        if (! in_array($status, [self::STATUS_OPEN, self::STATUS_CLOSED], true)) {
            throw ValidationException::withMessages(['filing_status' => 'Select Open or Closed.']);
        }

        if (! Schema::hasTable('cash_advance_filing_settings')) {
            throw ValidationException::withMessages([
                'filing_status' => 'Cash Advance filing settings require migration 145.',
            ]);
        }

        DB::transaction(function () use ($status, $actorUserId): void {
            $setting = DB::table('cash_advance_filing_settings')
                ->where('scope_key', 'global')
                ->lockForUpdate()
                ->first();

            $previous = $setting?->filing_status ?? self::STATUS_OPEN;
            $now = now();

            if ($setting) {
                DB::table('cash_advance_filing_settings')
                    ->where('id', $setting->id)
                    ->update([
                        'filing_status' => $status,
                        'changed_by_user_id' => $actorUserId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('cash_advance_filing_settings')->insert([
                    'scope_type' => 'global',
                    'scope_key' => 'global',
                    'filing_status' => $status,
                    'changed_by_user_id' => $actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function updateApprovalGateStatus(string $status, ?int $actorUserId = null): int
    {
        $status = strtolower(trim($status));
        if (! in_array($status, [self::STATUS_OPEN, self::STATUS_CLOSED], true)) {
            throw ValidationException::withMessages(['approval_gate_status' => 'Select Open or Closed.']);
        }

        if (! Schema::hasTable('cash_advance_filing_settings')
            || ! Schema::hasColumn('cash_advance_filing_settings', 'approval_gate_status')) {
            throw ValidationException::withMessages([
                'approval_gate_status' => 'Cash Advance approval gate settings require the latest Cash Advance setup migration.',
            ]);
        }

        return DB::transaction(function () use ($status, $actorUserId): int {
            $setting = DB::table('cash_advance_filing_settings')
                ->where('scope_key', 'global')
                ->lockForUpdate()
                ->first();

            $previous = $setting?->approval_gate_status ?? self::STATUS_OPEN;
            $now = now();

            if ($setting) {
                DB::table('cash_advance_filing_settings')
                    ->where('id', $setting->id)
                    ->update([
                        'approval_gate_status' => $status,
                        'changed_by_user_id' => $actorUserId,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('cash_advance_filing_settings')->insert([
                    'scope_type' => 'global',
                    'scope_key' => 'global',
                    'filing_status' => self::STATUS_OPEN,
                    'approval_gate_status' => $status,
                    'changed_by_user_id' => $actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($previous !== self::STATUS_CLOSED || $status !== self::STATUS_OPEN) {
                return 0;
            }

            $released = 0;
            CashAdvance::query()
                ->where('filing_gate_status', CashAdvance::FILING_GATE_HELD)
                ->where('status', CashAdvance::STATUS_PENDING)
                ->lockForUpdate()
                ->get()
                ->each(function (CashAdvance $cashAdvance) use (&$released, $actorUserId, $now): void {
                    $cashAdvance->forceFill([
                        'filing_gate_status' => CashAdvance::FILING_GATE_ACTIONABLE,
                        'released_at' => $now,
                        'released_by_user_id' => $actorUserId,
                    ])->save();

                    EmployeeAccountChargeHistory::create([
                        'cash_advance_id' => $cashAdvance->id,
                        'employee_id' => $cashAdvance->employee_id,
                        'action' => 'filing_gate_released',
                        'description' => 'Cash Advance approval queue hold released after the global queue gate reopened.',
                        'old_values' => ['filing_gate_status' => CashAdvance::FILING_GATE_HELD],
                        'new_values' => ['filing_gate_status' => CashAdvance::FILING_GATE_ACTIONABLE],
                        'actor_user_id' => $actorUserId,
                        'created_at' => $now,
                    ]);
                    $released++;
                });

            return $released;
        });
    }
}
