<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class BackfillLegacyLeaveCreditSnapshots extends Command
{
    protected $signature = 'leave-credit:backfill-legacy-snapshots
        {--dry-run : Inspect eligible rows without writing snapshots}
        {--execute : Create snapshots for eligible rows}
        {--chunk=100 : Number of legacy records processed per batch}';

    protected $description = 'Backfill immutable leave-credit snapshots from legacy monthly records';

    /** @var array<string, int> */
    private array $counts = [
        'eligible' => 0,
        'already_snapshotted' => 0,
        'created' => 0,
        'skipped' => 0,
        'failed' => 0,
        'ambiguous' => 0,
        'conflicting' => 0,
    ];

    public function handle(): int
    {
        if ((bool) $this->option('dry-run') && (bool) $this->option('execute')) {
            $this->error('Use either --dry-run or --execute, not both.');
            return self::INVALID;
        }

        $chunk = filter_var($this->option('chunk'), FILTER_VALIDATE_INT);
        if ($chunk === false || $chunk < 1) {
            $this->error('--chunk must be a positive integer.');
            return self::INVALID;
        }

        foreach (['emleaverec', 'employee', 'leave_credit_year_snapshots'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->error("Required table [{$table}] is unavailable.");
                return self::FAILURE;
            }
        }

        $execute = (bool) $this->option('execute');
        $this->line($execute ? 'Execution mode: writes enabled.' : 'Dry-run mode: no writes will be made.');

        DB::table('emleaverec')
            ->orderBy('id')
            ->chunkById((int) $chunk, function ($rows) use ($execute): void {
                foreach ($rows as $legacy) {
                    $this->processLegacyRow($legacy, $execute);
                }
            }, 'id');

        foreach ($this->counts as $name => $count) {
            $this->line(sprintf('%-20s %d', $name.':', $count));
        }

        return $this->counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function processLegacyRow(object $legacy, bool $execute): void
    {
        $year = $this->integerValue($legacy->yrleave ?? null, 2000, 2100);
        $effectivityMonth = $this->monthValue($legacy->montheffect ?? null);
        $openingVl = $this->amountValue($legacy->remvleave ?? null);
        $openingSl = $this->amountValue($legacy->remsleave ?? null);
        $monthlyVl = $this->amountValue($legacy->vacleave ?? null);
        $monthlySl = $this->amountValue($legacy->sickleave ?? null);

        if ($year === null || $effectivityMonth === null
            || $openingVl === null || $openingSl === null
            || $monthlyVl === null || $monthlySl === null) {
            $this->counts['skipped']++;
            return;
        }

        $employees = DB::table('employee')
            ->where('dtrid', $legacy->emid)
            ->orderBy('id')
            ->limit(2)
            ->get();

        if ($employees->isEmpty()) {
            $this->counts['skipped']++;
            return;
        }
        if ($employees->count() !== 1) {
            $this->counts['ambiguous']++;
            return;
        }

        $employee = $employees->first();
        $legacyCount = DB::table('emleaverec')
            ->where('emid', $legacy->emid)
            ->where('yrleave', $year)
            ->count();
        if ($legacyCount !== 1) {
            $this->counts['conflicting']++;
            return;
        }

        $employeeCode = trim((string) ($employee->ecode ?? ''));
        $employeeCodeLength = function_exists('mb_strlen') ? mb_strlen($employeeCode) : strlen($employeeCode);
        if ($employeeCode !== '' && $employeeCodeLength > 20) {
            $this->counts['skipped']++;
            return;
        }
        if (! $this->fitsSignedInt($employee->dtrid ?? null)) {
            $this->counts['skipped']++;
            return;
        }

        $snapshot = DB::table('leave_credit_year_snapshots')
            ->where('emleaverec_id', $legacy->id)
            ->first();
        $expected = $this->expectedSnapshot($legacy, $employee, $year, $effectivityMonth, $openingVl, $openingSl, $monthlyVl, $monthlySl, $employeeCode);

        if ($snapshot !== null) {
            if ($this->snapshotMatches($snapshot, $expected)) {
                $this->counts['already_snapshotted']++;
            } else {
                $this->counts['conflicting']++;
            }
            return;
        }

        $existingYear = DB::table('leave_credit_year_snapshots')
            ->where('employee_id', $employee->id)
            ->where('credit_year', $year)
            ->first();
        if ($existingYear !== null) {
            $this->counts['conflicting']++;
            return;
        }

        $this->counts['eligible']++;
        if (! $execute) {
            return;
        }

        try {
            DB::transaction(function () use ($expected): void {
                DB::table('leave_credit_year_snapshots')->insert($expected + [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
            $this->counts['created']++;
        } catch (Throwable) {
            $this->counts['failed']++;
        }
    }

    /** @return array<string, mixed> */
    private function expectedSnapshot(
        object $legacy,
        object $employee,
        int $year,
        int $effectivityMonth,
        string $openingVl,
        string $openingSl,
        string $monthlyVl,
        string $monthlySl,
        string $employeeCode
    ): array {
        return [
            'emleaverec_id' => (int) $legacy->id,
            'employee_id' => (int) $employee->id,
            'employee_dtr_id_snapshot' => (int) $employee->dtrid,
            'employee_code_snapshot' => $employeeCode === '' ? null : $employeeCode,
            'credit_year' => $year,
            'policy_id' => null,
            'policy_name_snapshot' => 'Legacy Monthly',
            'source' => 'legacy',
            'accrual_method' => 'monthly',
            'vl_credit_amount' => $monthlyVl,
            'sl_credit_amount' => $monthlySl,
            // Legacy stores only the first accrual month, so configured_month
            // is the lossless compatibility representation of that value.
            'effectivity_basis' => 'configured_month',
            'resolved_effectivity_month' => $effectivityMonth,
            'annual_proration_method' => null,
            'calculated_annual_grant_vl' => null,
            'calculated_annual_grant_sl' => null,
            'vl_carryover_enabled' => null,
            'vl_carryover_limit' => null,
            'sl_carryover_enabled' => null,
            'sl_carryover_limit' => null,
            'opening_vl' => $openingVl,
            'opening_sl' => $openingSl,
            'carryover_vl' => null,
            'carryover_sl' => null,
            'manual_opening_adjustment_vl' => null,
            'manual_opening_adjustment_sl' => null,
            'manual_opening_reason' => null,
            'initialized_by' => null,
            'initialized_at' => null,
        ];
    }

    /** @param array<string, mixed> $expected */
    private function snapshotMatches(object $actual, array $expected): bool
    {
        foreach ($expected as $column => $value) {
            $actualValue = $actual->{$column} ?? null;
            if ($this->canonicalValue($column, $actualValue) !== $this->canonicalValue($column, $value)) {
                return false;
            }
        }

        return true;
    }

    private function canonicalValue(string $column, mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (in_array($column, [
            'vl_credit_amount', 'sl_credit_amount', 'opening_vl', 'opening_sl',
        ], true)) {
            return $this->canonicalAmount($value);
        }

        return trim((string) $value);
    }

    private function amountValue(mixed $value): ?string
    {
        $normalized = trim((string) ($value ?? ''));
        if (preg_match('/^\d{1,8}(?:\.\d{1,3})?$/', $normalized) !== 1) {
            return null;
        }

        return $this->canonicalAmount($normalized);
    }

    private function canonicalAmount(mixed $value): string
    {
        $parts = explode('.', trim((string) $value), 2);
        $integer = ltrim($parts[0] ?? '0', '0');
        $fraction = str_pad($parts[1] ?? '', 3, '0');

        return ($integer === '' ? '0' : $integer).'.'.substr($fraction, 0, 3);
    }

    private function monthValue(mixed $value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return 1;
        }
        if (preg_match('/^\d+$/', trim((string) $value)) !== 1) {
            return null;
        }

        $month = (int) $value;
        return $month >= 1 && $month <= 12 ? $month : null;
    }

    private function integerValue(mixed $value, int $min, int $max): ?int
    {
        if (preg_match('/^\d+$/', trim((string) ($value ?? ''))) !== 1) {
            return null;
        }
        $integer = (int) $value;
        return $integer >= $min && $integer <= $max ? $integer : null;
    }

    private function fitsSignedInt(mixed $value): bool
    {
        if (preg_match('/^-?\d+$/', trim((string) ($value ?? ''))) !== 1) {
            return false;
        }

        $integer = (int) $value;
        return $integer >= -2147483648 && $integer <= 2147483647;
    }
}
