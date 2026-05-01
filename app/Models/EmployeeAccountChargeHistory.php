<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeAccountChargeHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'employee_account_charge_histories';

    protected $fillable = [
        'employee_account_charge_id',
        'cash_advance_id',
        'employee_id',
        'action',
        'description',
        'old_values',
        'new_values',
        'actor_user_id',
        'created_at',
    ];

    protected $casts = [
        'employee_account_charge_id' => 'integer',
        'cash_advance_id' => 'integer',
        'employee_id' => 'integer',
        'old_values' => 'array',
        'new_values' => 'array',
        'actor_user_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function accountCharge()
    {
        return $this->belongsTo(EmployeeAccountCharge::class, 'employee_account_charge_id', 'id');
    }

    public function cashAdvance()
    {
        return $this->belongsTo(CashAdvance::class, 'cash_advance_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function actorUser()
    {
        return $this->belongsTo(UserModel::class, 'actor_user_id', 'id');
    }
}
