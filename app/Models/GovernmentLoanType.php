<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GovernmentLoanType extends Model
{
    protected $fillable = ['government_loan_agency_id', 'code', 'name', 'description', 'active', 'display_order'];
    protected $casts = ['government_loan_agency_id' => 'integer', 'active' => 'boolean', 'display_order' => 'integer'];

    public function agency() { return $this->belongsTo(GovernmentLoanAgency::class, 'government_loan_agency_id'); }
    public function loans() { return $this->hasMany(GovernmentLoan::class); }
}
