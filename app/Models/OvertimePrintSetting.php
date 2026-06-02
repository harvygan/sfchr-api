<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OvertimePrintSetting extends Model
{
    protected $fillable = [
        'branch_id', 'request_template_type', 'request_copy_count', 'claim_copy_count',
        'company_name', 'company_address', 'company_contact', 'company_email',
        'show_logo', 'auto_print', 'footer_notes', 'created_by', 'updated_by',
    ];

    protected $casts = [
        'show_logo' => 'boolean',
        'auto_print' => 'boolean',
        'request_copy_count' => 'integer',
        'claim_copy_count' => 'integer',
    ];

    public function branch()
    {
        return $this->belongsTo(ComBranch::class);
    }
}
