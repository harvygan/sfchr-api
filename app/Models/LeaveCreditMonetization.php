<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class LeaveCreditMonetization extends Model
{
    protected $table = 'leave_credit_monetizations';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Leave-credit monetization events are immutable.');
        });
        static::deleting(static function (): void {
            throw new LogicException('Leave-credit monetization events cannot be deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'employee_id' => 'integer',
            'snapshot_id' => 'integer',
            'policy_id' => 'integer',
            'credit_year' => 'integer',
            'cutoff_date' => 'date:Y-m-d',
            'available_units' => 'decimal:3',
            'monetized_units' => 'decimal:3',
            'daily_salary' => 'decimal:2',
            'monetized_value' => 'decimal:2',
            'classification' => 'integer',
            'is_taxable' => 'boolean',
            'is_contribution_bearing' => 'boolean',
            'payroll_month' => 'integer',
            'payroll_year' => 'integer',
            'payroll_cutoff' => 'integer',
            'reversal_of_id' => 'integer',
            'actor_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
