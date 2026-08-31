<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GovernmentLoanAgency extends Model
{
    protected $fillable = ['code', 'name', 'active', 'display_order'];
    protected $casts = ['active' => 'boolean', 'display_order' => 'integer'];

    public function loanTypes() { return $this->hasMany(GovernmentLoanType::class); }
    public function loans() { return $this->hasMany(GovernmentLoan::class); }
}
