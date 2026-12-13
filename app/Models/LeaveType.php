<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveType extends Model
{
    protected $table = 'leave_types';
    protected $guarded = ['id', 'code', 'legacy_code'];
    protected $casts = ['is_active' => 'boolean', 'current_revision' => 'integer', 'legacy_code' => 'integer'];

    public function revisions() { return $this->hasMany(LeaveTypeRevision::class); }
    public function currentRules() { return $this->hasOne(LeaveTypeRevision::class)->latestOfMany('revision'); }
}
