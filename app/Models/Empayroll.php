<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Empayroll extends Model
{
    protected $table = 'empayroll';
    protected $fillable = [
        'emid',
        'bdid',
        'paymon',
        'payyr',
        'paytype',
        'roltype',
        'payeeamt',
        'payeramt',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'emid', 'id');
    }

}
