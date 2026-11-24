<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\AuditLogger;
use App\Support\Settings;
use App\Support\SocialProviders;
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
            'publicUrl' => rtrim((string) config('app.url'), '/'),
            'oauthProviders' => $this->oauthProviders(),
        ]);
    }

    /**
     * Live status for the OAuth help panel: exact callback URL, whether the
     * credentials are complete and any copy/paste mistakes we can detect.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function oauthProviders(): array
    {
        $publicUrl = rtrim((string) config('app.url'), '/');
        $providers = [];

        foreach (SocialProviders::PROVIDERS as $provider => $meta) {
            $credentials = SocialProviders::credentials($provider);
            $clientId = $credentials['client_id'];
            $secret = $credentials['client_secret'];
            $issues = SocialProviders::credentialIssues($provider, $clientId, $secret);
            $callback = $publicUrl.'/auth/'.$provider.'/callback';

            if ($clientId === '' && $secret !== '') {
                $issues['client_id'] = 'A client secret is stored, but the client ID is empty. Paste the client ID too.';
            } elseif ($clientId !== '' && $secret === '') {
                $issues['client_secret'] = 'A client ID is stored, but the client secret is empty. Paste the secret too.';
            }

            $providers[$provider] = [
                'label' => $meta['label'],
                'configured' => $clientId !== '' && $secret !== '',
                'enabled' => filter_var(mira_setting("oauth.{$provider}.enabled", false), FILTER_VALIDATE_BOOL),
                'callback' => $callback,
                'start_url' => $publicUrl.'/auth/'.$provider.'/redirect',
                'issues' => $issues,
                'host_warning' => SocialProviders::redirectHostWarning($callback, $provider),
            ];
        }

        return $providers;
    }

    /**
     * Validate only the OAuth fields that were submitted. Leaving a secret
     * blank keeps the stored value, so an administrator can still disable a
     * provider without re-entering credentials.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    protected function oauthErrors(array $values): array
    {
        $errors = [];

        foreach (array_keys(SocialProviders::PROVIDERS) as $provider) {
            $idKey = "oauth.{$provider}.client_id";
            $secretKey = "oauth.{$provider}.client_secret";
            $id = array_key_exists($idKey, $values) ? trim((string) $values[$idKey]) : '';
            $secret = array_key_exists($secretKey, $values) ? trim((string) $values[$secretKey]) : '';

            foreach (SocialProviders::credentialIssues($provider, $id, $secret) as $field => $message) {
                $errors["settings.oauth.{$provider}.{$field}"] = $message;
            }
        }

        return $errors;
    }

    public function update(Request $request)
    {
        $group = (string) $request->input('__group', 'general');
        $settings = Setting::query()->where('group', $group)->get();
        $values = $request->input('settings', []);

        if ($group === 'oauth') {
            $errors = $this->oauthErrors($values);

            if ($errors !== []) {
                return back()->withErrors($errors)->withInput();
            }
        }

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
                        return back()->withErrors(['settings.'.$setting->key => 'Invalid JSON for '.$setting->label.'.'])->withInput();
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
