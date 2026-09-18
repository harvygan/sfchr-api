<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DtrLeaveCreditConversion extends Model
{
    protected $table = 'dtr_leave_credit_conversions';

    protected $fillable = [
        'source_record_id',
        'employee_id',
        'employee_dtr_id',
        'source_date',
        'credit_year',
        'credit_month',
        'credit_cutoff',
        'posting_mode',
        'bucket',
        'late_minutes',
        'scheduled_workday_minutes',
        'leave_units',
        'domain_version',
        'snapshot_id',
        'actor_id',
        'status',
        'reversal_of_id',
        'posting_fingerprint',
        'voided_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'source_record_id' => 'integer',
        'employee_id' => 'integer',
        'credit_year' => 'integer',
        'credit_month' => 'integer',
        'late_minutes' => 'integer',
        'scheduled_workday_minutes' => 'integer',
        'domain_version' => 'integer',
        'snapshot_id' => 'integer',
        'actor_id' => 'integer',
        'reversal_of_id' => 'integer',
        'leave_units' => 'float',
        'source_date' => 'date',
        'voided_at' => 'datetime',
    ];
}
