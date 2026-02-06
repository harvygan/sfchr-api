<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComBranch extends Model
{
    protected $table = 'combranch';
    protected $primaryKey = 'id';
    public $incrementing = True;
    //protected $keyType = 'string';
    public $timestamps = false;
    protected $fillable = [
        'id',
        'code',
        'name',
        'address',
        'telno',
        'headid'
    ];
}
