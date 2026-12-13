<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Throwable;

/** Resolves managed files while older records are still stored on the public disk. */
final class StoredFile
{
    public static function normalizePath(string $path): ?string
    {
        $path = trim(str_replace('\\', '/', $path));

        if ($path === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1) {
            return null;
        }

        if (str_starts_with($path, '/storage/')) {
            $path = substr($path, strlen('/storage/'));
        } elseif (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        } else {
            $path = ltrim($path, '/');
        }

        if ($path === '' || str_contains($path, "\0")) {
            return null;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $path;
    }

    public static function diskFor(string $path, array $disks = ['local', 'public']): ?string
    {
        $path = self::normalizePath($path);
        if ($path === null) {
            return null;
        }

        foreach ($disks as $diskName) {
            try {
                if (Storage::disk($diskName)->exists($path)) {
                    return $diskName;
                }
            } catch (Throwable) {
                // Continue to the next disk so a legacy file can still be served.
            }
        }

        return null;
    }

    public static function delete(string $path, array $disks = ['local', 'public']): void
    {
        $path = self::normalizePath($path);
        if ($path === null) {
            return;
        }

        foreach (array_unique($disks) as $diskName) {
            try {
                $disk = Storage::disk($diskName);
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            } catch (Throwable) {
                // Cleanup failures must not turn a successful database operation into a failed request.
            }
        }
    }
}
