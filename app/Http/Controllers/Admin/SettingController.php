<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\AuditLogger;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public function index(Request $request)
    {
        $groups = Setting::query()->orderBy('sort')->get()->groupBy('group');
        $active = (string) $request->query('group', $groups->keys()->first() ?: 'general');
        $settings = $groups->get($active, collect());

        return view('admin.settings.index', [
            'groups' => $groups,
            'active' => $active,
            'settings' => $settings,
        ]);
    }

    public function update(Request $request)
    {
        $group = (string) $request->input('__group', 'general');
        $settings = Setting::query()->where('group', $group)->get();
        $values = $request->input('settings', []);

        foreach ($settings as $setting) {
            if ($setting->type === 'boolean') {
                $value = isset($values[$setting->key]) ? '1' : '0';
            } else {
                if (! array_key_exists($setting->key, $values)) {
                    continue;
                }

                // Secrets are write-only: a blank field keeps the stored value.
                if ($setting->type === 'secret' && trim((string) $values[$setting->key]) === '') {
                    continue;
                }

                $value = $values[$setting->key];
                if ($setting->type === 'json') {
                    $decoded = is_string($value) ? json_decode($value, true) : $value;
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        return back()->withErrors([$setting->key => 'Invalid JSON for '.$setting->label.'.'])->withInput();
                    }
                    $value = json_encode($decoded);
                }
            }

            $setting->update(['value' => $value]);
        }

        Settings::flush();
        AuditLogger::log('settings.updated', 'Updated settings group "'.$group.'"', null, ['group' => $group]);

        return redirect()->route('admin.settings.index', ['group' => $group])->with('status', 'Settings saved.');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'key' => ['required', 'alpha_dash', 'max:120', 'unique:settings,key'],
            'label' => ['required', 'string', 'max:160'],
            'group' => ['required', 'string', 'max:60'],
            'type' => ['required', Rule::in(['text', 'textarea', 'boolean', 'integer', 'json', 'secret'])],
            'description' => ['nullable', 'string', 'max:255'],
            'value' => ['nullable', 'string'],
            'is_public' => ['nullable', 'boolean'],
        ]);

        Setting::query()->create([
            'key' => $data['key'],
            'label' => $data['label'],
            'group' => $data['group'],
            'type' => $data['type'],
            'description' => $data['description'] ?? null,
            'value' => $data['value'] ?? null,
            'is_public' => $request->boolean('is_public'),
            'sort' => (int) Setting::query()->where('group', $data['group'])->max('sort') + 1,
        ]);

        Settings::flush();
        AuditLogger::log('settings.created', 'Created setting "'.$data['key'].'"', null, ['key' => $data['key']]);

        return redirect()->route('admin.settings.index', ['group' => $data['group']])->with('status', 'Setting created.');
    }

    public function destroy(Setting $setting)
    {
        $key = $setting->key;
        $group = $setting->group;
        $setting->delete();
        Settings::flush();
        AuditLogger::log('settings.deleted', 'Deleted setting "'.$key.'"');

        return redirect()->route('admin.settings.index', ['group' => $group])->with('status', 'Setting deleted.');
    }
}
