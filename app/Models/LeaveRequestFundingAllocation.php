<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveRequestFundingAllocation extends Model
{
    protected $table = 'leave_request_funding_allocations';

    protected $fillable = [
        'leavefile_id',
        'stage',
        'version',
        'funding_kind',
        'bucket',
        'bucket_key',
        'days',
        'actor_user_id',
        'actor_employee_id',
        'reason',
        'status',
        'supersedes_id',
        'idempotency_key',
        'finalized_at',
        'reversed_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'leavefile_id' => 'integer',
        'version' => 'integer',
        'days' => 'decimal:3',
        'actor_user_id' => 'integer',
        'actor_employee_id' => 'integer',
        'supersedes_id' => 'integer',
        'finalized_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile_id', 'id');
    }
}
