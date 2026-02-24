<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\UserManagement\UserModel;


class ComBranch extends Model
{


    protected $table = 'combranch';
    protected $primaryKey = 'id';

    //protected $keyType = 'string';
    
    protected $fillable = [
        'id',
        'code',
        'name',
        'address',
        'telno',
        'headid'
    ];

    public $timestamps = false;

    public function head()
    {
        // branch.headid references users.id
        return $this->belongsTo(UserModel::class, 'headid', 'id');
    }
}
