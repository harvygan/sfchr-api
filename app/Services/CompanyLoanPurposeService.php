<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CompanyLoanPurpose;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CompanyLoanPurposeService
{
    private const DEFAULTS = [
        ['code' => 'medical', 'name' => 'Medical', 'is_priority' => true, 'requires_specify' => false],
        ['code' => 'travel', 'name' => 'Travel', 'is_priority' => false, 'requires_specify' => false],
        ['code' => 'school_fee', 'name' => 'School Fee', 'is_priority' => false, 'requires_specify' => false],
        ['code' => 'others', 'name' => 'Others', 'is_priority' => false, 'requires_specify' => true],
    ];

    public function active(): Collection
    {
        if (! Schema::hasTable('company_loan_purposes')) {
            return collect();
        }

        return CompanyLoanPurpose::query()->where('is_active', true)->orderBy('name')->get();
    }

    public function all(): Collection
    {
        if (! Schema::hasTable('company_loan_purposes')) {
            return collect();
        }

        return CompanyLoanPurpose::query()->orderBy('name')->get();
    }

    public function resolveForFiling(int $purposeId, ?string $specify = null): CompanyLoanPurpose
    {
        $purpose = CompanyLoanPurpose::query()->whereKey($purposeId)->where('is_active', true)->first();
        if (! $purpose) {
            throw ValidationException::withMessages(['purpose_id' => 'Select an active Company Loan purpose.']);
        }

        $specify = trim((string) $specify);
        if ($purpose->requires_specify && $specify === '') {
            throw ValidationException::withMessages(['purpose_specify' => 'Please specify the reason for this Company Loan.']);
        }
        if (! $purpose->requires_specify && $specify !== '') {
            throw ValidationException::withMessages(['purpose_specify' => 'This purpose does not accept additional details.']);
        }

        return $purpose;
    }

    public function defaultPurposes(): array
    {
        return self::DEFAULTS;
    }
}
