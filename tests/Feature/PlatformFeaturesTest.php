<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Support\BackupService;
use App\Support\MailTemplates;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_email_templates_render_and_escape_variables(): void
    {
        $rendered = MailTemplates::render('welcome', [
            'name' => '<script>alert(1)</script>',
            'limit' => '1,000',
        ]);

        $this->assertNotNull($rendered);
        $this->assertStringContainsString('Welcome to Mira', $rendered['subject']);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $rendered['html']);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $rendered['html']);
        $this->assertStringContainsString('<!doctype html>', strtolower($rendered['html']));

        EmailTemplate::query()->where('key', 'welcome')->update(['is_enabled' => false]);

        $this->assertNull(MailTemplates::render('welcome'));
    }

    public function test_all_seeded_email_templates_are_system_and_editable(): void
    {
        $this->assertSame(30, EmailTemplate::query()->count());
        $this->assertSame(0, EmailTemplate::query()->where('is_system', false)->count());

        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->get('http://admin.mira.localhost/emails')->assertOk()->assertSee('Email templates');

        $template = EmailTemplate::query()->where('key', 'welcome')->firstOrFail();
        $this->get("http://admin.mira.localhost/emails/{$template->id}/edit")->assertOk();

        $this->put("http://admin.mira.localhost/emails/{$template->id}", [
            'key' => 'welcome',
            'name' => 'Welcome email',
            'category' => 'account',
            'locale' => 'en',
            'description' => 'Edited in a test',
            'subject' => 'Hello {{ name }}',
            'body' => '<p>Hi {{ name }}</p>',
            'variables' => 'name, email',
            'is_enabled' => '1',
        ])->assertRedirect();

        $template->refresh();
        $this->assertSame('Hello {{ name }}', $template->subject);
        $this->assertSame(['name', 'email'], $template->variables);

        $this->from("http://admin.mira.localhost/emails/{$template->id}/edit")
            ->put("http://admin.mira.localhost/emails/{$template->id}", [
                'key' => 'welcome-renamed',
                'name' => 'Welcome email',
                'category' => 'account',
                'locale' => 'en',
                'subject' => 'Hello {{ name }}',
                'body' => '<p>Hi {{ name }}</p>',
                'variables' => 'name',
                'is_enabled' => '1',
            ])
            ->assertSessionHasErrors('key');

        $this->assertSame('welcome', $template->refresh()->key);
    }

    public function test_web_cron_requires_a_valid_token(): void
    {
        $token = (string) mira_setting('cron.token');
        $this->assertNotSame('', $token);

        $this->get("http://mira.localhost/cron/{$token}?task=cache")
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('tasks.0.task', 'cache');

        $this->get('http://mira.localhost/cron/not-the-token?task=cache')->assertNotFound();
        $this->get("http://mira.localhost/cron/{$token}?task=unknown")->assertStatus(422);
    }

    public function test_social_buttons_are_always_visible_with_friendly_errors(): void
    {
        $this->get('http://mira.localhost/login')
            ->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee('Continue with GitHub');

        $this->get('http://mira.localhost/auth/google/redirect')
            ->assertRedirect('http://mira.localhost/login')
            ->assertSessionHas('social_error');

        Settings::set('oauth.google.client_id', 'test-client-id');
        Settings::set('oauth.google.client_secret', 'test-client-secret');
        Settings::set('oauth.google.enabled', '1');
        Settings::flush();

        $this->get('http://mira.localhost/login')
            ->assertOk()
            ->assertSee('Continue with Google');

        $redirect = $this->get('http://mira.localhost/auth/google/redirect');
        $redirect->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', (string) $redirect->headers->get('Location'));
    }

    public function test_sitemap_and_robots_answer_on_public_and_admin_hosts(): void
    {
        $this->get('http://mira.localhost/sitemap.xml')
            ->assertOk()
            ->assertSee('<urlset', false)
            ->assertSee('http://mira.localhost/docs', false);

        $this->get('http://admin.mira.localhost/sitemap.xml')
            ->assertOk()
            ->assertSee('<urlset', false);

        $this->get('http://admin.mira.localhost/robots.txt')
            ->assertOk()
            ->assertSee('Sitemap: http://mira.localhost/sitemap.xml');
    }

    public function test_public_docs_render_editable_cms_content(): void
    {
        $this->get('http://mira.localhost/docs')
            ->assertOk()
            ->assertSee('id="introduction"', false)
            ->assertSee('Authentication')
            ->assertSee('Webhooks');
    }

    public function test_login_pages_do_not_print_seeded_credentials(): void
    {
        $this->get('http://mira.localhost/login')
            ->assertOk()
            ->assertDontSee('kabir@acme.dev')
            ->assertDontSee('Admin!Mira2026');

        $this->get('http://admin.mira.localhost/login')
            ->assertOk()
            ->assertDontSee('admin@mira.local')
            ->assertDontSee('Admin!Mira2026');
    }

    public function test_admin_guide_lists_settings_and_update_instructions(): void
    {
        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->get('http://admin.mira.localhost/docs')
            ->assertOk()
            ->assertSee('Admin guide')
            ->assertSee('Settings reference')
            ->assertSee('Pushing an update')
            ->assertSee('Google client ID');
    }

    public function test_developer_guide_is_available_to_super_admins(): void
    {
        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->get('http://admin.mira.localhost/developer-guide')
            ->assertOk()
            ->assertSee('Developer guide')
            ->assertSee('The web installer')
            ->assertSee('Shared hosting')
            ->assertSee('api.')
            ->assertSee('Troubleshooting');
    }

    public function test_super_admin_can_reset_the_database_and_keep_admin_account(): void
    {
        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->post('http://admin.mira.localhost/backups/reset', ['confirm' => 'RESET'])
            ->assertRedirect('http://admin.mira.localhost/backups');

        $this->assertDatabaseHas('admins', ['email' => 'admin@mira.local']);
        $this->assertDatabaseHas('pages', ['key' => 'docs']);
        $this->assertDatabaseHas('settings', ['key' => 'oauth.google.enabled', 'value' => '0']);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_configuration_export_and_import_merge_by_key(): void
    {
        $payload = json_decode(BackupService::exportConfig(), true);

        $this->assertSame('mira-config', $payload['format']);
        $this->assertGreaterThanOrEqual(30, count($payload['email_templates']));
        $this->assertNotEmpty($payload['pages']);

        $settings = collect($payload['settings'])->keyBy('key');
        $siteName = $settings->get('site.name');
        $siteName['value'] = 'Mira Imported';
        $settings->put('site.name', $siteName);

        $counts = BackupService::importConfig(json_encode(array_merge($payload, [
            'settings' => $settings->values()->all(),
        ])));

        $this->assertGreaterThan(0, $counts['settings']);
        $this->assertSame('Mira Imported', Setting::query()->where('key', 'site.name')->value('value'));
        $this->assertSame('Mira Imported', mira_setting('site.name'));

        $this->expectException(\RuntimeException::class);
        BackupService::importConfig('{"format":"something-else"}');
    }

    public function test_admin_backup_and_system_pages_render(): void
    {
        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->get('http://admin.mira.localhost/backups')
            ->assertOk()
            ->assertSee('Configuration file')
            ->assertSee('Database');

        $this->get('http://admin.mira.localhost/system')
            ->assertOk()
            ->assertSee('Cron')
            ->assertSee('web cron', false);

        $this->get('http://admin.mira.localhost/settings?group=oauth')
            ->assertOk()
            ->assertSee('Google client ID');
    }
}
