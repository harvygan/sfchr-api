<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveApprovalWorkflow extends Model
{
    protected $table = 'leave_approval_workflows';
    protected $guarded = ['id'];
    protected $casts = ['version' => 'integer'];

    public function actions() { return $this->hasMany(LeaveApprovalAction::class, 'workflow_id'); }
}
