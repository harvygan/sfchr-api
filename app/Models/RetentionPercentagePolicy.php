<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class RetentionPercentagePolicy extends Model
{
    public const SCOPE_FALLBACK = 'fallback';
    public const SCOPE_BRANCH_DEPARTMENT = 'branch_department';

    protected $table = 'retention_percentage_policies';

    protected $fillable = [
        'scope_type',
        'scope_key',
        'branch_id',
        'department_id',
        'minimum_percentage',
        'enabled',
    ];

    protected $casts = [
        'id' => 'integer',
        'branch_id' => 'integer',
        'department_id' => 'integer',
        'minimum_percentage' => 'float',
        'enabled' => 'boolean',
    ];
}
