<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MemoResponse extends Model
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'];
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'm4v', 'mpeg', 'mpg'];

    protected $fillable = [
        'memo_id',
        'employee_id',
        'response_sequence',
        'response_text',
        'attachment_path',
        'attachment_paths',
        'status',
        'responded_at',
    ];

    protected $casts = [
        'responded_at' => 'datetime',
        'attachment_paths' => 'array',
        'response_sequence' => 'integer',
    ];

    protected $appends = [
        'attachment_items',
    ];

    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class, 'memo_id', 'id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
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
                $path = is_array($attachment)
                    ? trim((string) ($attachment['path'] ?? ''))
                    : trim((string) $attachment);
                $name = is_array($attachment) ? trim((string) ($attachment['name'] ?? '')) : '';

                if ($path === '') {
                    return null;
                }

                $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
                $url = Storage::disk('public')->exists($path) ? '/storage/' . ltrim($path, '/') : null;

                if (! $url) {
                    return null;
                }

                return [
                    'path' => $path,
                    'url' => $url,
                    'name' => $name !== '' ? $name : basename($path),
                    'extension' => $extension,
                    'is_image' => in_array($extension, self::IMAGE_EXTENSIONS, true),
                    'is_video' => in_array($extension, self::VIDEO_EXTENSIONS, true),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
