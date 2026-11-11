<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\DashboardData;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request, string $page = 'overview')
    {
        $activeProjectId = (int) $request->cookie('mira_project');
        $data = DashboardData::for($request->user(), $activeProjectId ?: null);

        abort_unless(view()->exists('dashboard.'.$page), 404);

        return view('dashboard.'.$page, [
            'data' => $data,
            'page' => $page,
        ]);
    }

    public function notification(Request $request, string $id)
    {
        $activeProjectId = (int) $request->cookie('mira_project');
        $data = DashboardData::for($request->user(), $activeProjectId ?: null);

        $exists = \App\Models\Notification::query()
            ->whereIn('project_id', $request->user()->projects()->pluck('id'))
            ->where('uuid', $id)
            ->exists();

        abort_unless($exists, 404);

        return view('dashboard.notification', [
            'data' => $data,
            'page' => 'notification',
            'notificationId' => $id,
        ]);
    }

    public function selectProject(Request $request, Project $project)
    {
        abort_unless($project->user_id === $request->user()->id, 403);

        return redirect()->route('dashboard')->withCookie(cookie('mira_project', (string) $project->id, 60 * 24 * 365));
    }
}
