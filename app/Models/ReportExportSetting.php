<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReportExportSetting extends Model
{
    protected $fillable = [
        'report_key', 'scope_key', 'branch_id', 'settings', 'logo_path',
        'created_by', 'updated_by',
    ];

    protected $casts = [
        'branch_id' => 'integer',
        'settings' => 'array',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];
}
