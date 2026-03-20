<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmResignedModel extends Model
{
    protected $table = 'emresigned';

    protected $primaryKey = 'id';

    public $timestamps = false;

    protected $fillable = [
        'emid',
        'datefile',
        'reason',
        'dateeffect',
        'remarks',
        'clearance',
    ];

    protected $casts = [
        'id'         => 'integer',
        'emid'       => 'integer',
        'datefile'   => 'date:Y-m-d',
        'dateeffect' => 'date:Y-m-d',
        'remarks'    => 'integer',
        'clearance'  => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

    public function remark()
    {
        return $this->belongsTo(EmployeeRemarkModel::class, 'remarks', 'id');
    }

    public function getClearanceLabelAttribute(): string
    {
        return match ((int) $this->clearance) {
            1 => 'Pending',
            2 => 'Cleared',
            3 => 'Uncleared',
            default => '',
        };
    }
}