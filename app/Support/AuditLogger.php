<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Schema;

class AuditLogger
{
    public static function log(string $action, string $description, mixed $entity = null, array $meta = []): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        $request = request();

        AuditLog::query()->create([
            'admin_id' => auth('admin')->id(),
            'action' => $action,
            'entity_type' => $entity ? get_class($entity) : null,
            'entity_id' => $entity?->getKey(),
            'description' => $description,
            'ip_address' => $request?->ip(),
            'user_agent' => substr((string) $request?->userAgent(), 0, 1000),
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }
}
