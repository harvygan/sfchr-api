<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BenefitAdvancePrintSetting extends Model
{
    protected $fillable = [
        'paper_size',
        'auto_print',
        'footer_notes',
        'certified_correct_label',
        'certified_correct_name',
        'certified_correct_title',
        'funds_available_label',
        'funds_available_name',
        'funds_available_title',
        'approved_label',
        'approved_name',
        'approved_title',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'auto_print' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];
}
