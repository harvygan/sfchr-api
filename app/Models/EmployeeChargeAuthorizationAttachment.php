<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeChargeAuthorizationAttachment extends Model
{
    protected $table = 'employee_charge_authorization_attachments';

    protected $guarded = ['id'];

    protected $casts = [
        'employee_charge_authorization_request_id' => 'integer',
        'size_bytes' => 'integer',
        'uploaded_by_user_id' => 'integer',
    ];

    public function request()
    {
        return $this->belongsTo(EmployeeChargeAuthorizationRequest::class, 'employee_charge_authorization_request_id');
    }
}
