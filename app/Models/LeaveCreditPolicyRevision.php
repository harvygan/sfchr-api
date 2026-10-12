<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveCreditPolicyRevision extends Model
{
    protected $table = 'leave_credit_policy_revisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'policy_id' => 'integer',
            'credit_year' => 'integer',
            'revision_no' => 'integer',
            'payload' => 'array',
            'created_by' => 'integer',
        ];
    }
}
