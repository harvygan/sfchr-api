<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyItem extends Model
{
    protected $table = 'company_items';

    protected $fillable = [
        'item_name',
        'category',
        'description',
        'default_value',
        'is_active',
    ];

    protected $casts = [
        'default_value' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function issuedRecords()
    {
        return $this->hasMany(EmployeeIssuedItem::class, 'company_item_id', 'id');
    }
}
