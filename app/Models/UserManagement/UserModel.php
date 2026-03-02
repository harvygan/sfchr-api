<?php

namespace App\Models\UserManagement;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;


class UserModel extends Authenticatable
{
    use HasRoles;

    protected $guard_name = 'web'; // important

    protected $table = 'muser';

    protected $primaryKey = 'id';

    protected $fillable = [
        'levid',
        'fullname',
        'username',
        'uname',
        'dept',
        'spassword',
        'position',
        'semid',
        'puid',
    ];

    public $timestamps = false;

    // Optional: set custom password column for auth
    public function getAuthPassword()
    {
        return $this->spassword;
    }
}
