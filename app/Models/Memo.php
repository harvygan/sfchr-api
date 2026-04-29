<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Memo extends Model
{
    protected $fillable = [
        'batch_key',
        'employee_id',
        'assigned_by',
        'title',
        'description',
        'severity',
        'attachment_path',
        'assigned_at',
        'acknowledged_at',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    protected $appends = [
        'attachment_url',
        'response_status',
        'effective_status',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'assigned_by', 'id');
    }

    public function response(): HasOne
    {
        return $this->hasOne(MemoResponse::class, 'memo_id', 'id');
    }

    public function decision(): HasOne
    {
        return $this->hasOne(MemoDecision::class, 'memo_id', 'id');
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        $path = trim((string) ($this->attachment_path ?? ''));

        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        if (Storage::disk('public')->exists($path)) {
            return '/storage/' . ltrim($path, '/');
        }

        return null;
    }

    public function getResponseStatusAttribute(): string
    {
        return $this->response ? 'responded' : 'pending';
    }

    public function getEffectiveStatusAttribute(): string
    {
        return $this->decision?->decision_type ?? $this->response_status;
    }
}
