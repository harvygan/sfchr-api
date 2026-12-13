<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class LeaveTypeRevision extends Model
{
    protected $table = 'leave_type_revisions';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['rules' => 'array', 'revision' => 'integer'];
}
