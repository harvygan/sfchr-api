<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmLoanScheduleModel extends Model
{
    protected $table = 'emloansched';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emloan',
        'amortization',
        'base_amortization',
        'lmnth',
        'lyr',
        'lperiod',
    ];

    protected $casts = [
        'id' => 'integer',
        'emloan' => 'integer',
        'amortization' => 'decimal:2',
        'base_amortization' => 'decimal:2',
        'lmnth' => 'integer',
        'lyr' => 'integer',
        'lperiod' => 'integer',
    ];

    public function loan()
    {
        return $this->belongsTo(EmLoanModel::class, 'emloan', 'id');
    }
}
