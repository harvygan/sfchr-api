<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\DeductionModel;

class Regdeduc extends Model
{
    protected $table = 'regdeduc';
    protected $primaryKey = 'id';
    protected $fillable = [
        'id',
        'deducid',
        'code',
        'emcon',
        'emrcon',
    ];

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deducid', 'id');
    }

}
