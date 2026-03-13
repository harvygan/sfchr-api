<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class ComBranch extends Model
{
    protected $table = 'combranch';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'code',
        'name',
        'address',
        'telno',
        'headid',
    ];

    protected $casts = [
        'id' => 'integer',
        'headid' => 'integer',
    ];

    public function head()
    {
        return $this->belongsTo(UserModel::class, 'headid', 'id');
    }

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'branch', 'id');
    }

    public function departments()
    {
        return $this->hasMany(DepartmentModel::class, 'combranch', 'id');
    }
}