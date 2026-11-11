<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RedirectController extends Controller
{
    public function index(Request $request)
    {
        $query = Redirect::query();

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($q) use ($search) {
                $q->where('from_path', 'like', "%{$search}%")
                    ->orWhere('to_path', 'like', "%{$search}%");
            });
        }

        $redirects = $query->latest('id')->paginate(25)->withQueryString();

        return view('admin.redirects.index', compact('redirects'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $redirect = Redirect::query()->create($data);
        AuditLogger::log('redirect.created', 'Created redirect /'.$redirect->from_path.' → /'.ltrim($redirect->to_path, '/'), $redirect);

        return back()->with('status', 'Redirect created.');
    }

    public function update(Request $request, Redirect $redirect)
    {
        $redirect->update($this->validated($request, $redirect));
        AuditLogger::log('redirect.updated', 'Updated redirect /'.$redirect->from_path, $redirect);

        return back()->with('status', 'Redirect saved.');
    }

    public function destroy(Redirect $redirect)
    {
        $from = $redirect->from_path;
        $redirect->delete();
        AuditLogger::log('redirect.deleted', 'Deleted redirect /'.$from);

        return back()->with('status', 'Redirect deleted.');
    }

    protected function validated(Request $request, ?Redirect $redirect = null): array
    {
        $data = $request->validate([
            'from_path' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9\-\/]*$/', Rule::unique('redirects', 'from_path')->ignore($redirect?->id)],
            'to_path' => ['required', 'string', 'max:255'],
            'status_code' => ['required', Rule::in([301, 302, 307, 308])],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $data['from_path'] = trim($data['from_path'], '/');
        $data['to_path'] = str_starts_with($data['to_path'], 'http') ? $data['to_path'] : trim($data['to_path'], '/');
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
