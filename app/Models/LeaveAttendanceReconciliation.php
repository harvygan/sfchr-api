<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveAttendanceReconciliation extends Model
{
    protected $table = 'leave_attendance_reconciliations';

    protected $guarded = ['id'];

    protected $casts = [
        'id' => 'integer',
        'leavefile_id' => 'integer',
        'employee_id' => 'integer',
        'attendance_date' => 'date:Y-m-d',
        'voided_units' => 'decimal:3',
        'refunded_vl' => 'decimal:3',
        'refunded_sl' => 'decimal:3',
        'refunded_sil' => 'decimal:3',
        'reconciliation_run_id' => 'integer',
        'actor_user_id' => 'integer',
        'projection_applied' => 'boolean',
        'metadata' => 'array',
    ];

    public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile_id', 'id');
    }
}
