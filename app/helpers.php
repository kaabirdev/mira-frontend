<?php

use App\Models\Page;
use App\Support\Settings;

if (! function_exists('mira_setting')) {
    /**
     * Read a persisted site setting with an optional default.
     */
    function mira_setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (! function_exists('mira_brand')) {
    function mira_brand(string $key, string $default = ''): string
    {
        return (string) mira_setting('brand.'.$key, config('mira.brand.'.$key, $default));
    }
}

if (! function_exists('page_path')) {
    /**
     * Resolve a CMS page key (or literal path) to its current, admin-editable path.
     */
    function page_path(string $key): string
    {
        static $map = null;

        if ($map === null) {
            $map = [];
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('pages')) {
                    $map = Page::query()->pluck('path', 'key')->all();
                }
            } catch (\Throwable $e) {
                $map = [];
            }
        }

        $fallbacks = [
            'home' => '',
            'index' => '',
            'docs' => 'docs',
            'status' => 'status',
            'features' => 'features',
            'pricing' => 'pricing',
            'about' => 'about',
            'contact' => 'contact',
            'privacy' => 'privacy',
            'terms' => 'terms',
            'security' => 'security',
            'changelog' => 'changelog',
        ];

        $path = array_key_exists($key, $map) ? $map[$key] : ($fallbacks[$key] ?? ltrim($key, '/'));

        return $path === '' ? '/' : '/'.trim($path, '/');
    }
}

if (! function_exists('page_url')) {
    function page_url(string $key, bool $absolute = false): string
    {
        $path = page_path($key);

        if ($path === '/') {
            return $absolute ? url('/') : '/';
        }

        return $absolute ? url($path) : $path;
    }
}

if (! function_exists('mira_asset')) {
    function mira_asset(string $path): string
    {
        return asset('assets/'.ltrim($path, '/'));
    }
}

if (! function_exists('mira_page_urls')) {
    /**
     * Map of CMS page keys to their current public paths for client-side routing.
     *
     * @return array<string, string>
     */
    function mira_page_urls(): array
    {
        $urls = [];
        foreach (['home', 'docs', 'status', 'features', 'pricing', 'about', 'contact', 'privacy', 'terms', 'security', 'changelog'] as $key) {
            $urls[$key] = page_url($key);
        }

        return $urls;
    }
}
