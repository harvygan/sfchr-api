<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class EmployeeIssuedItem extends Model
{
    protected $table = 'employee_issued_items';

    protected $fillable = [
        'employee_id',
        'company_item_id',
        'quantity',
        'date_issued',
        'issued_by',
        'item_condition',
        'remarks',
        'status',
        'date_returned',
        'returned_by',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'company_item_id' => 'integer',
        'quantity' => 'integer',
        'date_issued' => 'date:Y-m-d',
        'issued_by' => 'integer',
        'date_returned' => 'date:Y-m-d',
        'returned_by' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(EmployeeModel::class, 'employee_id', 'id');
    }

    public function item()
    {
        return $this->belongsTo(CompanyItem::class, 'company_item_id', 'id');
    }

    public function issuer()
    {
        return $this->belongsTo(UserModel::class, 'issued_by', 'id');
    }

    public function returnProcessor()
    {
        return $this->belongsTo(UserModel::class, 'returned_by', 'id');
    }
}
