<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BenefitAdvanceRequest;
use App\Models\BenefitAdvanceRequestHistory;

final class BenefitAdvanceHistoryWriter
{
    public function write(
        BenefitAdvanceRequest $request,
        string $action,
        string $description,
        ?array $oldValues,
        ?array $newValues,
        ?int $actorUserId,
    ): BenefitAdvanceRequestHistory {
        return $request->histories()->create([
            'actor_user_id' => $actorUserId,
            'action' => $action,
            'description' => $description,
            'old_values' => $oldValues,
            'new_values' => $newValues,
        ]);
    }
}
