<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = [
        'key', 'name', 'path', 'template', 'title', 'eyebrow', 'excerpt', 'content', 'blocks',
        'is_published', 'is_home', 'is_system', 'in_sitemap', 'sort',
        'seo_title', 'seo_description', 'seo_keywords', 'focus_keyword', 'canonical_url', 'robots',
        'og_title', 'og_description', 'og_image', 'twitter_card', 'schema_json', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'is_published' => 'boolean',
            'is_home' => 'boolean',
            'is_system' => 'boolean',
            'in_sitemap' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function getRoutePathAttribute(): string
    {
        $path = trim($this->path, '/');

        return $path === '' ? '/' : '/'.$path;
    }

    public function getMetaTitleAttribute(): string
    {
        return $this->seo_title ?: $this->title;
    }

    public function getMetaDescriptionAttribute(): ?string
    {
        return $this->seo_description ?: $this->excerpt;
    }

    public function getIsIndexableAttribute(): bool
    {
        return $this->is_published
            && $this->in_sitemap
            && ! str_contains(strtolower($this->robots), 'noindex');
    }

    public static function findByPath(string $path): ?self
    {
        $path = trim($path, '/');

        return static::query()->where('path', $path)->first();
    }
}
