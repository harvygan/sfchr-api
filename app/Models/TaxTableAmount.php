<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxTableAmount extends Model
{
    protected $table = 'taxtableamt';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'taxtablename',
        'taxno',
        'sgamt'
    ];

    public function bracket()
    {
        return $this->belongsTo(TaxTableNameModel::class, 'taxtablename', 'id');
    }


}
