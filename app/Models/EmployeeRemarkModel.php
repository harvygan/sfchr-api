<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeRemarkModel extends Model
{
    protected $table = 'emremark';
    public $timestamps = false;

    protected $primaryKey = 'id';

    protected $fillable = [
        'id',
        'title',
    ];

}


