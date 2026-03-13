<?php

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class DepartmentModel extends Model
{
    protected $table = 'comoffice';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'combranch',
        'code',
        'name',
        'headid',
    ];

    protected $casts = [
        'id' => 'integer',
        'combranch' => 'integer',
        'headid' => 'integer',
    ];

    public function branch()
    {
        return $this->belongsTo(ComBranch::class, 'combranch', 'id');
    }

    public function head()
    {
        return $this->belongsTo(UserModel::class, 'headid', 'id');
    }

    public function employees()
    {
        return $this->hasMany(EmployeeModel::class, 'dept', 'id');
    }
}