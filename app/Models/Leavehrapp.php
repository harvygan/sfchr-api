<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\LeaveFile;

class Leavehrapp extends Model
{
    protected $table = 'leavehrapp';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'leavefile',
        'rem',
        'slapp',
        'vlapp',
    ];

    protected $casts = [
        'id' => 'integer',
        'leavefile' => 'integer',
        'slapp' => 'float',
        'vlapp' => 'float',
        'silapp' => 'float',
    ];

    public function leaveFile()
    {
        return $this->belongsTo(LeaveFile::class, 'leavefile', 'id');
    }

}
