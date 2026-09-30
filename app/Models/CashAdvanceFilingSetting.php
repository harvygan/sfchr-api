<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashAdvanceFilingSetting extends Model
{
    use HasFactory;

    protected $table = 'cash_advance_filing_settings';

    protected $fillable = [
        'scope_type',
        'scope_key',
        'filing_status',
        'approval_gate_status',
        'changed_by_user_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
