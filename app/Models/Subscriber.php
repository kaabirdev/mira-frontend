<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    protected $fillable = [
        'project_id', 'external_id', 'platform', 'device', 'provider', 'email', 'country', 'locale',
        'endpoint', 'status', 'tags', 'source', 'notifications_count', 'subscribed_at', 'last_seen_at', 'unsubscribed_at',
    ];

    protected $hidden = ['endpoint'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'notifications_count' => 'integer',
            'subscribed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class);
    }
}
