<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveCreditAuthorityRevision extends Model
{
    protected $table = 'employee_leave_credit_authority_revisions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'employee_id' => 'integer',
            'credit_year' => 'integer',
            'revision_no' => 'integer',
            'policy_id' => 'integer',
            'policy_revision_id' => 'integer',
            'snapshot_id' => 'integer',
            'supersedes_id' => 'integer',
            'vl_entitlement' => 'decimal:3',
            'sl_entitlement' => 'decimal:3',
            'sil_entitlement' => 'decimal:3',
            'payload' => 'array',
            'created_by' => 'integer',
            'is_current' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
