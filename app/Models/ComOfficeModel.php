<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComOfficeModel extends Model
{
    protected $table = 'comoffice';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'combranch',
        'code',
        'name',
        'headid'
    ];
}
