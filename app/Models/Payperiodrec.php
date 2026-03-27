<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\LegacyPayReleaseModel;

class Payperiodrec extends Model
{
    protected $table = 'payperiordrec';
    protected $primaryKey = 'id';
    protected $fillable = [
        'id',
        'title',
    ];

    public function payReleases()
    {
        return $this->hasMany(LegacyPayReleaseModel::class, 'payprd', 'id');
    }
}
