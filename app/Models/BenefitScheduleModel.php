<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

class BenefitScheduleModel extends Model
{
    protected $table = 'benesched';
    public $timestamps = false;
    protected $primaryKey = 'id';
    protected $fillable = [
        'id',
        'beneid',
        'schedtype',
        'benshare'
    ];

    public function benefit()
    {
        return $this->belongsTo(BenefitModel::class, 'beneid', 'id');
    }

}
