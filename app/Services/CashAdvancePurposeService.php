<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAdvancePurpose;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CashAdvancePurposeService
{
    private const DEFAULTS = [
        ['code' => 'travel', 'name' => 'Travel', 'is_priority' => false, 'requires_specify' => false],
        ['code' => 'medical', 'name' => 'Medical', 'is_priority' => true, 'requires_specify' => false],
        ['code' => 'school_fee', 'name' => 'School Fee', 'is_priority' => false, 'requires_specify' => false],
        ['code' => 'others', 'name' => 'Others', 'is_priority' => false, 'requires_specify' => true],
    ];

    public function active(): Collection
    {
        if (! Schema::hasTable('cash_advance_purposes')) {
            return collect(array_map(static fn (array $purpose): CashAdvancePurpose => new CashAdvancePurpose($purpose), self::DEFAULTS));
        }

        return CashAdvancePurpose::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function all(): Collection
    {
        if (! Schema::hasTable('cash_advance_purposes')) {
            return collect(array_map(static fn (array $purpose): CashAdvancePurpose => new CashAdvancePurpose($purpose), self::DEFAULTS));
        }

        return CashAdvancePurpose::query()->orderBy('name')->get();
    }

    public function resolveForFiling(int $purposeId, ?string $specify = null): CashAdvancePurpose
    {
        if (! Schema::hasTable('cash_advance_purposes')) {
            throw ValidationException::withMessages([
                'purpose_id' => 'Cash Advance purpose setup is not available until migration 145 is applied.',
            ]);
        }

        $purpose = CashAdvancePurpose::query()
            ->whereKey($purposeId)
            ->where('is_active', true)
            ->first();

        if (! $purpose) {
            throw ValidationException::withMessages(['purpose_id' => 'Select a valid active Cash Advance purpose.']);
        }

        $specify = trim((string) $specify);
        if ($purpose->requires_specify && $specify === '') {
            throw ValidationException::withMessages([
                'purpose_specify' => 'Specify the reason for the selected Cash Advance purpose.',
            ]);
        }

        if (! $purpose->requires_specify && $specify !== '') {
            throw ValidationException::withMessages([
                'purpose_specify' => 'Specify is only available for purposes configured to require it.',
            ]);
        }

        return $purpose;
    }
}
