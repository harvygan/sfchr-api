<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeRetentionSetting extends Model
{
    public const TYPE_FIXED_AMOUNT = 'fixed_amount';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'employee_retention_settings';

    protected $fillable = [
        'employee_id',
        'retention_request_id',
        'deduction_amount',
        'deduction_frequency',
        'deduction_start_date',
        'deduction_type',
        'status',
        'started_at',
        'ended_at',
        'stopped_at',
        'stopped_by',
        'stop_request_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'id' => 'integer',
        'employee_id' => 'integer',
        'retention_request_id' => 'integer',
        'deduction_amount' => 'float',
        'deduction_start_date' => 'date',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'stopped_at' => 'datetime',
        'stopped_by' => 'integer',
        'stop_request_id' => 'integer',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function retentionRequest()
    {
        return $this->belongsTo(EmployeeRetentionRequest::class, 'retention_request_id', 'id');
    }

    public function createdBy()
    {
        return $this->belongsTo(UserModel::class, 'created_by', 'id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(UserModel::class, 'updated_by', 'id');
    }

    public function stopRequest()
    {
        return $this->hasOne(EmployeeRetentionStopRequest::class, 'retention_setting_id', 'id')->latestOfMany();
    }

    public function transactions()
    {
        return $this->hasMany(EmployeeRetentionTransaction::class, 'retention_setting_id', 'id');
    }
}
