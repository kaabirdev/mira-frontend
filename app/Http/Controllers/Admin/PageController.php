<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Redirect;
use App\Support\AuditLogger;
use App\Support\PageRepository;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PageController extends Controller
{
    public function index(Request $request)
    {
        $query = Page::query();

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('path', 'like', "%{$search}%")
                    ->orWhere('key', 'like', "%{$search}%");
            });
        }

        if ($request->query('status') === 'published') {
            $query->where('is_published', true);
        } elseif ($request->query('status') === 'draft') {
            $query->where('is_published', false);
        }

        $pages = $query->orderBy('sort')->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.pages.index', compact('pages'));
    }

    public function create()
    {
        return view('admin.pages.form', [
            'page' => new Page([
                'template' => 'default',
                'robots' => 'index,follow',
                'twitter_card' => 'summary_large_image',
                'is_published' => true,
                'in_sitemap' => true,
                'sort' => (int) Page::query()->max('sort') + 1,
            ]),
            'templates' => $this->templates(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['path'] = $this->normalizePath($data['path'] ?? null);

        if (! empty($data['is_home'])) {
            Page::query()->where('is_home', true)->update(['is_home' => false]);
            $data['path'] = '';
        }

        $this->guardPath($data['path'], (bool) $data['is_home']);

        $data['updated_by'] = $request->user('admin')?->id;

        $page = Page::query()->create($data);
        PageRepository::flush();
        AuditLogger::log('page.created', 'Created page "'.$page->name.'" at /'.ltrim($page->path, '/'), $page);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Page created.');
    }

    public function edit(Page $page)
    {
        return view('admin.pages.form', [
            'page' => $page,
            'templates' => $this->templates(),
        ]);
    }

    public function update(Request $request, Page $page)
    {
        $data = $this->validated($request, $page);
        $oldPath = $page->path;

        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['path'] = $this->normalizePath($data['path'] ?? null);

        if (! empty($data['is_home'])) {
            Page::query()->where('id', '!=', $page->id)->where('is_home', true)->update(['is_home' => false]);
            $data['path'] = '';
        } elseif ($page->is_home) {
            $data['is_home'] = false;
        }

        $this->guardPath($data['path'], (bool) $data['is_home'], $page);

        $data['updated_by'] = $request->user('admin')?->id;
        $page->update($data);
        PageRepository::flush($page);

        if ($oldPath !== $page->path && $oldPath !== '') {
            Redirect::query()->updateOrCreate(
                ['from_path' => $oldPath],
                [
                    'to_path' => $page->path,
                    'status_code' => 301,
                    'is_active' => true,
                    'note' => 'Automatically created when the page handle changed.',
                ]
            );
        }

        AuditLogger::log('page.updated', 'Updated page "'.$page->name.'" at /'.ltrim($page->path, '/'), $page, [
            'old_path' => $oldPath,
            'new_path' => $page->path,
        ]);

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Page saved.');
    }

    public function destroy(Page $page)
    {
        abort_if($page->is_home || $page->is_system, 422, 'Home and system pages cannot be deleted.');

        $name = $page->name;
        $page->delete();
        PageRepository::flush();
        AuditLogger::log('page.deleted', 'Deleted page "'.$name.'"');

        return redirect()->route('admin.pages.index')->with('status', 'Page deleted.');
    }

    public function toggle(Page $page)
    {
        $page->update(['is_published' => ! $page->is_published]);
        PageRepository::flush($page);
        AuditLogger::log('page.visibility', ($page->is_published ? 'Published' : 'Unpublished').' page "'.$page->name.'"', $page);

        return back()->with('status', $page->is_published ? 'Page published.' : 'Page unpublished.');
    }

    public function preview(Page $page)
    {
        $view = 'site.'.$page->template;
        if (! view()->exists($view)) {
            $view = 'site.default';
        }

        $plans = \App\Models\Plan::query()
            ->where('is_active', true)
            ->where($page->template === 'pricing' ? 'show_on_pricing' : 'show_on_landing', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return response()->view($view, [
            'page' => $page,
            'seo' => Seo::for($page),
            'plans' => $plans,
            'preview' => true,
        ]);
    }

    protected function validated(Request $request, ?Page $page = null): array
    {
        $data = $request->validate([
            'key' => ['required', 'alpha_dash', 'max:60', Rule::unique('pages', 'key')->ignore($page?->id)],
            'name' => ['required', 'string', 'max:120'],
            'path' => ['nullable', 'string', 'max:200', 'regex:/^[a-zA-Z0-9\-\/]*$/'],
            'template' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'content' => ['nullable', 'string'],
            'is_published' => ['nullable', 'boolean'],
            'is_home' => ['nullable', 'boolean'],
            'in_sitemap' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'seo_description' => ['nullable', 'string', 'max:320'],
            'seo_keywords' => ['nullable', 'string', 'max:255'],
            'focus_keyword' => ['nullable', 'string', 'max:120'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'robots' => ['required', Rule::in(['index,follow', 'noindex,follow', 'index,nofollow', 'noindex,nofollow'])],
            'og_title' => ['nullable', 'string', 'max:200'],
            'og_description' => ['nullable', 'string', 'max:320'],
            'og_image' => ['nullable', 'string', 'max:255'],
            'twitter_card' => ['required', Rule::in(['summary', 'summary_large_image'])],
            'schema_json' => ['nullable', 'string'],
        ]);

        if (! empty($data['schema_json'])) {
            json_decode($data['schema_json'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'schema_json' => 'Structured data must be valid JSON.',
                ]);
            }
        }

        $data['is_published'] = $request->boolean('is_published');
        $data['is_home'] = $request->boolean('is_home');
        $data['in_sitemap'] = $request->boolean('in_sitemap');

        return $data;
    }

    protected function normalizePath(?string $path): string
    {
        $path = trim((string) $path, '/');

        return $path === '' ? '' : strtolower($path);
    }

    /**
     * Pages must have a unique handle; only the home page may sit at the root.
     */
    protected function guardPath(string $path, bool $isHome, ?Page $page = null): void
    {
        if (! $isHome && $path === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'path' => 'Give this page a handle, for example "pricing".',
            ]);
        }

        $taken = Page::query()
            ->where('path', $path)
            ->when($page, fn ($query) => $query->where('id', '!=', $page->id))
            ->exists();

        if ($taken) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'path' => 'Another page already uses that handle.',
            ]);
        }
    }

    protected function templates(): array
    {
        return [
            'home' => 'Home / marketing landing',
            'default' => 'Standard content page',
            'pricing' => 'Pricing plans (managed in Billing -> Plans)',
            'docs' => 'Documentation',
            'status' => 'System status',
        ];
    }
}
