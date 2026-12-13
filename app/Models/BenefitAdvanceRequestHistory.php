<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class BenefitAdvanceRequestHistory extends Model
{
    protected $table = 'benefit_advance_request_histories';

    protected $fillable = [
        'benefit_advance_request_id', 'actor_user_id', 'action', 'description', 'old_values', 'new_values',
    ];

    protected $casts = [
        'benefit_advance_request_id' => 'integer',
        'actor_user_id' => 'integer',
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(BenefitAdvanceRequest::class, 'benefit_advance_request_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'actor_user_id');
    }
}
