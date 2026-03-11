<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LegacyPayReleaseModel extends Model
{
    protected $table = 'payrelease';
    protected $primaryKey = 'emid';
    public $timestamps = false;
    public $incrementing = false;

    protected $fillable = [
        'emid',
        'payid',
        'lmnth',
        'lyr',
        'payprd',
        'paytype',
        'eeamt',
        'eramt',
        'payrel',
        'lnid',
        'empro',
        'onhold',
    ];

    protected $casts = [
        'emid' => 'integer',
        'payid' => 'integer',
        'lmnth' => 'integer',
        'lyr' => 'integer',
        'payprd' => 'integer',
        'paytype' => 'integer',
        'eeamt' => 'float',
        'eramt' => 'float',
        'payrel' => 'integer',
        'lnid' => 'integer',
        'empro' => 'integer',
        'onhold' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function loan()
    {
        return $this->belongsTo(EmLoanModel::class, 'lnid', 'id');
    }
}