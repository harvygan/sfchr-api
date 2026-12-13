<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveApprovalAction extends Model
{
    protected $table = 'leave_approval_actions';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['acted_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Approval history cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('Approval history cannot be deleted.'));
    }
}
