<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeductionMemberModel extends Model
{
    protected $table = 'deducmember';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'deducid',
        'employee',
        'ftax'
    ];
}
