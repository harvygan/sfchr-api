<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayslipPrintSetting extends Model
{
    protected $fillable = [
        'company_name',
        'company_address',
        'copy_label',
        'support_email',
        'show_logo',
        'logo_path',
        'prepared_by_name',
        'prepared_by_position',
        'approved_by_name',
        'approved_by_position',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'show_logo' => 'boolean',
    ];
}
