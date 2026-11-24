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

if (! function_exists('mira_root_path')) {
    /**
     * URL path the application is mounted on ("" at a domain root, "/mira" in
     * a subdirectory). Used for links that must survive both deployments.
     */
    function mira_root_path(): string
    {
        // The front controllers load bootstrap/installer.php, which derives the
        // mount path from the real request. That stays correct even when
        // APP_URL omits the subdirectory (for example APP_URL=http://127.0.0.1
        // while Mira is served from /mira). Tests and CLI fall back to APP_URL.
        if (function_exists('mira_base_path')) {
            return mira_base_path();
        }

        $path = parse_url(url('/'), PHP_URL_PATH);

        return is_string($path) ? rtrim($path, '/') : '';
    }
}

if (! function_exists('mira_url')) {
    /**
     * Root-relative URL that includes the application's base path.
     */
    function mira_url(string $path = '/'): string
    {
        $base = mira_root_path();

        return $base.'/'.ltrim($path, '/');
    }
}

if (! function_exists('mira_content_urls')) {
    /**
     * Prefix root-relative links inside CMS HTML with the application base
     * path so editable content works when Mira is installed in a subfolder.
     */
    function mira_content_urls(?string $html): string
    {
        $html = (string) $html;
        $base = mira_root_path();

        if ($base === '') {
            return $html;
        }

        $segment = preg_quote(ltrim($base, '/'), '~');
        $pattern = '~\b(href|src|action|poster)=(["\'])/(?!/|'.$segment.'(?:/|["\']))~i';

        return preg_replace($pattern, '$1=$2'.$base.'/', $html) ?? $html;
    }
}

if (! function_exists('page_url')) {
    function page_url(string $key, bool $absolute = false): string
    {
        $path = page_path($key);

        return $absolute ? url($path) : mira_url($path);
    }
}

if (! function_exists('mira_asset')) {
    function mira_asset(string $path): string
    {
        $relative = 'assets/'.ltrim($path, '/');

        // In a subdirectory keep assets root-relative so they load on whatever
        // host the browser used, even when APP_URL names a different host or
        // omits the mount path.
        if (mira_root_path() !== '') {
            return mira_url($relative);
        }

        return asset($relative);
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
