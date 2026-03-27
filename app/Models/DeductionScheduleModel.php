<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use App\Models\DeductionModel;

class DeductionScheduleModel extends Model
{
    protected $table = 'deducsched';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'deducid',
        'econtri',
        'emcontri',
        'schedtype'
    ];

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deducid', 'id');
    }
}
