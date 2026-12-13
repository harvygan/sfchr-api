<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveFilingSubmission extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['snapshot' => 'array', 'funding' => 'array', 'version' => 'integer', 'cancelled_at' => 'datetime'];
    public function leave() { return $this->belongsTo(LeaveFile::class, 'leavefile_id'); }
}
