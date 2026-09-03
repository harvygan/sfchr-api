<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\SchedSpecial;

class SchedSpecialDetModel extends Model
{
    protected $table = 'schedspecialdet';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'schedspec',
        'specdate',
        'day_type',
        'is_overnight',
        'amintime',
        'amouttime',
        'pmintime',
        'pmouttime',
        'aminottime',
        'amoutottime',
        'pminottime',
        'pmoutottime',
    ];

    protected $casts = [
        'id' => 'integer',
        'schedspec' => 'integer',
        'specdate' => 'date',
        'is_overnight' => 'boolean',
    ];

    public function scheduleSpecial()
    {
        return $this->belongsTo(SchedSpecial::class, 'schedspec', 'id');
    }
}
