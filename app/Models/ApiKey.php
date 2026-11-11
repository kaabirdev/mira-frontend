<?php

namespace App\Models;

use App\Models\Concerns\ResolvesPrefixedRouteKey;
use Illuminate\Database\Eloquent\Model;

class ApiKey extends Model
{
    use ResolvesPrefixedRouteKey;

    protected $fillable = [
        'project_id', 'name', 'type', 'environment', 'key_prefix', 'key_hash', 'scopes',
        'last_used_at', 'expires_at', 'revoked_at', 'created_by',
    ];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function hasScope(string $scope): bool
    {
        return in_array('*', $this->scopes ?? [], true) || in_array($scope, $this->scopes ?? [], true);
    }
}
