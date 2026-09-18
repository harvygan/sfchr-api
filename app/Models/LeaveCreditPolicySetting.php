<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class LeaveCreditPolicySetting extends Model
{
    protected $table = 'leave_credit_policy_settings';

    protected $fillable = [
        'default_policy_id',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'default_policy_id' => 'integer',
            'updated_by' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function defaultPolicy(): BelongsTo
    {
        return $this->belongsTo(LeaveCreditPolicy::class, 'default_policy_id', 'id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(MUser::class, 'updated_by', 'id');
    }
}
