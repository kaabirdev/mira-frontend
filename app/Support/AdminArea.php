<?php

namespace App\Support;

/**
 * Helpers for the two supported admin panel layouts.
 *
 * A dedicated ADMIN_HOST serves the panel on its own subdomain. When
 * ADMIN_HOST is empty (or equals the public host) the panel is mounted at
 * ADMIN_PATH on the public domain instead.
 */
class AdminArea
{
    public static function host(): string
    {
        return strtolower(trim((string) config('mira.admin_host')));
    }

    public static function appHost(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    public static function path(): string
    {
        $path = trim((string) config('mira.admin_path', 'admin'), '/');

        return $path === '' ? 'admin' : $path;
    }

    public static function isSingleHost(): bool
    {
        $host = self::host();

        return $host === '' || $host === self::appHost();
    }

    /**
     * Whether an absolute URL belongs to the admin panel. Used to keep the
     * shared "intended URL" from sending an administrator to a customer page
     * (or a customer to the admin login) after signing in.
     */
    public static function isAdminUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            return false;
        }

        $host = strtolower((string) $parts['host']);

        if (! self::isSingleHost()) {
            return $host === self::host();
        }

        $appHost = self::appHost();

        if ($appHost !== '' && $host !== $appHost) {
            return false;
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');
        $basePath = trim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        $prefix = '/'.($basePath !== '' ? $basePath.'/' : '').self::path();

        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
}
