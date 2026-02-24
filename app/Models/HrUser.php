<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

    


class HrUser extends Model
{
    protected $table = 'users';
    protected $primaryKey = 'id';
    protected $fillable = [
        'id',
        'name',
        'user_id',
        'email',
        'position',
        'role_name',
        'password',
        'status',
        'department',
        'designation',
        'phone_number',
        'location',
        'join_date',
        'experience',
        'last_login',
        'avatar',
    ];

    protected $hidden = ['password', 'remember_token'];
}
