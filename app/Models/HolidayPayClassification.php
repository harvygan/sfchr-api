<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HolidayPayClassification extends Model
{
    protected $table = 'holiday_pay_classifications';

    protected $fillable = [
        'code',
        'name',
        'description',
        'default_no_work_pay_mode',
        'default_no_work_pay_percentage',
        'default_rest_day_percentage',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'default_no_work_pay_percentage' => 'decimal:2',
        'default_rest_day_percentage' => 'decimal:2',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
