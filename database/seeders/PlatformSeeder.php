<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $sort = (int) Setting::query()->max('sort');

        $settings = [
            ['oauth.google.enabled', '0', 'oauth', 'boolean', 'Enable Google sign-in', 'Show "Continue with Google" on the login and register pages. Requires a Web application client ID and secret.'],
            ['oauth.google.client_id', '', 'oauth', 'text', 'Google client ID', 'From console.cloud.google.com. Ends with .apps.googleusercontent.com. Authorized redirect URI: APP_URL/auth/google/callback'],
            ['oauth.google.client_secret', '', 'oauth', 'secret', 'Google client secret', 'Starts with GOCSPX-. Stored write-only. Leave blank to keep the current secret.'],
            ['oauth.github.enabled', '0', 'oauth', 'boolean', 'Enable GitHub sign-in', 'Show "Continue with GitHub" on the login and register pages. Requires a GitHub OAuth App client ID and secret.'],
            ['oauth.github.client_id', '', 'oauth', 'text', 'GitHub client ID', 'From github.com/settings/developers. Authorization callback URL: APP_URL/auth/github/callback'],
            ['oauth.github.client_secret', '', 'oauth', 'secret', 'GitHub client secret', 'Stored write-only. Leave blank to keep the current secret.'],
            ['oauth.note', 'OAuth credentials here override GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GITHUB_CLIENT_ID and GITHUB_CLIENT_SECRET from .env. Google only accepts plain HTTP for localhost and 127.0.0.1, not custom *.localhost names.', 'oauth', 'textarea', 'OAuth notes', 'Admin-managed credentials take precedence over environment values.'],

            ['cron.token', Str::random(48), 'cron', 'secret', 'Web cron token', 'Secret token used by /cron/{token}. Rotate it under Cron & tasks if it leaks.'],
            ['cron.note', 'Shared hosting: schedule GET /cron/{token} every 5 minutes from cPanel. VPS: run "php artisan schedule:run" every minute from crontab.', 'cron', 'textarea', 'Cron guidance', 'Full instructions are on the Cron & tasks page.'],

            ['backup.retention_days', '7', 'backup', 'integer', 'Database backup retention (days)', 'Backup files older than this are deleted by the backup task.'],
            ['maintenance.delivery_retention_days', '90', 'maintenance', 'integer', 'Delivery history retention (days)', 'Older delivery attempts are pruned by the maintenance task.'],
            ['maintenance.webhook_retention_days', '30', 'maintenance', 'integer', 'Webhook attempt retention (days)', 'Older webhook delivery attempts are pruned.'],
            ['maintenance.audit_retention_days', '365', 'maintenance', 'integer', 'Audit log retention (days)', 'Older admin audit rows are pruned.'],
            ['maintenance.email_log_retention_days', '60', 'maintenance', 'integer', 'Email log retention (days)', 'Older recorded email sends are pruned.'],

            ['email.note', 'Email templates are edited under Email templates. Transactions use the from address and name above; MAIL_* environment values choose the transport.', 'email', 'textarea', 'Email notes', 'Templates support {{ name }} style variables documented in the editor.'],
        ];

        foreach ($settings as [$key, $value, $group, $type, $label, $description]) {
            $sort++;

            Setting::query()->firstOrCreate(['key' => $key], [
                'value' => $value,
                'group' => $group,
                'type' => $type,
                'label' => $label,
                'description' => $description,
                'is_public' => false,
                'sort' => $sort,
            ]);
        }

        // Older installations may have an empty token row.
        $token = Setting::query()->where('key', 'cron.token')->value('value');
        if (! is_string($token) || trim($token) === '') {
            Setting::query()->where('key', 'cron.token')->update(['value' => Str::random(48)]);
        }

        Settings::flush();

        $this->call(EmailTemplateSeeder::class);
        $this->call(BillingSeeder::class);
    }
}
