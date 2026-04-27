<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use App\Models\EmployeeModel;
use App\Models\Sex;
use App\Models\EmployeeStatusModel;

class EmployeeInformationModel extends Model
{
    protected $table = 'eminfo';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $appends = ['photo_url'];

    protected $fillable = [
        'id',
        'zipcode',
        'street',
        'barangay',
        'municipality',
        'province',
        'age',
        'sex',
        'cstatus',
        'bdate',
        'citizenship',
        'contactno',
        'emailadd',
        'spousename',
        'contactpemer',
        'contactnoemer',
        'image',
    ];

    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->image) {
            return null;
        }

        return Storage::disk('public')->url($this->image);
    }

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'id', 'id');
    }

    public function sexDetail()
    {
        return $this->belongsTo(Sex::class, 'sex', 'id');
    }

    public function civilStatus()
    {
        return $this->belongsTo(EmployeeStatusModel::class, 'cstatus', 'id');
    }

}
