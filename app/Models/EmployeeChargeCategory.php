<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class EmployeeChargeCategory extends Model
{
    protected $table = 'employee_charge_categories';

    protected $fillable = ['code', 'label', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function authorizationRequests()
    {
        return $this->hasMany(EmployeeChargeAuthorizationRequest::class, 'category', 'code');
    }
}
