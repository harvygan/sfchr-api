<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    protected $table = 'document_sequences';

    protected $fillable = [
        'document_type',
        'year',
        'last_number',
    ];

    protected $casts = [
        'id' => 'integer',
        'year' => 'integer',
        'last_number' => 'integer',
    ];
}
