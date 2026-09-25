<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class CashAdvancePrintSetting extends Model
{
    protected $fillable = [
        'company_name',
        'company_address',
        'company_contact',
        'company_email',
        'show_logo',
        'auto_print',
        'footer_notes',
        'verified_by_label',
        'verified_by_signature_label',
        'approved_by_label',
        'approved_by_signature_label',
        'noted_by_name',
        'noted_by_label',
        'noted_by_signature_label',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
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
