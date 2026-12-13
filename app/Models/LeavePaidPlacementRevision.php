<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeavePaidPlacementRevision extends Model
{
    protected $table = 'leave_paid_placement_revisions';

    protected $guarded = ['id'];

    protected $casts = [
        'work_date' => 'date',
        'requested_paid_days' => 'decimal:3',
        'requested_unpaid_days' => 'decimal:3',
        'final_paid_days' => 'decimal:3',
        'final_unpaid_days' => 'decimal:3',
        'approved_at' => 'datetime',
        'metadata' => 'array',
    ];
}
