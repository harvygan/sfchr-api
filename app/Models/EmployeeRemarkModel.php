<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;
use App\Models\OBTime;
use App\Models\LegacyPayReleaseModel;

class EmployeeRemarkModel extends Model
{
    protected $table = 'emremark';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'title',
    ];

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'emremark', 'id');
    }

    public function travelOrders()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'emremark', // employee.emremark
            'dtremid',  // obtime.dtremid
            'id',       // emremark.id
            'dtrid'     // employee.dtrid
        )->where('obtime.typerec', 3);
    }

    public function officialBusinesses()
    {
        return $this->hasManyThrough(
            OBTime::class,
            EmployeeModel::class,
            'emremark', // employee.emremark
            'dtremid',  // obtime.dtremid
            'id',       // emremark.id
            'dtrid'     // employee.dtrid
        )->where('obtime.typerec', 1);
    }

    public function payReleases()
    {
        return $this->hasManyThrough(
            LegacyPayReleaseModel::class,
            EmployeeModel::class,
            'emremark',
            'emid',
            'id',
            'id'
        );
    }

}