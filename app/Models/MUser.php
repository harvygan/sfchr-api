<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MUser extends Model
{
    protected $table = 'muser';

    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';

    public $timestamps = false; 

    protected $fillable = [
        'id',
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

    protected $hidden = [
        'spassword',
    ];


public function level()
{
    return $this->belongsTo(Ulevel::class, 'levid', 'levid');
}

}
