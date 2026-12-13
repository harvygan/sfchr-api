<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class PdfFilename
{
    /** @param array<int, mixed> $parts */
    public static function make(array $parts, string $fallback = 'Document'): string
    {
        $safe = [];
        foreach ($parts as $part) {
            if ($part === null || trim((string) $part) === '') continue;
            $value = preg_replace('/[^A-Za-z0-9]+/', '_', Str::ascii(trim((string) $part))) ?? '';
            $value = trim($value, '_');
            if ($value !== '') $safe[] = $value;
        }

        if ($safe === []) {
            $value = preg_replace('/[^A-Za-z0-9]+/', '_', Str::ascii(trim($fallback))) ?? '';
            $safe[] = trim($value, '_') ?: 'Document';
        }

        return implode('_', $safe).'.pdf';
    }
}
