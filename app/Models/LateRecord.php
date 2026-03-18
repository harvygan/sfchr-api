<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LateRecord extends Model
{
    protected $table = 'laterecord';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emid',
        'nolate',
        'nod',
        'nohr',
        'nomin',
        'recmon',
        'recyr',
        'rtype',
    ];

    protected $casts = [
        'id'     => 'integer',
        'emid'   => 'integer',
        'nolate' => 'integer',
        'nod'    => 'integer',
        'nohr'   => 'integer',
        'nomin'  => 'integer',
        'rtype'  => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'dtrid');
    }
}