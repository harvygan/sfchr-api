<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CompanyLoanRequestHistory extends Model
{
    public $timestamps = false;

    protected $table = 'company_loan_request_histories';

    protected $fillable = [
        'company_loan_request_id', 'employee_id', 'action', 'description',
        'old_values', 'new_values', 'actor_user_id', 'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function actorUser()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
