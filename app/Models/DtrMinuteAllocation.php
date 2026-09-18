<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DtrMinuteAllocation extends Model
{
    protected $table = 'dtr_minute_allocations';

    protected $fillable = [
        'employee_id',
        'employee_dtr_id',
        'dtr_record_id',
        'source_date',
        'base_date_from',
        'base_date_to',
        'source_minutes',
        'allocated_minutes',
        'allocation_mode',
        'bucket',
        'leave_conversion_id',
        'salary_post_id',
        'credit_year',
        'credit_month',
        'credit_cutoff',
        'batch_fingerprint',
        'posting_fingerprint',
        'actor_id',
        'status',
        'voided_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'dtr_record_id' => 'integer',
        'source_date' => 'date',
        'source_minutes' => 'integer',
        'allocated_minutes' => 'integer',
        'leave_conversion_id' => 'integer',
        'salary_post_id' => 'integer',
        'credit_year' => 'integer',
        'credit_month' => 'integer',
        'actor_id' => 'integer',
        'voided_at' => 'datetime',
    ];
}
