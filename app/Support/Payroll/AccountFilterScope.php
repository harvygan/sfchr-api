<?php

declare(strict_types=1);

namespace App\Support\Payroll;

use App\Models\AccountGroup;
use App\Models\ComBranch;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class AccountFilterScope
{
    public static function activeAccounts(): Collection
    {
        return AccountGroup::query()->active()->orderBy('code')->get(['id', 'code', 'name', 'is_active']);
    }

    public static function allAccounts(): Collection
    {
        return AccountGroup::query()->orderByDesc('is_active')->orderBy('code')->get(['id', 'code', 'name', 'is_active']);
    }

    public static function branchAllows(?int $branchId): bool
    {
        return $branchId !== null
            && ComBranch::query()->whereKey($branchId)->where('account_filter_enabled', true)->exists();
    }

    public static function normalize(?int $branchId, mixed $accountGroup): ?string
    {
        $accountGroup = trim((string) ($accountGroup ?? ''));

        if ($accountGroup === '') {
            return null;
        }

        if ($branchId === null) {
            throw ValidationException::withMessages([
                'account_group' => 'Account filtering is available only when a specific branch with Account filtering enabled is selected.',
            ]);
        }

        $branch = ComBranch::query()
            ->select(['id', 'account_filter_enabled'])
            ->find($branchId);

        if ($branch === null) {
            throw ValidationException::withMessages([
                'account_group' => 'The selected branch is invalid for Account filtering.',
            ]);
        }

        if (! (bool) $branch->account_filter_enabled) {
            throw ValidationException::withMessages([
                'account_group' => 'Account filtering is available only for branches with Account filtering enabled.',
            ]);
        }

        $normalizedCode = AccountGroup::query()
            ->active()
            ->whereRaw('UPPER(code) = ?', [strtoupper($accountGroup)])
            ->value('code');

        if ($normalizedCode === null) {
            throw ValidationException::withMessages([
                'account_group' => 'The selected Account is invalid or inactive.',
            ]);
        }

        return (string) $normalizedCode;
    }
}
