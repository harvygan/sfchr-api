<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class PayrollDeductionArrearResolution extends Model
{
    public const STATUS_APPLIED = 'applied';
    public const STATUS_REVERSED = 'reversed';

    protected $table = 'payroll_deduction_arrear_resolutions';

    protected $fillable = [
        'payroll_deduction_arrear_id',
        'payroll_run_key',
        'amount',
        'status',
        'reversed_at',
    ];

    protected $casts = [
        'payroll_deduction_arrear_id' => 'integer',
        'amount' => 'decimal:2',
        'reversed_at' => 'datetime',
    ];

    public function arrear()
    {
        return $this->belongsTo(PayrollDeductionArrear::class, 'payroll_deduction_arrear_id');
    }
}
