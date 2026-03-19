<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $table = 'holiday';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'ddate',
        'typehol',
        'branchhol',
        'title',
    ];

    protected $casts = [
        'id' => 'integer',
        'typehol' => 'integer',
        'branchhol' => 'integer',
        'ddate' => 'date:Y-m-d',
    ];

    public function branch()
    {
        return $this->belongsTo(ComBranch::class, 'branchhol', 'id');
    }

    public function getTypeLabelAttribute(): string
    {
        return (int) $this->typehol === 0 ? 'National' : 'Local';
    }

    public function getBranchLabelAttribute(): string
    {
        if ((int) $this->branchhol === 0) {
            return 'All';
        }

        return $this->branch?->name ?? 'Unknown';
    }
}