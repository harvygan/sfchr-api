<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollComplianceSetting extends Model
{
    protected $fillable = [
        'company_name',
        'register_title',
        'payout_offset_days',
        'prepared_by_name',
        'prepared_by_position',
        'verified_by_name',
        'verified_by_position',
        'approved_by_name',
        'approved_by_position',
        'remarks',
        'show_logo',
        'logo_path',
        'show_account_number',
        'show_tagging',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'payout_offset_days' => 'integer',
        'show_logo' => 'boolean',
        'show_account_number' => 'boolean',
        'show_tagging' => 'boolean',
    ];
}
