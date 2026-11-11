<?php

namespace App\Support;

use App\Models\Page;

class Seo
{
    public static function for(?Page $page = null, ?string $overrideTitle = null): array
    {
        $siteName = (string) mira_setting('site.name', config('mira.brand.name', 'Mira'));
        $tagline = (string) mira_setting('site.tagline', config('mira.brand.tagline', ''));
        $defaultDescription = (string) mira_setting('seo.default_description', 'Push notification infrastructure for web, Android and iOS.');
        $suffix = (string) mira_setting('seo.title_suffix', ' · '.$siteName);

        $pageTitle = $page?->meta_title ?: $overrideTitle ?: $siteName;
        $title = $pageTitle.$suffix;

        $description = $page?->meta_description ?: $defaultDescription;
        $canonical = $page?->canonical_url ?: url($page?->route_path ?? request()->getRequestUri());
        $robots = $page?->robots ?: 'index,follow';
        $ogImage = $page?->og_image ?: mira_setting('seo.og_image');

        $schema = null;
        if ($page?->schema_json) {
            $schema = json_decode($page->schema_json, true);
        }

        if (! is_array($schema)) {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => $page?->meta_title ?: $pageTitle,
                'description' => $description,
                'url' => $canonical,
            ];
        }

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $robots,
            'og_title' => $page?->og_title ?: $pageTitle,
            'og_description' => $page?->og_description ?: $description,
            'og_image' => $ogImage,
            'og_type' => $page?->is_home ? 'website' : 'website',
            'twitter_card' => $page?->twitter_card ?: 'summary_large_image',
            'twitter_site' => mira_setting('seo.twitter_handle'),
            'site_name' => $siteName,
            'schema' => $schema,
            'verification' => [
                'google' => mira_setting('seo.google_verification'),
                'bing' => mira_setting('seo.bing_verification'),
            ],
            'analytics' => [
                'ga4' => mira_setting('integrations.ga4'),
                'gtm' => mira_setting('integrations.gtm'),
            ],
        ];
    }

    public static function organizationSchema(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => mira_setting('site.company', config('mira.brand.company', 'LazyTown')),
            'url' => url('/'),
            'logo' => mira_setting('seo.og_image', asset('assets/favicon.svg')),
            'sameAs' => array_values(array_filter([
                mira_setting('social.twitter'),
                mira_setting('social.github'),
                mira_setting('social.linkedin'),
            ])),
        ];
    }

    public static function websiteSchema(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => mira_setting('site.name', config('mira.brand.name', 'Mira')),
            'url' => url('/'),
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => url('/search?q={search_term_string}'),
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }
}
