<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemoDecision extends Model
{
    protected $fillable = [
        'memo_id',
        'employee_id',
        'memo_response_id',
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

    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class, 'memo_id', 'id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(MemoResponse::class, 'memo_response_id', 'id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'decided_by', 'id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MemoDecisionMessage::class, 'memo_decision_id', 'id');
    }
}
