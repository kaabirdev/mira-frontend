<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index()
    {
        $admins = Admin::query()->withCount('auditLogs')->orderBy('name')->get();

        return view('admin.admins.index', compact('admins'));
    }

    public function create()
    {
        return view('admin.admins.form', ['admin' => new Admin(['role' => 'admin', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:admins,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => ['required', Rule::in(['super', 'admin'])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $admin = Admin::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'is_active' => $request->boolean('is_active'),
        ]);

        AuditLogger::log('admin.created', 'Created admin "'.$admin->email.'"', $admin);

        return redirect()->route('admin.admins.index')->with('status', 'Admin created.');
    }

    public function edit(Admin $admin)
    {
        return view('admin.admins.form', compact('admin'));
    }

    public function update(Request $request, Admin $admin)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('admins', 'email')->ignore($admin->id)],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
            'role' => ['required', Rule::in(['super', 'admin'])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($admin->id === auth('admin')->id() && empty($data['is_active'])) {
            return back()->withErrors(['is_active' => 'You cannot deactivate your own account.']);
        }

        if ($admin->isSuperAdmin() && $data['role'] !== 'super' && Admin::query()->where('role', 'super')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one super admin is required.']);
        }

        $admin->fill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'is_active' => $request->boolean('is_active'),
        ]);

        if (! empty($data['password'])) {
            $admin->password = Hash::make($data['password']);
        }

        $admin->save();
        AuditLogger::log('admin.updated', 'Updated admin "'.$admin->email.'"', $admin);

        return redirect()->route('admin.admins.index')->with('status', 'Admin saved.');
    }

    public function destroy(Admin $admin)
    {
        if ($admin->id === auth('admin')->id()) {
            return back()->withErrors(['admin' => 'You cannot delete your own account.']);
        }

        if ($admin->isSuperAdmin() && Admin::query()->where('role', 'super')->count() <= 1) {
            return back()->withErrors(['admin' => 'At least one super admin is required.']);
        }

        $email = $admin->email;
        $admin->delete();
        AuditLogger::log('admin.deleted', 'Deleted admin "'.$email.'"');

        return redirect()->route('admin.admins.index')->with('status', 'Admin deleted.');
    }
}
