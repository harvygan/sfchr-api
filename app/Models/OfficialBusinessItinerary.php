<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfficialBusinessItinerary extends Model
{
    protected $table = 'official_business_itineraries';

    protected $fillable = [
        'official_business_id',
        'travel_date',
        'origin',
        'destination',
        'sequence',
    ];

    protected $casts = [
        'travel_date' => 'date:Y-m-d',
    ];
}
