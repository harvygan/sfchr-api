<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\LegacyPayReleaseModel;


class EmployeePositionModel extends Model
{
    protected $table = 'emposition';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'title'
    ];

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'empos', 'id');
    }

    public function travelOrders()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'empos',    // employee.empos
            'dtremid',  // obtime.dtremid
            'id',       // emposition.id
            'dtrid'     // employee.dtrid
        )->where('obtime.typerec', 3);
    }

    public function officialBusinesses()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'empos',    // employee.empos
            'dtremid',  // obtime.dtremid
            'id',       // emposition.id
            'dtrid'     // employee.dtrid
        )->where('obtime.typerec', 1);
    }

    public function payReleases()
    {
        return $this->hasManyThrough(
            LegacyPayReleaseModel::class,
            EmployeeModel::class,
            'empos',
            'emid',
            'id',
            'id'
        );
    }


}
