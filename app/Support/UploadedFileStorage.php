<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Stores validated PHP uploads from their original temporary pathname.
 * This avoids depending on SplFileInfo::getRealPath() on Windows/IIS.
 */
final class UploadedFileStorage
{
    public static function sourcePath(UploadedFile $file, string $label = 'Uploaded file'): string
    {
        if (! $file->isValid()) {
            throw new RuntimeException(sprintf(
                '%s upload is invalid (PHP upload error %d).',
                $label,
                $file->getError(),
            ));
        }

        $path = $file->getPathname();
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException(sprintf('%s temporary upload file is missing or unreadable.', $label));
        }

        return $path;
    }

    public static function sha256(UploadedFile $file, string $label = 'Uploaded file'): string
    {
        $stream = self::openReadStream($file, $label);

        try {
            $context = hash_init('sha256');
            if (hash_update_stream($context, $stream) === false) {
                throw new RuntimeException(sprintf('%s checksum could not be generated.', $label));
            }

            return hash_final($context);
        } finally {
            fclose($stream);
        }
    }

    /**
     * Return a content-derived extension after confirming the PHP upload is readable.
     * Never use the client-supplied filename extension for a stored image.
     */
    public static function extension(UploadedFile $file, array $allowed, string $label = 'Uploaded file'): string
    {
        self::sourcePath($file, $label);

        $extension = strtolower((string) $file->guessExtension());
        $allowed = array_map(static fn ($value): string => strtolower((string) $value), $allowed);

        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            throw new RuntimeException(sprintf('%s has an unsupported file type.', $label));
        }

        return $extension;
    }

    public static function store(
        UploadedFile $file,
        string $directory,
        string $disk = 'local',
        string $label = 'Uploaded file',
    ): string {
        self::sourcePath($file, $label);

        return self::storeAs($file, $directory, $file->hashName(), $disk, $label);
    }

    public static function storeAs(
        UploadedFile $file,
        string $directory,
        string $name,
        string $disk = 'local',
        string $label = 'Uploaded file',
    ): string {
        $path = self::storagePath($directory, $name);
        $storage = Storage::disk($disk);
        $alreadyExists = $storage->exists($path);
        $stream = self::openReadStream($file, $label);

        try {
            $stored = $storage->writeStream($path, $stream);
        } catch (Throwable $exception) {
            if (! $alreadyExists) {
                try { $storage->delete($path); } catch (Throwable) {}
            }
            throw $exception;
        } finally {
            fclose($stream);
        }

        if (! $stored) {
            if (! $alreadyExists) {
                try { $storage->delete($path); } catch (Throwable) {}
            }
            throw new RuntimeException(sprintf('%s could not be stored on the %s disk.', $label, $disk));
        }

        return $path;
    }

    /** @return resource */
    private static function openReadStream(UploadedFile $file, string $label)
    {
        $path = self::sourcePath($file, $label);
        $stream = @fopen($path, 'rb');

        if (! is_resource($stream)) {
            throw new RuntimeException(sprintf('%s temporary upload file could not be opened.', $label));
        }

        return $stream;
    }

    private static function storagePath(string $directory, string $name): string
    {
        $directory = trim(str_replace('\\', '/', $directory), '/');
        $name = str_replace('\\', '/', $name);

        if (
            $name === ''
            || $name === '.'
            || $name === '..'
            || str_contains($name, '/')
            || str_contains($name, "\0")
        ) {
            throw new RuntimeException('The uploaded file destination name is invalid.');
        }

        foreach ($directory === '' ? [] : explode('/', $directory) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('The uploaded file destination directory is invalid.');
            }
        }

        return $directory === '' ? $name : $directory.'/'.$name;
    }
}
