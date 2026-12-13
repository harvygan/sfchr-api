<?php

declare(strict_types=1);

namespace App\Services\Leave;

use App\Models\LeaveCreditPolicy;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeaveCreditPolicyCategoryGuard
{
    public static function assertAvailable(string $category, ?int $exceptId = null): void
    {
        if ($category === LeaveCreditPolicy::CATEGORY_BOTH || ! Schema::hasColumn('leave_credit_policies', 'department_category')) {
            return;
        }

        $exists = LeaveCreditPolicy::query()->where('department_category', $category)
            ->where('is_active', true)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->lockForUpdate()->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'department_category' => ['Only one active policy can apply to this department category. Deactivate the current policy before activating another.'],
            ]);
        }
    }
}
