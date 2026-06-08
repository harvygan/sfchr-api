<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceSetting extends Model
{
    protected $table = 'attendance_settings';

    protected $fillable = [
        'setting_key',
        'setting_value',
        'description',
    ];

    public static function getInt(string $key, int $default = 0): int
    {
        $value = static::query()
            ->where('setting_key', $key)
            ->value('setting_value');

        if ($value === null || $value === '') {
            return $default;
        }

        return (int) $value;
    }

    public static function setValue(string $key, mixed $value, ?string $description = null): self
    {
        return static::query()->updateOrCreate(
            ['setting_key' => $key],
            [
                'setting_value' => (string) $value,
                'description' => $description,
            ]
        );
    }
}
