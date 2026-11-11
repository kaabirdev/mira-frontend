<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    protected $fillable = [
        'notification_id', 'subscriber_id', 'platform', 'provider', 'status', 'provider_message_id',
        'error_code', 'error_message', 'attempts', 'accepted_at', 'failed_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'accepted_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function notification()
    {
        return $this->belongsTo(Notification::class);
    }

    public function subscriber()
    {
        return $this->belongsTo(Subscriber::class);
    }
}
