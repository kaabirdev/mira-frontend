<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Delivery;
use App\Models\EmailTemplate;
use App\Models\Notification;
use App\Models\PaymentGateway;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use App\Support\BackupService;
use App\Support\MailTemplates;
use App\Support\Settings;
use Database\Seeders\DemoSeeder;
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

        Settings::set('oauth.google.client_id', '1029384756-example.apps.googleusercontent.com');
        Settings::set('oauth.google.client_secret', 'GOCSPX-example-secret');
        Settings::set('oauth.google.enabled', '1');
        Settings::flush();

        $this->get('http://mira.localhost/login')
            ->assertOk()
            ->assertSee('Continue with Google');

        $redirect = $this->get('http://localhost/auth/google/redirect');
        $redirect->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', (string) $redirect->headers->get('Location'));
    }

    public function test_social_login_rejects_swapped_google_credentials_before_redirecting(): void
    {
        Settings::set('oauth.google.client_id', 'GOCSPX-example-secret');
        Settings::set('oauth.google.client_secret', 'GOCSPX-example-secret');
        Settings::set('oauth.google.enabled', '1');
        Settings::flush();

        $this->get('http://mira.localhost/auth/google/redirect')
            ->assertRedirect('http://mira.localhost/login')
            ->assertSessionHas('social_error', fn (string $message) => str_contains($message, 'identical'));
    }

    public function test_social_login_rejects_custom_localhost_for_google(): void
    {
        Settings::set('oauth.google.client_id', '1029384756-example.apps.googleusercontent.com');
        Settings::set('oauth.google.client_secret', 'GOCSPX-example-secret');
        Settings::set('oauth.google.enabled', '1');
        Settings::flush();

        $this->get('http://mira.localhost/auth/google/redirect')
            ->assertRedirect('http://mira.localhost/login')
            ->assertSessionHas('social_error', fn (string $message) => str_contains($message, 'mira.localhost'));
    }

    public function test_oauth_settings_reject_a_secret_in_the_client_id_field(): void
    {
        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->from('http://admin.mira.localhost/settings?group=oauth')
            ->post('http://admin.mira.localhost/settings', [
                '__group' => 'oauth',
                'settings' => [
                    'oauth.google.client_id' => 'GOCSPX-copied-into-the-wrong-field',
                    'oauth.google.client_secret' => '',
                    'oauth.google.enabled' => '1',
                ],
            ])
            ->assertRedirect('http://admin.mira.localhost/settings?group=oauth')
            ->assertSessionHasErrors('settings.oauth.google.client_id');

        $this->assertSame('', (string) mira_setting('oauth.google.client_id'));
    }

    public function test_oauth_settings_page_shows_the_exact_callback_and_detects_mistakes(): void
    {
        Settings::set('oauth.google.client_id', 'GOCSPX-copied-into-the-wrong-field');
        Settings::set('oauth.google.client_secret', 'GOCSPX-example-secret');
        Settings::set('oauth.google.enabled', '1');
        Settings::flush();

        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $this->get('http://admin.mira.localhost/settings?group=oauth')
            ->assertOk()
            ->assertSee('http://mira.localhost/auth/google/callback')
            ->assertSee('http://mira.localhost/auth/github/callback')
            ->assertSee('This is a Google client secret')
            ->assertSee('Testing on localhost')
            ->assertSee('invalid_client');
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

    public function test_visitor_can_register_and_land_in_the_dashboard(): void
    {
        $this->get('http://mira.localhost/register')
            ->assertOk()
            ->assertSee('data-password-match', false)
            ->assertSee('name="password_confirmation"', false);

        $response = $this->post('http://mira.localhost/register', [
            'name' => 'New Customer',
            'email' => 'new.customer@example.test',
            'password' => 'Sup3rSecurePass!',
            'password_confirmation' => 'Sup3rSecurePass!',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'new.customer@example.test')->firstOrFail();
        $this->assertTrue(Project::query()->where('user_id', $user->id)->exists());
    }

    public function test_registration_rejects_a_mismatched_password_confirmation(): void
    {
        $response = $this->from('http://mira.localhost/register')->post('http://mira.localhost/register', [
            'name' => 'New Customer',
            'email' => 'mismatch@example.test',
            'password' => 'Sup3rSecurePass!',
            'password_confirmation' => 'DifferentPass!',
            'terms' => '1',
        ]);

        $response->assertRedirect('http://mira.localhost/register');
        $response->assertSessionHasErrors(['password' => 'Passwords do not match.']);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'mismatch@example.test']);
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
            ->assertSee('Google client ID')
            ->assertSee('apps.googleusercontent.com')
            ->assertSee('invalid_client');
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
            ->assertSee('OAuth and social login')
            ->assertSee('Taking')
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

    public function test_pricing_page_navigation_fragments_go_to_the_home_page(): void
    {
        $this->get('http://mira.localhost/pricing')
            ->assertOk()
            ->assertSee('href="/#product"', false)
            ->assertSee('href="/#delivery"', false)
            ->assertSee('href="/#developers"', false)
            ->assertDontSee('/pricing/#product', false);
    }

    public function test_public_docs_include_the_command_search_modal(): void
    {
        $this->get('http://mira.localhost/docs')
            ->assertOk()
            ->assertSee('data-docs-search-open', false)
            ->assertSee('id="docs-search"', false)
            ->assertSee('docs-search-input', false)
            ->assertSee('id="docs-search-results"', false);
    }

    public function test_customer_settings_page_is_side_by_side_and_includes_extended_features(): void
    {
        $user = User::query()->where('email', 'kabir@acme.dev')->firstOrFail();

        $this->actingAs($user)
            ->get('http://mira.localhost/app/settings')
            ->assertOk()
            ->assertSee('data-settings-grid', false)
            ->assertSee('Workspace defaults')
            ->assertSee('id="twofactor-dialog"', false)
            ->assertSee('id="default-project-select"', false)
            ->assertSee('id="avatar-input"', false)
            ->assertSee('Export account data')
            ->assertSee('Plan &amp; usage', false)
            ->assertDontSee('lg:grid-cols-[190px_1fr]', false);
    }

    public function test_usage_modal_lists_all_supported_gateways_with_setup_state(): void
    {
        $user = User::query()->where('email', 'kabir@acme.dev')->firstOrFail();

        $this->actingAs($user)
            ->get('http://mira.localhost/app/usage')
            ->assertOk()
            ->assertSee('Upgrade your plan')
            ->assertSee('No gateway is enabled yet.')
            ->assertSee('Supported gateways not ready yet')
            ->assertSee('Stripe')
            ->assertSee('PayPal')
            ->assertSee('Razorpay')
            ->assertSee('Paystack')
            ->assertSee('SSLCommerz')
            ->assertSee('bKash')
            ->assertSee('Nagad');
    }

    public function test_demo_seeder_populates_a_rich_demo_workspace(): void
    {
        $this->seed(DemoSeeder::class);

        $user = User::query()->where('email', 'demo@mira.local')->firstOrFail();
        $projects = Project::query()->where('user_id', $user->id)->get();

        $this->assertGreaterThanOrEqual(3, $projects->count());
        $this->assertGreaterThan(250, Subscriber::query()->whereIn('project_id', $projects->pluck('id'))->count());
        $this->assertGreaterThanOrEqual(12, Notification::query()->whereIn('project_id', $projects->pluck('id'))->count());
        $this->assertGreaterThanOrEqual(120, Delivery::query()->whereHas('notification', fn ($q) => $q->whereIn('project_id', $projects->pluck('id')))->count());

        $stripe = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();
        $this->assertFalse($stripe->is_enabled);
        $this->assertFalse($stripe->isConfigured());
        $this->assertArrayNotHasKey('demo_checkout', $stripe->settings ?? []);
        $this->assertDatabaseHas('payments', ['user_id' => $user->id, 'status' => 'refunded']);
    }

    public function test_demo_seeder_enables_real_stripe_sandbox_only_when_test_keys_are_configured(): void
    {
        config([
            'services.stripe.test_secret_key' => 'sk_test_51MiraDemoSecret',
            'services.stripe.test_publishable_key' => 'pk_test_51MiraDemoPublishable',
            'services.stripe.test_webhook_secret' => 'whsec_mira_demo_webhook',
        ]);

        $this->seed(DemoSeeder::class);

        $stripe = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();
        $this->assertTrue($stripe->is_enabled);
        $this->assertTrue($stripe->isConfigured());
        $this->assertSame('sandbox', $stripe->mode);
        $this->assertSame('sk_test_51MiraDemoSecret', $stripe->credentials['secret_key']);
        $this->assertSame('pk_test_51MiraDemoPublishable', $stripe->credentials['publishable_key']);
        $this->assertArrayNotHasKey('demo_checkout', $stripe->settings ?? []);
    }

    public function test_demo_seeder_removes_legacy_fake_gateway_credentials_without_test_keys(): void
    {
        $legacy = [
            'stripe' => [
                'credentials' => [
                    'secret_key' => 'sk_test_mira_demo_checkout',
                    'publishable_key' => 'pk_test_mira_demo_checkout',
                    'webhook_secret' => 'whsec_mira_demo_checkout',
                ],
                'settings' => ['demo_checkout' => true],
            ],
            'paypal' => [
                'credentials' => [
                    'client_id' => 'mira-demo-paypal-client',
                    'client_secret' => 'mira-demo-paypal-secret',
                    'webhook_id' => 'WH-MIRA-DEMO',
                ],
                'settings' => ['demo_checkout' => true],
            ],
            'razorpay' => [
                'credentials' => [
                    'key_id' => 'rzp_test_mira_demo',
                    'key_secret' => 'mira-demo-razorpay-secret',
                    'webhook_secret' => 'mira-demo-razorpay-webhook',
                ],
                'settings' => ['demo_checkout' => true],
            ],
        ];

        foreach ($legacy as $code => $attributes) {
            $gateway = PaymentGateway::query()->where('code', $code)->firstOrFail();
            $gateway->forceFill(array_merge($attributes, ['is_enabled' => true]))->save();
        }

        $this->seed(DemoSeeder::class);

        foreach (array_keys($legacy) as $code) {
            $gateway = PaymentGateway::query()->where('code', $code)->firstOrFail();
            $this->assertFalse($gateway->is_enabled, $code.' should be disabled');
            $this->assertSame([], $gateway->credentials ?? [], $code.' should have no fake credentials');
            $this->assertArrayNotHasKey('demo_checkout', $gateway->settings ?? [], $code.' should have no demo checkout flag');
        }
    }
}
