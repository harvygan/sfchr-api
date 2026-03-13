<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\LeaveFile;

class Leavesuperapp extends Model
{
    protected $table = 'leavesuperapp';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'leavefile',
        'rem',
    ];

    protected $casts = [
        'id' => 'integer',
        'leavefile' => 'integer',
    ];

    public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile', 'id');
    }
}