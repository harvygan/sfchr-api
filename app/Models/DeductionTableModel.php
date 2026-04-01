<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeductionTableModel extends Model
{
    protected $table = 'deductablecontri';
    public $timestamps = false;

    protected $primaryKey = 'id';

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
