<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Plan;
use App\Models\Redirect;
use App\Support\PageRepository;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class SiteController extends Controller
{
    public function show(Request $request)
    {
        $path = trim($request->path(), '/');

        if ($path !== '' && Schema::hasTable('redirects') && ($redirect = Redirect::findFor($path))) {
            $redirect->increment('hits');
            $redirect->forceFill(['last_hit_at' => now()])->save();

            $target = str_starts_with($redirect->to_path, 'http') ? $redirect->to_path : '/'.ltrim($redirect->to_path, '/');

            return redirect()->to($target, $redirect->status_code);
        }

        $page = PageRepository::find($path);

        if (! $page || ! $page->is_published) {
            if ($path === '') {
                return response()->view('site.home', [
                    'page' => null,
                    'seo' => Seo::for(null),
                    'plans' => $this->plansFor('home'),
                ]);
            }

            abort(404);
        }

        $view = 'site.'.$page->template;
        if (! view()->exists($view)) {
            $view = 'site.default';
        }

        return response()->view($view, [
            'page' => $page,
            'seo' => Seo::for($page),
            'plans' => $this->plansFor($page->template),
        ]);
    }

    protected function plansFor(string $template)
    {
        $query = Plan::query()->where('is_active', true);

        if ($template === 'pricing') {
            return $query->where('show_on_pricing', true)->orderBy('sort')->orderBy('id')->get();
        }

        if ($template === 'home') {
            return $query->where('show_on_landing', true)->orderBy('sort')->orderBy('id')->get();
        }

        return collect();
    }

    public function sitemap()
    {
        $pages = PageRepository::allPublished()
            ->filter(fn (Page $page) => $page->is_indexable)
            ->values();

        return response()
            ->view('site.sitemap', [
                'pages' => $pages,
                'base' => $this->canonicalBase(),
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots()
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /app',
            'Disallow: /admin',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /v1',
        ];

        if ((string) mira_setting('seo.robots_extra')) {
            $lines[] = (string) mira_setting('seo.robots_extra');
        }

        $lines[] = '';
        $lines[] = 'Sitemap: '.$this->canonicalBase().'/sitemap.xml';

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Search engines should always receive public URLs, never the admin host.
     */
    protected function canonicalBase(): string
    {
        return rtrim((string) config('app.url'), '/');
    }
}
