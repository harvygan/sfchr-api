<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Memo extends Model
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'];
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'm4v', 'mpeg', 'mpg'];

    protected $fillable = [
        'batch_key',
        'employee_id',
        'assigned_by',
        'title',
        'description',
        'offense_category_id',
        'severity',
        'severity_level_id',
        'attachment_path',
        'attachment_paths',
        'assigned_at',
        'acknowledged_at',
    ];

    protected $casts = [
        'attachment_paths' => 'array',
        'assigned_at' => 'datetime',
        'acknowledged_at' => 'datetime',
    ];

    protected $appends = [
        'attachment_url',
        'attachment_items',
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

    public function offenseCategory(): BelongsTo
    {
        return $this->belongsTo(MemoOffenseCategory::class, 'offense_category_id', 'id');
    }

    public function severityLevel(): BelongsTo
    {
        return $this->belongsTo(MemoSeverityLevel::class, 'severity_level_id', 'id');
    }

    public function response(): HasOne
    {
        return $this->hasOne(MemoResponse::class, 'memo_id', 'id')->latestOfMany();
    }

    public function responses(): HasMany
    {
        return $this->hasMany(MemoResponse::class, 'memo_id', 'id');
    }

    public function decision(): HasOne
    {
        return $this->hasOne(MemoDecision::class, 'memo_id', 'id');
    }

    public function getAttachmentUrlAttribute(): ?string
    {
        return collect($this->attachment_items)
            ->pluck('url')
            ->filter()
            ->first();
    }

    public function getAttachmentItemsAttribute(): array
    {
        $paths = $this->attachment_paths;

        if (! is_array($paths) || ! count($paths)) {
            $legacyPath = trim((string) ($this->attachment_path ?? ''));
            $paths = $legacyPath !== '' ? [$legacyPath] : [];
        }

        return collect($paths)
            ->map(function ($attachment) {
                $path = '';
                $name = null;

                if (is_array($attachment)) {
                    $path = trim((string) ($attachment['path'] ?? ''));
                    $name = trim((string) ($attachment['name'] ?? ''));
                } else {
                    $path = trim((string) $attachment);
                }

                if ($path === '') {
                    return null;
                }

                $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
                $isImage = in_array($extension, self::IMAGE_EXTENSIONS, true);
                $url = null;

                if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
                    $url = $path;
                } elseif (Storage::disk('public')->exists($path)) {
                    $url = '/storage/' . ltrim($path, '/');
                }

                if (! $url) {
                    return null;
                }

                return [
                    'path' => $path,
                    'url' => $url,
                    'name' => $name !== '' ? $name : basename($path),
                    'extension' => $extension,
                    'is_image' => $isImage,
                    'is_video' => in_array($extension, self::VIDEO_EXTENSIONS, true),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function getResponseStatusAttribute(): string
    {
        return $this->hasSubmittedResponse() ? 'responded' : 'pending';
    }

    public function getEffectiveStatusAttribute(): string
    {
        return $this->decision?->decision_type ?? $this->response_status;
    }

    public function hasSubmittedResponse(): bool
    {
        return $this->responses()
            ->whereNotNull('response_text')
            ->where('response_text', '<>', '')
            ->exists();
    }
}
