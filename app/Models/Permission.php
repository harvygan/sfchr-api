<?php

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    protected $fillable = [
        'name',
        'fname',
        'sub_group',
        'sub_name',
        'group',
        'guard_name',

    ];
}