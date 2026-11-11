<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\AuditLogger;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $query = Project::query()->with('user')->withCount(['subscribers', 'notifications', 'apiKeys']);

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        $projects = $query->latest('id')->paginate(25)->withQueryString();

        return view('admin.projects.index', compact('projects'));
    }

    public function toggle(Project $project)
    {
        $project->update(['is_active' => ! $project->is_active]);
        AuditLogger::log('project.toggled', ($project->is_active ? 'Enabled' : 'Disabled').' project "'.$project->name.'"', $project);

        return back()->with('status', 'Project updated.');
    }
}
