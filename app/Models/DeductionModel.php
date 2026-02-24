<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeductionModel extends Model
{
    protected $table = 'deduction';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'code',
        'name',
        'obliga',
        'deductype',
        'contritype',
        'groupto',
        'taxable',
        'ssscon'
    ];

}
