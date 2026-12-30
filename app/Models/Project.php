<?php

namespace App\Models;

use App\Models\Concerns\ResolvesPrefixedRouteKey;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use ResolvesPrefixedRouteKey;

    protected $fillable = [
        'user_id', 'name', 'slug', 'environment', 'plan', 'plan_id', 'plan_expires_at',
        'subscription_status', 'timezone', 'daily_limit', 'website_url', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'daily_limit' => 'integer',
            'is_active' => 'boolean',
            'plan_expires_at' => 'datetime',
        ];
    }

    public function planModel()
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function subscribers()
    {
        return $this->hasMany(Subscriber::class);
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    public function apiKeys()
    {
        return $this->hasMany(ApiKey::class);
    }

    public function webhooks()
    {
        return $this->hasMany(Webhook::class);
    }

    public function usage()
    {
        return $this->hasMany(UsageDaily::class);
    }

    public function getInitialsAttribute(): string
    {
        return collect(explode(' ', $this->name))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('') ?: 'MP';
    }

    protected $appends = ['initials'];
}
