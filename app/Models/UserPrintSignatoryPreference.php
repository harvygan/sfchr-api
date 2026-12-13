<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserPrintSignatoryPreference extends Model
{
    protected $table = 'user_print_signatory_preferences';

    protected $fillable = [
        'user_id',
        'module_key',
        'role_key',
        'display_name',
        'display_position',
    ];

    protected $casts = [
        'user_id' => 'integer',
    ];
}
