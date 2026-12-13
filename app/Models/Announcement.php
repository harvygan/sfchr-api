<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class Announcement extends Model
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg'];
    private const VIDEO_EXTENSIONS = ['mp4', 'mov', 'avi', 'webm', 'mkv', 'm4v', 'mpeg', 'mpg'];
    private static ?bool $hasTargetEmployeeIdsColumn = null;

    protected $fillable = [
        'title',
        'description',
        'images',
        'target_employee_ids',
        'posted_by',
        'posted_at',
        'is_active',
    ];

    protected $casts = [
        'images' => 'array',
        'target_employee_ids' => 'array',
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

    public function displayPostedAt(): ?Carbon
    {
        $postedAt = $this->posted_at;
        $createdAt = $this->created_at;

        // Older announcements only captured a date, which was stored at midnight.
        // When that date is the creation date, use the creation timestamp so the
        // UI does not report a misleading 12:00 AM posting time.
        if ($postedAt
            && $createdAt
            && $postedAt->format('H:i:s') === '00:00:00'
            && $postedAt->toDateString() === $createdAt->toDateString()) {
            return $createdAt->copy();
        }

        return $postedAt?->copy() ?? $createdAt?->copy();
    }

    public function scopeVisibleToEmployee(Builder $query, ?int $employeeId): Builder
    {
        if (! $this->supportsTargetEmployeeIds()) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($employeeId) {
            $builder->whereNull('target_employee_ids')
                ->orWhereJsonLength('target_employee_ids', 0);

            if ($employeeId) {
                $builder->orWhereJsonContains('target_employee_ids', $employeeId);
            }
        });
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
                } else {
                    $relativePath = preg_replace('~\\A(?:storage/)+~i', '', $path) ?? $path;
                    $segments = preg_split('~[\\\\/]~', $relativePath) ?: [];
                    if ($relativePath === '' || in_array('..', $segments, true)) {
                        return null;
                    }

                    // The file may be in SFCHR's shared storage rather than
                    // this API project's local public disk. The authenticated
                    // mobile adapter replaces this path with its private URL.
                    $url = '/storage/' . ltrim($relativePath, '/');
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

    public function getAudienceSummaryAttribute(): array
    {
        if (! $this->supportsTargetEmployeeIds()) {
            return [
                'is_all' => true,
                'count' => 0,
                'employee_ids' => [],
            ];
        }

        $ids = collect($this->target_employee_ids ?? [])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->values();

        return [
            'is_all' => $ids->isEmpty(),
            'count' => $ids->count(),
            'employee_ids' => $ids->all(),
        ];
    }

    private function supportsTargetEmployeeIds(): bool
    {
        if (self::$hasTargetEmployeeIdsColumn !== null) {
            return self::$hasTargetEmployeeIdsColumn;
        }

        return self::$hasTargetEmployeeIdsColumn = Schema::hasColumn($this->getTable(), 'target_employee_ids');
    }
}
