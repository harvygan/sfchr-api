<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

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
}