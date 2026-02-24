<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BenefitModel extends Model
{
    protected $table = 'benefit';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'code',
        'name',
        'contri',
        'tax',
        'typebeni',
        'ratebeni',
        'ssscon',
    ];

    public function schedules()
    {
        return $this->hasMany(BenefitScheduleModel::class, 'beneid');
    }
}
