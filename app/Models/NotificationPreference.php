<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One user's choice for one kind of notification. No row means "both on". */
class NotificationPreference extends Model
{
    protected $fillable = ['event', 'in_app', 'email', 'telegram'];

    protected function casts(): array
    {
        return ['in_app' => 'boolean', 'email' => 'boolean', 'telegram' => 'boolean'];
    }
}
