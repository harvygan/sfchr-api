<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\OBTime;
use App\Models\EmployeeModel;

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

        public function employee()
    {
        return $this->hasOneThrough(
            EmployeeModel::class,
            OBTime::class,
            'id',      // obtime.id
            'dtrid',   // employee.dtrid
            'obtime',  // obtimetravel.obtime
            'dtremid'  // obtime.dtremid
        );
    }
}