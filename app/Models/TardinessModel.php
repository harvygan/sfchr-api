<?php

namespace App\Models;

use App\Models\DeductionModel;
use Illuminate\Database\Eloquent\Model;

class TardinessModel extends Model
{
    protected $table = 'tardiness';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'deduc',
        'tardi',
        'tardin',
        'tardie',
        'tardien',
    ];

    public function deduction()
    {
        return $this->belongsTo(DeductionModel::class, 'deduc');
    }
}
