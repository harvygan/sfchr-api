<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemoDecisionMessage extends Model
{
    protected $fillable = [
        'memo_decision_id',
        'memo_id',
        'employee_id',
        'decided_by',
        'decision_type',
        'remarks',
        'suspension_start_date',
        'suspension_end_date',
        'decided_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'suspension_start_date' => 'date',
        'suspension_end_date' => 'date',
    ];

    public function decision(): BelongsTo
    {
        return $this->belongsTo(MemoDecision::class, 'memo_decision_id', 'id');
    }

    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class, 'memo_id', 'id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'decided_by', 'id');
    }
}
