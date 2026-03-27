<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\DeductionModel;

class DeductableContribution extends Model
{
    protected $table = 'deductablecontri';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id',
        'sgrage1',
        'sgrage2',
        'sg',
        'ser',
        'see',
        'deduction'
    ];

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction', 'id');
    }

}
