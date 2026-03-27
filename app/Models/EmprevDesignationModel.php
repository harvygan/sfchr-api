<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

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

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

}
