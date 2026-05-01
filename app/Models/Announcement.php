<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Announcement extends Model
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'];
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'm4v', 'mpeg', 'mpg'];

    protected $fillable = [
        'title',
        'description',
        'images',
        'posted_by',
        'posted_at',
        'is_active',
    ];

    protected $casts = [
        'images' => 'array',
        'posted_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'image_urls',
        'attachment_items',
    ];

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'posted_by', 'id');
    }

    public function views(): HasMany
    {
        return $this->hasMany(AnnouncementView::class, 'announcement_id', 'id');
    }

    public function getImageUrlsAttribute(): array
    {
        return collect($this->attachment_items)
            ->where('is_image', true)
            ->pluck('url')
            ->filter()
            ->values()
            ->all();
    }

    public function getAttachmentItemsAttribute(): array
    {
        return collect($this->images ?? [])
            ->map(function ($path) {
                $path = trim((string) $path);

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
                    'name' => basename($path),
                    'extension' => $extension,
                    'is_image' => $isImage,
                    'is_video' => in_array($extension, self::VIDEO_EXTENSIONS, true),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
