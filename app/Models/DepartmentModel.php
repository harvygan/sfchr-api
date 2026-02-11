<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\UserManagement\UserModel;

class DepartmentModel extends Model
{
    protected $table = 'comoffice';
    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'combranch',
        'code',
        'name',
        'headid',
    ];

    public $timestamps = false;

    public function head()
    {
        // branch.headid references users.id
        return $this->belongsTo(UserModel::class, 'headid', 'id');
    }
}
