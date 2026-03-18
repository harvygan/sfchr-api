<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Ovtime;
use App\Models\Ovtimerec;
use App\Models\Ovtimeset;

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

    public function overtimeEntries()
    {
        return $this->hasMany(Ovtime::class, 'benifid', 'id');
    }

    public function overtimeRecords()
    {
        return $this->hasMany(Ovtimerec::class, 'benifid', 'id');
    }

    public function overtimeSettings()
    {
        return $this->hasMany(Ovtimeset::class, 'benifid', 'id');
    }
}
