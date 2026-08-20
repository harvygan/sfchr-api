<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use App\Models\DtrRec;
use App\Models\DtrRecPrint;
use App\Models\Obtimerec;
use App\Models\EmployeeModel;


class EvalTime extends Model
{
    protected $table = 'evaltime';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'emdtrid',
        'ddate',
        'nlateam',
        'nlateoutam',
        'nlatepm',
        'nlateoutpm',
        'otime',
        'dtype',
        'nday',
    ];

    protected $casts = [
        'id'          => 'integer',
        'emdtrid'     => 'integer',
        'ddate'       => 'date',
        'nlateam'     => 'integer',
        'nlateoutam'  => 'integer',
        'nlatepm'     => 'integer',
        'nlateoutpm'  => 'integer',
        'otime'       => 'integer',
        'dtype'       => 'integer',
        'nday'        => 'string',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emdtrid', 'dtrid');
    }

    /**
     * Ignore stale evaluation rows that no longer have a final DTR record.
     */
    public function scopeBackedByFinalDtr(Builder $query): Builder
    {
        return $query->whereExists(function ($subquery) {
            $subquery->selectRaw('1')
                ->from('dtrrec')
                ->whereColumn('dtrrec.emid', 'evaltime.emdtrid')
                ->whereColumn('dtrrec.dtrdate', 'evaltime.ddate');
        });
    }

    public function getAmLateMinutesAttribute(): int
    {
        return (int) ($this->nlateam ?? 0) + (int) ($this->nlateoutam ?? 0);
    }

    public function getPmLateMinutesAttribute(): int
    {
        return (int) ($this->nlatepm ?? 0) + (int) ($this->nlateoutpm ?? 0);
    }

    public function getTotalLateMinutesAttribute(): int
    {
        return $this->am_late_minutes + $this->pm_late_minutes;
    }

    public function dtrRecord()
    {
        return $this->hasOne(DtrRec::class, 'emid', 'emdtrid')
            ->whereColumn('dtrrec.dtrdate', 'evaltime.ddate');
    }

    public function dtrPrintRecord()
    {
        return $this->hasOne(DtrRecPrint::class, 'emid', 'emdtrid')
            ->whereColumn('dtrrecprint.dtrdate', 'evaltime.ddate');
    }

    public function obTimeRecordsByDate()
    {
        return $this->hasMany(Obtimerec::class, 'emdtrid', 'emdtrid')
            ->whereColumn('obtimerec.ddate', 'evaltime.ddate');
    }

}
