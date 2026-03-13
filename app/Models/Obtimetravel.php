<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;

class Obtimetravel extends Model
{
    protected $table = 'obtimetravel';
    protected $primaryKey = 'id';
    public $incrementing = true;
    protected $keyType = 'int';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'obtime',
        'placevisit',
        'datetravel',
        'departime',
        'arrivaltime',
        'meanstransport',
        'transportation',
        'allowance',
        'totalamnt',
        'obtype',
    ];

    public function obTime()
    {
        return $this->belongsTo(OBTime::class, 'obtime', 'id');
    }
}