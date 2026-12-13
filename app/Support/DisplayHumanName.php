<?php

declare(strict_types=1);

namespace App\Support;

/** Formats a human name for display without changing its stored source value. */
final class DisplayHumanName
{
    public function format(?string $name): string
    {
        if ($name === null || $name === '') {
            return '';
        }

        if (preg_match('//u', $name) !== 1) {
            return trim($name);
        }

        $normalized = preg_replace('/\s+/u', ' ', trim($name));
        if (! is_string($normalized) || $normalized === '') {
            return '';
        }

        if (! function_exists('mb_strtolower') || ! function_exists('mb_strtoupper')) {
            return $normalized;
        }

        $lower = mb_strtolower($normalized, 'UTF-8');
        $upper = mb_strtoupper($normalized, 'UTF-8');

        // Mixed case can carry intentional forms such as McDonald or DeLaCruz.
        if ($normalized !== $lower && $normalized !== $upper) {
            return $normalized;
        }

        $title = preg_replace_callback(
            '/(^|[\s\-\x{2010}-\x{2015}\'\x{2019}])([\p{L}\p{M}\p{N}]+)/u',
            static function (array $match): string {
                $word = mb_strtolower($match[2], 'UTF-8');
                $firstLetter = mb_substr($word, 0, 1, 'UTF-8');

                return $match[1] . mb_strtoupper($firstLetter, 'UTF-8')
                    . mb_substr($word, 1, null, 'UTF-8');
            },
            $lower
        );

        if (! is_string($title)) {
            return $normalized;
        }

        return preg_replace_callback(
            '/(^|\s)(jr|sr|ii|iii|iv|v)\.?$/iu',
            static fn (array $match): string => $match[1] . match (mb_strtolower($match[2], 'UTF-8')) {
                'jr' => 'Jr',
                'sr' => 'Sr',
                'ii' => 'II',
                'iii' => 'III',
                'iv' => 'IV',
                'v' => 'V',
            }
                . (str_ends_with($match[0], '.') ? '.' : ''),
            $title
        ) ?? $title;
    }
}
