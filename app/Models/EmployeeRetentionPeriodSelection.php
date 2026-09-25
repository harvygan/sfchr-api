<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EmployeeRetentionPeriodSelection extends Model
{
    protected $table = 'employee_retention_period_selections';

    protected $fillable = [
        'employee_retention_request_id',
        'employee_retention_setting_id',
        'payroll_coverage_type',
        'payroll_period',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_retention_request_id' => 'integer',
        'employee_retention_setting_id' => 'integer',
        'payroll_period' => 'integer',
    ];

    public function request()
    {
        return $this->belongsTo(EmployeeRetentionRequest::class, 'employee_retention_request_id');
    }

    public function setting()
    {
        return $this->belongsTo(EmployeeRetentionSetting::class, 'employee_retention_setting_id');
    }
}
