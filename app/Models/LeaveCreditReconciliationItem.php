<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveCreditReconciliationItem extends Model
{
    protected $table = 'leave_credit_reconciliation_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'reconciliation_run_id' => 'integer',
            'actual_units' => 'decimal:3',
            'old_funded_units' => 'decimal:3',
            'new_funded_units' => 'decimal:3',
            'old_unfunded_units' => 'decimal:3',
            'new_unfunded_units' => 'decimal:3',
            'old_allocations' => 'array',
            'new_allocations' => 'array',
            'metadata' => 'array',
            'effective_date' => 'date:Y-m-d',
            'event_timestamp' => 'datetime',
        ];
    }
}
