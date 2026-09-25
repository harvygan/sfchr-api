<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class LeavePrintSetting extends Model
{
    protected $table = 'leave_print_settings';

    protected $fillable = [
        'company_name',
        'company_address',
        'company_contact',
        'company_email',
        'show_logo',
        'auto_print',
        'approved_by_label',
        'approved_by_signature_label',
        'president_name',
        'president_label',
        'president_signature_label',
        'footer_notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'show_logo' => 'boolean',
        'auto_print' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    protected $hidden = [
        // Legacy columns remain in the table for compatibility but are no longer print settings.
        'approved_by_name',
        'approved_by_position',
        'president_position',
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
