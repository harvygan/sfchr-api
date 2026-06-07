<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class OfficialBusinessPrintSetting extends Model
{
    protected $table = 'official_business_print_settings';

    protected $fillable = [
        'company_name',
        'company_address',
        'company_contact',
        'company_email',
        'default_approved_by',
        'operations_manager_name',
        'operations_manager_signature_label',
        'show_logo',
        'auto_print',
        'footer_notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'id' => 'integer',
        'show_logo' => 'boolean',
        'auto_print' => 'boolean',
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
