<?php

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PageRepository
{
    public static function find(string $path): ?Page
    {
        if (! Schema::hasTable('pages')) {
            return null;
        }

        $path = trim($path, '/');

        return Cache::remember('mira.page.'.($path === '' ? 'home' : $path), config('mira.page_cache_ttl', 300), function () use ($path) {
            return Page::findByPath($path);
        });
    }

    public static function byKey(string $key): ?Page
    {
        if (! Schema::hasTable('pages')) {
            return null;
        }

        return Cache::remember('mira.page.key.'.$key, config('mira.page_cache_ttl', 300), function () use ($key) {
            return Page::query()->where('key', $key)->first();
        });
    }

    public static function home(): ?Page
    {
        if (! Schema::hasTable('pages')) {
            return null;
        }

        return Cache::remember('mira.page.home.record', config('mira.page_cache_ttl', 300), function () {
            return Page::query()->where('is_home', true)->first()
                ?? Page::query()->where('path', '')->first();
        });
    }

    public static function allPublished()
    {
        if (! Schema::hasTable('pages')) {
            return collect();
        }

        return Cache::remember('mira.pages.published', config('mira.page_cache_ttl', 300), function () {
            return Page::query()->published()->orderBy('sort')->orderBy('name')->get();
        });
    }

    public static function flush(?Page $page = null): void
    {
        Cache::forget('mira.pages.published');
        Cache::forget('mira.page.home.record');

        if ($page) {
            Cache::forget('mira.page.'.trim($page->path, '/'));
            Cache::forget('mira.page.key.'.$page->key);
            Cache::forget('mira.page.'.($page->path === '' ? 'home' : trim($page->path, '/')));
        } else {
            Cache::flush();
        }
    }
}
