<?php

namespace App\Models\Concerns;

/**
 * Resolves route model bindings that may arrive with a display prefix
 * (prj_1, key_3, whk_5) while keeping numeric ids working as before.
 */
trait ResolvesPrefixedRouteKey
{
    public function resolveRouteBinding($value, $field = null)
    {
        $value = preg_replace('/^[a-z]{2,8}_/i', '', (string) $value);

        return $this->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
}
