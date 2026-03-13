<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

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

}
