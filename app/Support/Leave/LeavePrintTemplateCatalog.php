<?php

declare(strict_types=1);

namespace App\Support\Leave;

final class LeavePrintTemplateCatalog
{
    public const GENERAL = 'general';
    public const VACATION = 'vacation';
    public const SICK = 'sick';
    public const BIRTHDAY = 'birthday';

    public static function all(): array
    {
        return [
            self::GENERAL => ['name' => 'Existing General Leave Form', 'status' => 'available', 'revision' => 1, 'profiles' => ['general', 'vacation', 'sick']],
            self::VACATION => ['name' => 'Vacation Leave Application Form', 'status' => 'available', 'revision' => 1, 'profiles' => ['vacation', 'general']],
            self::SICK => ['name' => 'Sick Leave Application Form', 'status' => 'available', 'revision' => 1, 'profiles' => ['sick']],
            self::BIRTHDAY => ['name' => 'Birthday Leave Application Form', 'status' => 'available', 'revision' => 1, 'profiles' => ['birthday']],
        ];
    }

    public static function supports(string $template, string $profile): bool
    {
        return in_array($profile, self::all()[$template]['profiles'] ?? [], true);
    }
}
