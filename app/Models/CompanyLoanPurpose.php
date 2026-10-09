<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CompanyLoanPurpose extends Model
{
    protected $table = 'company_loan_purposes';

    protected $fillable = [
        'code', 'name', 'is_active', 'is_priority', 'requires_specify',
        'created_by_user_id', 'updated_by_user_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_priority' => 'boolean',
        'requires_specify' => 'boolean',
    ];
}
