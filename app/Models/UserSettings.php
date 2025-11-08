<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSettings extends Model
{
    protected $fillable = [
        'user_id',
        'average_cycle_length',
        'average_period_length',
        'notifications_enabled',
        'predictions_enabled',
        'reminder_days_before',
    ];

    protected $casts = [
        'notifications_enabled' => 'boolean',
        'predictions_enabled' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
