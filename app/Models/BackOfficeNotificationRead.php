<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\UserManagement\UserModel;
use Illuminate\Database\Eloquent\Model;

class BackOfficeNotificationRead extends Model
{
    protected $table = 'backoffice_notification_reads';

    protected $fillable = [
        'user_id',
        'notification_key',
        'read_item_keys',
        'read_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'read_item_keys' => 'array',
        'read_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }
}
