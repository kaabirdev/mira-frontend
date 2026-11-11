<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\Subscriber;
use App\Support\Settings;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $pages = Page::query()->orderBy('sort')->get();
        $seoIssues = $pages->filter(fn (Page $p) => ! $p->seo_title || ! $p->seo_description)->count();
        $score = $pages->count() ? (int) round((($pages->count() - $seoIssues) / $pages->count()) * 100) : 100;

        $stats = [
            'pages' => $pages->count(),
            'published' => $pages->where('is_published', true)->count(),
            'drafts' => $pages->where('is_published', false)->count(),
            'redirects' => Redirect::query()->count(),
            'admins' => Admin::query()->count(),
            'subscribers' => Subscriber::query()->count(),
            'projects' => Project::query()->count(),
            'seo_score' => $score,
        ];

        $recent = AuditLog::query()->with('admin')->latest('id')->limit(10)->get();
        $recentPages = $pages->sortByDesc('updated_at')->take(6);
        $missingSeo = $pages->filter(fn (Page $p) => ! $p->seo_title || ! $p->seo_description)->take(5);

        return view('admin.dashboard', compact('stats', 'recent', 'recentPages', 'missingSeo'));
    }
}
