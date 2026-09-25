<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class RetentionPrintSetting extends Model
{
    protected $table = 'retention_print_settings';

    protected $fillable = [
        'company_name',
        'company_address',
        'company_contact',
        'company_email',
        'default_noted_by',
        'employee_signature_label',
        'noted_by_signature_label',
        'atd_employee_label',
        'atd_employee_signature_label',
        'atd_noted_by_label',
        'atd_noted_by_signature_label',
        'rrf_employee_label',
        'rrf_employee_signature_label',
        'rrf_approved_by_label',
        'rrf_approved_by_signature_label',
        'rrf_noted_by_label',
        'rrf_noted_by_name',
        'rrf_noted_by_signature_label',
        'show_logo',
        'auto_print',
        'show_signature_lines',
        'footer_notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'id' => 'integer',
        'show_logo' => 'boolean',
        'auto_print' => 'boolean',
        'show_signature_lines' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function createdBy()
    {
        return $this->belongsTo(UserModel::class, 'created_by', 'id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(UserModel::class, 'updated_by', 'id');
    }
}
