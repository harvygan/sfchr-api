<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GovernmentLoanAttachment extends Model
{
    public const CATEGORIES = ['employee_application', 'agency_approval', 'amortization_schedule', 'other'];
    protected $fillable = ['government_loan_id', 'category', 'storage_path', 'original_filename', 'mime_type', 'size_bytes', 'checksum_sha256', 'uploaded_by_user_id'];
    protected $casts = ['government_loan_id' => 'integer', 'size_bytes' => 'integer', 'uploaded_by_user_id' => 'integer'];
    public function loan() { return $this->belongsTo(GovernmentLoan::class, 'government_loan_id'); }
}
