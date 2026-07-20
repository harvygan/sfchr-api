<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OvtimereqSegment extends Model
{
    protected $table = 'ovtimereq_segments';

    protected $fillable = [
        'ovtimereq_id',
        'ot_start_at',
        'ot_end_at',
        'sort_order',
    ];

    protected $casts = [
        'ovtimereq_id' => 'integer',
        'ot_start_at' => 'datetime',
        'ot_end_at' => 'datetime',
        'sort_order' => 'integer',
    ];

    public function overtimeRequest()
    {
        return $this->belongsTo(Ovtimereq::class, 'ovtimereq_id', 'id');
    }
}
