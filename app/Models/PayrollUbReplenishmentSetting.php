<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollUbReplenishmentSetting extends Model
{
    protected $fillable = [
        'company_name',
        'prepared_by_name',
        'prepared_by_position',
        'released_by_name',
        'released_by_position',
        'reviewed_by_name',
        'reviewed_by_position',
        'approved_by_name',
        'approved_by_position',
        'show_hold_salary_row',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'show_hold_salary_row' => 'boolean',
    ];
}
