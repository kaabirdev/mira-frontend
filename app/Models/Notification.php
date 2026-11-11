<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Notification extends Model
{
    protected $fillable = [
        'project_id', 'uuid', 'title', 'body', 'url', 'icon', 'image', 'status', 'target_type',
        'target_value', 'audience', 'platforms', 'total', 'accepted', 'failed', 'pending',
        'idempotency_key', 'scheduled_at', 'started_at', 'completed_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'platforms' => 'array',
            'total' => 'integer',
            'accepted' => 'integer',
            'failed' => 'integer',
            'pending' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $notification) {
            $notification->uuid ??= 'ntf_'.Str::upper(Str::random(12));
        });
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function deliveries()
    {
        return $this->hasMany(Delivery::class);
    }

    public function scopeLatestFirst($query)
    {
        return $query->orderByDesc('created_at');
    }
}
