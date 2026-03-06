<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmprevDesignationModel extends Model
{
    protected $table = 'emprevdesig';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'name',
        'dfr',
        'dto',
        'emid'
    ];
}
