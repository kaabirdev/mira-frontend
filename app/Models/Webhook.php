<?php

namespace App\Models;

use App\Models\Concerns\ResolvesPrefixedRouteKey;
use Illuminate\Database\Eloquent\Model;

class Webhook extends Model
{
    use ResolvesPrefixedRouteKey;

    protected $fillable = [
        'project_id', 'url', 'description', 'environment', 'secret', 'events',
        'is_active', 'last_response_code', 'last_triggered_at',
    ];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'events' => 'array',
            'is_active' => 'boolean',
            'last_response_code' => 'integer',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function deliveries()
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function successRate(): float
    {
        $total = $this->deliveries()->count();
        if ($total === 0) {
            return 100.0;
        }

        $ok = $this->deliveries()->whereBetween('response_code', [200, 299])->count();

        return round(($ok / $total) * 100, 1);
    }
}
