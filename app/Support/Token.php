<?php

namespace App\Support;

use App\Models\ApiKey;
use App\Models\Project;
use Illuminate\Support\Str;

class Token
{
    /**
     * Create a new API key. Returns [ApiKey $model, string $plainTextSecret].
     */
    public static function issue(Project $project, string $name, string $type, string $environment, array $scopes, ?int $userId = null, ?int $expiresInDays = null): array
    {
        $prefix = $type === 'publishable' ? config('mira.publishable_key_prefix', 'mira_pk_') : config('mira.key_prefix', 'mira_sk_');
        $plain = $prefix.$environment.'_'.Str::random(40);
        $display = substr($plain, 0, 18).'…'.substr($plain, -4);

        $key = ApiKey::query()->create([
            'project_id' => $project->id,
            'name' => $name,
            'type' => $type,
            'environment' => $environment,
            'key_prefix' => $display,
            'key_hash' => hash('sha256', $plain),
            'scopes' => $type === 'publishable' ? ['subscribers:write'] : array_values($scopes),
            'expires_at' => $expiresInDays ? now()->addDays($expiresInDays) : null,
            'created_by' => $userId,
        ]);

        return [$key, $plain];
    }

    public static function findActive(string $plain): ?ApiKey
    {
        $key = ApiKey::query()->where('key_hash', hash('sha256', $plain))->with('project')->first();

        if (! $key || ! $key->isActive() || ! $key->project?->is_active) {
            return null;
        }

        return $key;
    }

    public static function webhookSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }
}
