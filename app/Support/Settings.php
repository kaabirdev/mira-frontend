<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Settings
{
    protected static ?array $loaded = null;

    public static function all(): array
    {
        if (static::$loaded !== null) {
            return static::$loaded;
        }

        if (! Schema::hasTable('settings')) {
            return static::$loaded = [];
        }

        return static::$loaded = Cache::remember('mira.settings.all', 300, function () {
            return Setting::query()->pluck('value', 'key')->all();
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::all()[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = static::get($key);

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = static::get($key);

        return $value === null ? $default : (int) $value;
    }

    public static function set(string $key, mixed $value): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $setting->value = is_array($value) ? json_encode($value) : (string) $value;
        if (! $setting->exists) {
            $setting->group = 'general';
            $setting->type = is_array($value) ? 'json' : 'text';
            $setting->label = str($key)->replace(['.', '_'], ' ')->title()->toString();
        }
        $setting->save();
        static::flush();
    }

    public static function flush(): void
    {
        static::$loaded = null;
        Cache::forget('mira.settings.all');
    }
}
