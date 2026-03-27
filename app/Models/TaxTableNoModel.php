<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\DeductionModel;

class TaxTableNoModel extends Model
{
    protected $table = 'taxtableno';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'noh',
        'rexem',
        'rstaus',
        'deduction'
    ];

    public function deductionDetail()
    {
        return $this->belongsTo(DeductionModel::class, 'deduction', 'id');
    }


}
