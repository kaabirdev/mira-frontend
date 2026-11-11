<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\PageRepository;

class SeoController extends Controller
{
    public function index()
    {
        $pages = Page::query()->orderBy('sort')->orderBy('name')->get();

        $audit = $pages->map(function (Page $page) {
            $checks = [];

            $titleLen = mb_strlen((string) $page->seo_title);
            $checks[] = [
                'label' => 'SEO title 30–60 characters',
                'pass' => $titleLen >= 30 && $titleLen <= 60,
                'hint' => $titleLen === 0 ? 'Missing' : $titleLen.' characters',
            ];

            $descLen = mb_strlen((string) $page->seo_description);
            $checks[] = [
                'label' => 'Meta description 70–160 characters',
                'pass' => $descLen >= 70 && $descLen <= 160,
                'hint' => $descLen === 0 ? 'Missing' : $descLen.' characters',
            ];

            $focus = trim((string) $page->focus_keyword);
            $haystack = mb_strtolower($page->seo_title.' '.$page->seo_description.' '.$page->path);
            $checks[] = [
                'label' => 'Focus keyword used',
                'pass' => $focus !== '' && str_contains($haystack, mb_strtolower($focus)),
                'hint' => $focus ?: 'No focus keyword',
            ];

            $checks[] = ['label' => 'Indexable robots directive', 'pass' => ! str_contains(strtolower($page->robots), 'noindex'), 'hint' => $page->robots];
            $checks[] = ['label' => 'Included in sitemap', 'pass' => $page->in_sitemap, 'hint' => $page->in_sitemap ? 'Yes' : 'No'];
            $checks[] = ['label' => 'Social share image', 'pass' => (bool) ($page->og_image ?: mira_setting('seo.og_image')), 'hint' => $page->og_image ? 'Page image' : (mira_setting('seo.og_image') ? 'Site default' : 'Missing')];
            $checks[] = ['label' => 'Canonical URL defined', 'pass' => true, 'hint' => $page->canonical_url ?: 'Auto-generated'];

            $passed = collect($checks)->where('pass', true)->count();
            $score = (int) round(($passed / count($checks)) * 100);

            return [
                'page' => $page,
                'checks' => $checks,
                'score' => $score,
            ];
        });

        $average = $audit->count() ? (int) round($audit->avg('score')) : 100;
        $sitemapUrl = url('/sitemap.xml');
        $robotsUrl = url('/robots.txt');

        return view('admin.seo.index', compact('audit', 'average', 'sitemapUrl', 'robotsUrl'));
    }

    public function rebuild()
    {
        PageRepository::flush();

        return back()->with('status', 'Page cache and sitemap data rebuilt.');
    }
}
