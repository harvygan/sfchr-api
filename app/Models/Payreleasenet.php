<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\EmployeeModel;

class Payreleasenet extends Model
{
    protected $table = 'payreleasenet';
    protected $primaryKey = 'id';
    public $incrementing = true;
    public $timestamps = false;

    protected $fillable = [
        'id',
        'emid',
        'netsal',
        'lmnth',
        'lyr',
        'lmnthapp',
        'lyrapp',
        'payprd',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

}
