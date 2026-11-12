<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\ApiKey;
use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Menu;
use App\Models\Notification;
use App\Models\Page;
use App\Models\Project;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\UsageDaily;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Token;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261110);

        $admin = Admin::query()->firstOrCreate(
            ['email' => 'admin@mira.local'],
            [
                'name' => 'Mira Admin',
                'password' => Hash::make('Admin!Mira2026'),
                'role' => 'super',
                'is_active' => true,
            ]
        );

        $user = User::query()->firstOrCreate(
            ['email' => 'kabir@acme.dev'],
            ['name' => 'Kabir Sharma', 'password' => Hash::make('password')]
        );

        $this->seedPages();
        $this->seedSettings();
        $this->seedMenus();
        $this->call(PlatformSeeder::class);

        $projects = [
            ['name' => 'Acme Production', 'slug' => 'acme-production', 'environment' => 'live', 'created' => 214],
            ['name' => 'Acme Staging', 'slug' => 'acme-staging', 'environment' => 'test', 'created' => 96],
            ['name' => 'Sidecar', 'slug' => 'sidecar', 'environment' => 'live', 'created' => 38],
        ];

        $projectModels = [];
        foreach ($projects as $index => $data) {
            $projectModels[] = Project::query()->firstOrCreate(
                ['user_id' => $user->id, 'slug' => $data['slug']],
                [
                    'name' => $data['name'],
                    'environment' => $data['environment'],
                    'plan' => 'Free',
                    'daily_limit' => 1000,
                    'timezone' => 'UTC',
                    'created_at' => now()->subDays($data['created']),
                ]
            );
        }

        $this->seedDemoData($user, $projectModels, $admin);
    }

    protected function seedPages(): void
    {
        $pages = [
            [
                'key' => 'home', 'name' => 'Home', 'path' => '', 'template' => 'home',
                'title' => 'Push notifications, without the infrastructure',
                'excerpt' => 'One REST API for Web Push, Android and iOS. Mira handles provider integrations, async queues, retries, quota reservations, delivery logs and signed webhooks.',
                'seo_title' => 'Push notifications, without the infrastructure',
                'seo_description' => 'One REST API for Web Push, Android and iOS. Queues, retries, quotas, delivery logs and signed webhooks for developers.',
                'seo_keywords' => 'push notifications api, web push, fcm, apns, notification infrastructure',
                'focus_keyword' => 'push notifications',
                'is_home' => true, 'is_system' => true, 'sort' => 0,
                'schema_json' => json_encode([
                    '@context' => 'https://schema.org',
                    '@type' => 'SoftwareApplication',
                    'name' => 'Mira',
                    'applicationCategory' => 'DeveloperApplication',
                    'operatingSystem' => 'Web, Android, iOS',
                    'description' => 'Push notification infrastructure with queues, retries, quotas and signed webhooks.',
                    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
                ], JSON_PRETTY_PRINT),
            ],
            [
                'key' => 'docs', 'name' => 'Documentation', 'path' => 'docs', 'template' => 'docs',
                'title' => 'Documentation',
                'excerpt' => 'Everything you need to send your first notification, manage subscribers and verify webhooks.',
                'content' => $this->docsContent(),
                'seo_title' => 'API Documentation & Quickstart',
                'seo_description' => 'Learn how to authenticate, register subscribers, send notifications, handle delivery status and verify signed webhooks with the Mira API.',
                'seo_keywords' => 'mira api docs, push notification api reference, webhooks',
                'focus_keyword' => 'API documentation',
                'is_system' => true, 'sort' => 10,
                'schema_json' => json_encode([
                    '@context' => 'https://schema.org',
                    '@type' => 'TechArticle',
                    'headline' => 'Mira API documentation',
                    'about' => 'Push notification API',
                ], JSON_PRETTY_PRINT),
            ],
            [
                'key' => 'status', 'name' => 'Status', 'path' => 'status', 'template' => 'status',
                'title' => 'System status',
                'excerpt' => 'Live operational status for the Mira API, Web Push, FCM, APNs, webhooks and dashboard.',
                'seo_title' => 'Mira System Status',
                'seo_description' => 'Live operational status and incident history for the Mira API, Web Push delivery, FCM, APNs, webhooks and dashboard.',
                'seo_keywords' => 'mira status, uptime, incident history',
                'focus_keyword' => 'system status',
                'is_system' => true, 'sort' => 20,
            ],
            $this->contentPage('features', 'Features', 'features', 'Everything you need to ship notifications', 'Provider integrations, queues, retries, quotas, analytics and signed webhooks in one API.', 30, <<<'HTML'
<p class="text-[15px] leading-relaxed text-sub">Mira is deliberately small at the edge and careful in the middle. You send one HTTP request; we handle the provider quirks, retry policy and delivery accounting.</p>
<div class="mt-8 grid gap-4 sm:grid-cols-2">
  <div class="card"><div class="card-body"><h2 class="card-title">One API, three platforms</h2><p class="card-sub mt-2">Web Push, Android FCM and iOS APNs behind a single notification payload.</p></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Async by default</h2><p class="card-sub mt-2">Requests return in milliseconds. Delivery happens in the background with bounded retries.</p></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Quota reservations</h2><p class="card-sub mt-2">Units are reserved atomically before queueing, so a busy retry storm can never overspend your plan.</p></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Signed webhooks</h2><p class="card-sub mt-2">Every event is signed with HMAC-SHA256 and a timestamp you can verify.</p></div></div>
</div>
HTML),
            $this->contentPage('pricing', 'Pricing', 'pricing', 'Simple pricing that starts at zero', '1,000 free delivery units every day. No credit card, no SDK and no surprise overage charges.', 40, <<<'HTML'
<div class="mt-8 grid gap-5 lg:grid-cols-3">
  <div class="card"><div class="card-body"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-muted">Free</p><p class="mt-2 text-[36px] font-bold tracking-[-0.04em] text-ink">$0</p><p class="mt-1 text-[13px] text-muted">per month, forever</p><ul class="mt-5 space-y-2 text-[13px] text-sub"><li>1,000 delivery units / day</li><li>Web Push, FCM and APNs</li><li>7-day delivery logs</li><li>Community support</li></ul><a href="/register" class="btn btn-primary mt-6 w-full">Start free</a></div></div>
  <div class="card ring-2 ring-primary"><div class="card-body"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-link">Growth</p><p class="mt-2 text-[36px] font-bold tracking-[-0.04em] text-ink">$29</p><p class="mt-1 text-[13px] text-muted">per month</p><ul class="mt-5 space-y-2 text-[13px] text-sub"><li>50,000 delivery units / month</li><li>30-day delivery logs</li><li>Signed webhooks</li><li>Email support</li></ul><a href="/register" class="btn btn-primary mt-6 w-full">Start free trial</a></div></div>
  <div class="card"><div class="card-body"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-muted">Scale</p><p class="mt-2 text-[36px] font-bold tracking-[-0.04em] text-ink">Custom</p><p class="mt-1 text-[13px] text-muted">annual agreement</p><ul class="mt-5 space-y-2 text-[13px] text-sub"><li>Committed volume pricing</li><li>Extended retention</li><li>SSO and audit exports</li><li>Priority support</li></ul><a href="/contact" class="btn btn-secondary mt-6 w-full">Talk to us</a></div></div>
</div>
<p class="mt-6 text-[12px] text-muted">Prices are illustrative for this demo. Delivery units are counted per accepted notification, not per provider attempt.</p>
HTML),
            $this->contentPage('about', 'About', 'about', 'Built by people who ship notifications', 'Mira is a product of LazyTown, a small engineering studio focused on developer infrastructure.', 50, <<<'HTML'
<p class="text-[15px] leading-relaxed text-sub">We built Mira after maintaining the same queue, retry and quota logic in three different products. The provider integrations were never the hard part — accounting for every delivery, safely, was. Mira gives that layer to every team.</p>
<p class="mt-4 text-[15px] leading-relaxed text-sub">The service is API-first. There is no SDK to install and no proprietary payload format to learn. If you can make an HTTP request, you can send a notification.</p>
HTML),
            $this->contentPage('contact', 'Contact', 'contact', 'Talk to the team', 'Questions about volume, security reviews or a migration from another provider? We answer every message.', 60, <<<'HTML'
<div class="mt-8 grid gap-4 sm:grid-cols-2">
  <div class="card"><div class="card-body"><h2 class="card-title">Sales &amp; volume</h2><p class="card-sub mt-2">Tell us your monthly volume and delivery requirements.</p><a class="btn btn-secondary mt-4" href="mailto:support@mira.local">support@mira.local</a></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Security</h2><p class="card-sub mt-2">Request our security overview, data processing agreement or subprocessor list.</p><a class="btn btn-secondary mt-4" href="mailto:security@mira.local">security@mira.local</a></div></div>
</div>
HTML),
            $this->contentPage('privacy', 'Privacy', 'privacy', 'Privacy policy', 'How Mira collects, uses and protects account and delivery data.', 70, <<<'HTML'
<p class="text-[15px] leading-relaxed text-sub">This demo privacy policy describes the data Mira needs to operate the notification service. Account data is stored for as long as your workspace exists. Delivery metadata is retained according to your plan and can be deleted on request.</p>
<h2 class="mt-8 text-[18px] font-semibold text-ink">Data we process</h2>
<p class="mt-2 text-[14px] leading-relaxed text-sub">Workspace and billing details, API request metadata, subscriber identifiers you upload, and delivery outcomes returned by push providers.</p>
<h2 class="mt-6 text-[18px] font-semibold text-ink">Subprocessors</h2>
<p class="mt-2 text-[14px] leading-relaxed text-sub">Push delivery is performed by Google (FCM), Apple (APNs) and browser push services. Infrastructure is hosted in the EU and US.</p>
HTML),
            $this->contentPage('terms', 'Terms', 'terms', 'Terms of service', 'The agreement that governs use of the Mira notification platform.', 80, <<<'HTML'
<p class="text-[15px] leading-relaxed text-sub">By creating a workspace you agree to use Mira lawfully, keep your API keys secure and respect the rate limits of downstream push providers. The free plan is provided as-is with no uptime guarantee.</p>
<h2 class="mt-8 text-[18px] font-semibold text-ink">Acceptable use</h2>
<p class="mt-2 text-[14px] leading-relaxed text-sub">No spam, no purchased lists, and no attempts to bypass quota accounting. We may suspend workspaces that generate abusive provider feedback.</p>
HTML),
            $this->contentPage('security', 'Security', 'security', 'Security at Mira', 'How keys, sessions and webhooks are protected.', 90, <<<'HTML'
<div class="mt-8 grid gap-4 sm:grid-cols-2">
  <div class="card"><div class="card-body"><h2 class="card-title">Hashed API keys</h2><p class="card-sub mt-2">Secret keys are shown once and stored as SHA-256 hashes. Publishable keys can only register subscribers.</p></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Isolated admin host</h2><p class="card-sub mt-2">The CMS answers only on a separate hostname with its own guard, idle timeout and optional IP allowlist.</p></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Signed webhooks</h2><p class="card-sub mt-2">Each event carries an HMAC-SHA256 signature and a timestamp to prevent replay.</p></div></div>
  <div class="card"><div class="card-body"><h2 class="card-title">Hardened headers</h2><p class="card-sub mt-2">CSP, HSTS in production, frame protection and strict referrer policy on every response.</p></div></div>
</div>
HTML),
            $this->contentPage('changelog', 'Changelog', 'changelog', 'Product changelog', 'New features, fixes and operational notes from the Mira team.', 100, <<<'HTML'
<div class="mt-8 space-y-4">
  <article class="card"><div class="card-body"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-muted">10 November 2026</p><h2 class="mt-1 text-[16px] font-semibold text-ink">Configurable page handles and SEO controls</h2><p class="mt-2 text-[13.5px] leading-relaxed text-sub">Every public page can be renamed from the admin panel. Old handles automatically become 301 redirects, and each page ships with title, description, social and structured-data controls.</p></div></article>
  <article class="card"><div class="card-body"><p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-muted">2 November 2026</p><h2 class="mt-1 text-[16px] font-semibold text-ink">Quota reservations before queueing</h2><p class="mt-2 text-[13.5px] leading-relaxed text-sub">Delivery units are now reserved atomically before a notification enters the queue, preventing overspend during retry storms.</p></div></article>
</div>
HTML),
        ];

        foreach ($pages as $page) {
            Page::query()->firstOrCreate(['key' => $page['key']], array_merge([
                'is_published' => true,
                'in_sitemap' => true,
                'robots' => 'index,follow',
                'twitter_card' => 'summary_large_image',
            ], $page));
        }
    }

    /**
     * The docs page ships editable HTML so developers can keep it current from
     * Admin → Pages without a deploy.
     */
    protected function docsContent(): string
    {
        $path = database_path('seeders/content/docs.html');

        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    protected function contentPage(string $key, string $name, string $path, string $title, string $excerpt, int $sort, string $content): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'path' => $path,
            'template' => 'default',
            'title' => $title,
            'excerpt' => $excerpt,
            'content' => $content,
            'seo_title' => $title,
            'seo_description' => $excerpt,
            'seo_keywords' => $key.', mira, push notifications',
            'focus_keyword' => strtolower($name),
            'sort' => $sort,
        ];
    }

    protected function seedSettings(): void
    {
        $settings = [
            ['site.name', 'Mira', 'general', 'text', 'Site name', 'Used in the header, titles and structured data.'],
            ['site.tagline', 'Push notifications, without the infrastructure', 'general', 'text', 'Tagline', 'Shown on the home page and social cards.'],
            ['site.company', 'LazyTown', 'general', 'text', 'Company name', 'Legal entity shown in the footer.'],
            ['site.email', 'support@mira.local', 'general', 'text', 'Contact email', 'Public support address.'],
            ['site.locale', 'en', 'general', 'text', 'Default locale', 'Language code used for dates and formatting.'],
            ['site.timezone', 'UTC', 'general', 'text', 'Timezone', 'Timezone used for daily quota accounting.'],

            ['seo.title_suffix', ' · Mira', 'seo', 'text', 'Title suffix', 'Appended to every page title.'],
            ['seo.default_description', 'Push notification infrastructure for web, Android and iOS. Queues, retries, quotas and signed webhooks.', 'seo', 'textarea', 'Default meta description', 'Used when a page has no description.'],
            ['seo.default_keywords', 'push notifications, web push, fcm, apns, notification api', 'seo', 'text', 'Default keywords', 'Fallback keywords for pages.'],
            ['seo.og_image', '', 'seo', 'text', 'Default social image URL', 'Absolute URL to a 1200×630 image.'],
            ['seo.twitter_handle', '@miradev', 'seo', 'text', 'Twitter/X handle', 'Used in twitter card tags.'],
            ['seo.google_verification', '', 'seo', 'text', 'Google verification code', 'Paste the content value from Search Console.'],
            ['seo.bing_verification', '', 'seo', 'text', 'Bing verification code', 'Paste the content value from Bing Webmaster Tools.'],
            ['seo.robots_extra', '', 'seo', 'textarea', 'Extra robots.txt lines', 'Appended to the generated robots.txt file.'],

            ['marketing.hero_badge', 'Push Notification Infrastructure', 'marketing', 'text', 'Hero badge', 'Small label above the home page headline.'],
            ['marketing.hero_title', 'Push notifications, without the infrastructure.', 'marketing', 'text', 'Hero headline', 'Main headline. Split the accented second line at a comma, or use a pipe character (|) for full control.'],
            ['marketing.hero_subtitle', 'One REST API for Web Push, Android and iOS. Mira handles provider integrations, async queues, retries, quota reservations, delivery logs and signed webhooks.', 'marketing', 'textarea', 'Hero subtitle', 'Supporting paragraph below the headline.'],
            ['marketing.cta_label', 'Start free', 'marketing', 'text', 'Primary CTA label', 'Shown in the header and hero.'],
            ['marketing.free_note', '1,000 free units / day', 'marketing', 'text', 'Free tier note', 'Displayed under the hero actions.'],

            ['developers.api_base_url', 'https://api.lazytown.dev/v1', 'developers', 'text', 'API base URL', 'Shown in the documentation header, sidebar and home page code samples. Change it when you move the API to a custom domain.'],
            ['developers.docs_updated_label', '', 'developers', 'text', 'Documentation updated label', 'Optional override for the “Updated …” label on the docs page. Leave empty to use the page last-modified date.'],
            ['developers.support_email', 'support@mira.local', 'developers', 'text', 'Developer support email', 'Displayed in the admin guide and developer documentation.'],
            ['developers.sdk_note', 'No SDK required. Any HTTP client works, and OpenAPI 3.1 documentation is available from your dashboard.', 'developers', 'textarea', 'Developer note', 'Short guidance shown to developers integrating the API.'],

            ['announcement.enabled', '0', 'marketing', 'boolean', 'Show announcement bar', 'Display a dismissible bar above the header.'],
            ['announcement.text', 'New: configurable page handles and an SEO audit are live in the admin panel.', 'marketing', 'text', 'Announcement text', 'Keep it short.'],
            ['announcement.url', '/changelog', 'marketing', 'text', 'Announcement link', 'Optional link for the announcement.'],

            ['integrations.ga4', '', 'integrations', 'text', 'Google Analytics 4 ID', 'Example: G-XXXXXXXXXX. Leave empty to disable.'],
            ['integrations.gtm', '', 'integrations', 'text', 'Google Tag Manager ID', 'Example: GTM-XXXXXXX. Leave empty to disable.'],
            ['integrations.plausible_domain', '', 'integrations', 'text', 'Plausible domain', 'Example: mira.dev. Leave empty to disable.'],

            ['social.twitter', 'https://x.com/miradev', 'social', 'text', 'Twitter/X URL', 'Used in structured data.'],
            ['social.github', 'https://github.com/lazytown', 'social', 'text', 'GitHub URL', 'Used in structured data.'],
            ['social.linkedin', '', 'social', 'text', 'LinkedIn URL', 'Used in structured data.'],

            ['email.from_address', 'notifications@mira.local', 'email', 'text', 'From address', 'Sender for transactional email.'],
            ['email.from_name', 'Mira', 'email', 'text', 'From name', 'Sender name for transactional email.'],

            ['security.admin_ip_allowlist_note', 'Configure ADMIN_ALLOWED_IPS in .env to restrict the admin host by IP or CIDR range. This is enforced before authentication.', 'security', 'textarea', 'Admin IP allowlist', 'Read-only guidance. The allowlist is environment configuration, not database content.'],
        ];

        foreach ($settings as $i => [$key, $value, $group, $type, $label, $description]) {
            Setting::query()->firstOrCreate(['key' => $key], [
                'value' => $value,
                'group' => $group,
                'type' => $type,
                'label' => $label,
                'description' => $description,
                'is_public' => in_array($group, ['general', 'seo', 'marketing', 'social', 'integrations', 'developers'], true),
                'sort' => $i,
            ]);
        }
    }

    protected function seedMenus(): void
    {
        $menus = [
            [
                'key' => 'header', 'name' => 'Header navigation', 'location' => 'header',
                'items' => [
                    ['label' => 'Product', 'url' => '#product', 'enabled' => true],
                    ['label' => 'Delivery', 'url' => '#delivery', 'enabled' => true],
                    ['label' => 'Developers', 'url' => '#developers', 'enabled' => true],
                    ['label' => 'Pricing', 'url' => '/pricing', 'enabled' => true],
                    ['label' => 'Docs', 'url' => 'page:docs', 'enabled' => true],
                    ['label' => 'Status', 'url' => 'page:status', 'enabled' => true],
                ],
            ],
            [
                'key' => 'footer-product', 'name' => 'Footer — Product', 'location' => 'footer',
                'items' => [
                    ['label' => 'Features', 'url' => 'page:features', 'enabled' => true],
                    ['label' => 'Pricing', 'url' => 'page:pricing', 'enabled' => true],
                    ['label' => 'Changelog', 'url' => 'page:changelog', 'enabled' => true],
                    ['label' => 'Status', 'url' => 'page:status', 'enabled' => true],
                ],
            ],
            [
                'key' => 'footer-developers', 'name' => 'Footer — Developers', 'location' => 'footer',
                'items' => [
                    ['label' => 'Documentation', 'url' => 'page:docs', 'enabled' => true],
                    ['label' => 'API reference', 'url' => 'page:docs', 'enabled' => true],
                    ['label' => 'Security', 'url' => 'page:security', 'enabled' => true],
                    ['label' => 'System status', 'url' => 'page:status', 'enabled' => true],
                ],
            ],
            [
                'key' => 'footer-company', 'name' => 'Footer — Company', 'location' => 'footer',
                'items' => [
                    ['label' => 'About', 'url' => 'page:about', 'enabled' => true],
                    ['label' => 'Contact', 'url' => 'page:contact', 'enabled' => true],
                    ['label' => 'Privacy', 'url' => 'page:privacy', 'enabled' => true],
                    ['label' => 'Terms', 'url' => 'page:terms', 'enabled' => true],
                ],
            ],
        ];

        foreach ($menus as $menu) {
            Menu::query()->firstOrCreate(['key' => $menu['key']], array_merge($menu, ['is_active' => true]));
        }
    }

    protected function seedDemoData(User $user, array $projects, Admin $admin): void
    {
        /** @var Project $primary */
        $primary = $projects[0];

        $devices = [
            ['web', 'Chrome 131 · macOS 15', 'Web Push'],
            ['web', 'Chrome 131 · Windows 11', 'Web Push'],
            ['web', 'Safari 18 · macOS 15', 'Web Push'],
            ['web', 'Firefox 133 · Ubuntu 24.04', 'Web Push'],
            ['web', 'Edge 131 · Windows 11', 'Web Push'],
            ['android', 'Pixel 9 · Android 15', 'FCM'],
            ['android', 'Galaxy S24 · Android 14', 'FCM'],
            ['android', 'OnePlus 12 · Android 14', 'FCM'],
            ['ios', 'iPhone 16 Pro · iOS 18.1', 'APNs'],
            ['ios', 'iPhone 13 · iOS 17.7', 'APNs'],
        ];
        $countries = ['United States', 'Germany', 'India', 'United Kingdom', 'Brazil', 'Canada', 'Netherlands', 'Japan'];

        foreach ($projects as $pIndex => $project) {
            if ($project->subscribers()->exists()) {
                continue;
            }

            $total = $pIndex === 0 ? 260 : ($pIndex === 1 ? 36 : 22);

            for ($i = 0; $i < $total; $i++) {
                $device = $devices[mt_rand(0, count($devices) - 1)];
                $roll = mt_rand(1, 100);
                $status = $roll <= 88 ? 'active' : ($roll <= 94 ? 'expired' : ($roll <= 98 ? 'unsubscribed' : 'pending'));
                $subscribed = now()->subDays(mt_rand(1, 120))->subMinutes(mt_rand(0, 1439));

                Subscriber::query()->create([
                    'project_id' => $project->id,
                    'external_id' => 'sub_'.strtoupper(Str::random(12)),
                    'platform' => $device[0],
                    'device' => $device[1],
                    'provider' => $device[2],
                    'country' => $countries[mt_rand(0, count($countries) - 1)],
                    'locale' => 'en',
                    'endpoint' => 'p256dh:'.Str::random(24),
                    'status' => $status,
                    'tags' => $device[0] === 'web' ? ['web', 'newsletter'] : [$device[0]],
                    'source' => 'dashboard',
                    'notifications_count' => mt_rand(0, 96),
                    'subscribed_at' => $subscribed,
                    'last_seen_at' => now()->subMinutes(mt_rand(0, 60 * 24 * 14)),
                    'created_at' => $subscribed,
                ]);
            }

            for ($d = 89; $d >= 0; $d--) {
                $date = now()->subDays($d);
                $base = $pIndex === 0 ? mt_rand(480, 950) : mt_rand(20, 180);
                $failed = mt_rand(0, max(1, (int) round($base * 0.02)));
                UsageDaily::query()->updateOrCreate(
                    ['project_id' => $project->id, 'date' => $date->copy()->startOfDay()],
                    [
                        'units' => $d === 0 ? 812 : $base,
                        'accepted' => $d === 0 ? 802 : $base - $failed,
                        'failed' => $d === 0 ? 10 : $failed,
                        'notifications_count' => $d === 0 ? 3 : mt_rand(1, 6),
                    ]
                );
            }
        }

        if (! $primary->notifications()->exists()) {
            $titles = [
                ['Weekly digest · Nov 9', '3 new updates in your workspace this week.', 'https://app.acme.dev/digest', 'completed', 840, 836, 4, 'Web Push', 'Segment: Active web', 42],
                ['Your trial ends in 3 days', 'Upgrade to keep your projects running without interruption.', 'https://app.acme.dev/billing', 'completed', 128, 121, 7, 'Web Push', 'Segment: Trial ending', 190],
                ['Deploy succeeded', 'acme/api v2.14.0 deployed to production in 48s.', 'https://app.acme.dev/deploys/4821', 'processing', 1, 1, 0, 'Web Push', 'Individual subscriber', 260],
                ['Security alert: new sign-in', 'A new device signed in from Berlin, DE. If this was you, no action is needed.', 'https://app.acme.dev/security', 'completed', 24, 24, 0, 'Web Push', 'Segment: Admins', 410],
                ['New dashboard is live', 'Charts, delivery logs and API keys now live in one place.', 'https://acme.dev/changelog', 'completed', 171, 168, 3, 'Web Push', 'All subscribers', 1520],
                ['Payment received', 'Your receipt for November is ready to download.', 'https://app.acme.dev/receipts/1109', 'failed', 31, 27, 4, 'Android · FCM', 'Segment: Paying teams', 1600],
                ['Comment on “Billing migration”', 'Ava replied to your thread.', 'https://app.acme.dev/inbox', 'completed', 1, 1, 0, 'iOS · APNs', 'Individual subscriber', 2900],
                ['Scheduled maintenance · Nov 12', 'The API will be read-only for 10 minutes starting 02:00 UTC.', 'https://status.acme.dev', 'completed', 169, 167, 2, 'Web Push', 'All subscribers', 4300],
                ['Your weekly report is ready', 'Open the report to see delivery performance for your projects.', 'https://app.acme.dev/reports/weekly', 'queued', 46, 0, 0, 'Web Push', 'Segment: Growth plans', 5900],
                ['Invite accepted', 'Sam joined Acme Production as a developer.', 'https://app.acme.dev/team', 'completed', 24, 24, 0, 'Web Push', 'Segment: Admins', 7300],
                ['Weekend flash sale', '30% off annual plans until Monday. Use code WEEKEND30.', 'https://acme.dev/pricing', 'completed', 120, 117, 3, 'Android · FCM', 'Segment: Free plans', 8900],
                ['API key expiring soon', 'The key “Legacy worker” expires in 7 days.', 'https://app.acme.dev/settings/keys', 'completed', 12, 12, 0, 'Web Push', 'Segment: Admins', 10100],
            ];

            $notifications = [];
            foreach ($titles as $i => [$title, $body, $url, $status, $total, $accepted, $failed, $platform, $audience, $minutes]) {
                $notifications[] = Notification::query()->create([
                    'project_id' => $primary->id,
                    'uuid' => 'ntf_'.strtoupper(Str::random(12)),
                    'title' => $title,
                    'body' => $body,
                    'url' => $url,
                    'status' => $status,
                    'target_type' => str_contains($audience, 'Segment') ? 'segment' : (str_contains($audience, 'Individual') ? 'individual' : 'all'),
                    'audience' => $audience,
                    'platforms' => [$platform],
                    'total' => $total,
                    'accepted' => $accepted,
                    'failed' => $failed,
                    'pending' => $status === 'queued' ? $total : 0,
                    'idempotency_key' => $i === 0 ? 'digest-2026-11-09' : null,
                    'created_at' => now()->subMinutes($minutes),
                    'started_at' => now()->subMinutes($minutes),
                    'completed_at' => in_array($status, ['completed', 'failed'], true) ? now()->subMinutes(max(0, $minutes - 2)) : null,
                    'created_by' => $user->id,
                ]);
            }

            $subscribers = $primary->subscribers()->limit(80)->get();
            $statuses = ['accepted', 'accepted', 'accepted', 'accepted', 'accepted', 'accepted', 'accepted', 'failed', 'pending', 'expired'];
            foreach ($notifications as $nIndex => $notification) {
                foreach ($subscribers->take(10) as $sIndex => $subscriber) {
                    $status = $statuses[($nIndex + $sIndex) % count($statuses)];
                    Delivery::query()->create([
                        'notification_id' => $notification->id,
                        'subscriber_id' => $subscriber->id,
                        'platform' => $subscriber->platform,
                        'provider' => $subscriber->provider,
                        'status' => $status,
                        'provider_message_id' => 'msg_'.Str::lower(Str::random(16)),
                        'error_code' => $status === 'failed' ? 'UNREGISTERED' : null,
                        'error_message' => $status === 'failed' ? 'Token unregistered (FCM)' : null,
                        'attempts' => $status === 'failed' ? 3 : ($status === 'pending' ? 0 : 1),
                        'accepted_at' => $status === 'accepted' ? now()->subMinutes(mt_rand(1, 200)) : null,
                        'failed_at' => $status === 'failed' ? now()->subMinutes(mt_rand(1, 200)) : null,
                        'created_at' => now()->subMinutes(mt_rand(1, 400)),
                    ]);
                }
            }
        }

        if (! $primary->apiKeys()->exists()) {
            $keySpecs = [
                ['Production server', 'secret', 'live', ['notifications:send', 'notifications:read', 'subscribers:read', 'subscribers:write', 'usage:read'], 190, 2, null],
                ['Web frontend', 'publishable', 'live', ['subscribers:write'], 190, 6, null],
                ['Staging server', 'secret', 'test', ['notifications:send', 'notifications:read', 'subscribers:read', 'subscribers:write', 'webhooks:manage'], 96, 48, 90],
                ['Legacy worker', 'secret', 'live', ['notifications:send', 'usage:read'], 365, 92000, -7],
            ];

            foreach ($keySpecs as [$name, $type, $env, $scopes, $createdDays, $usedMinutes, $expiresDays]) {
                $plain = ($type === 'publishable' ? 'mira_pk_' : 'mira_sk_').$env.'_'.Str::random(40);
                $key = ApiKey::query()->create([
                    'project_id' => $primary->id,
                    'name' => $name,
                    'type' => $type,
                    'environment' => $env,
                    'key_prefix' => substr($plain, 0, 18).'…'.substr($plain, -4),
                    'key_hash' => hash('sha256', $plain),
                    'scopes' => $scopes,
                    'last_used_at' => now()->subMinutes($usedMinutes),
                    'expires_at' => $expiresDays === null ? null : now()->addDays($expiresDays),
                    'revoked_at' => $name === 'Legacy worker' ? now()->subDays(30) : null,
                    'created_at' => now()->subDays($createdDays),
                ]);
            }
        }

        if (! $primary->webhooks()->exists()) {
            $hooks = [
                ['https://api.acme.dev/hooks/mira', 'Production event relay', 'live', ['notification.queued', 'notification.accepted', 'notification.failed', 'notification.completed', 'subscriber.created', 'subscriber.expired', 'quota.warning', 'quota.exceeded'], true],
                ['https://hooks.acme.dev/staging/mira', 'Staging integration tests', 'test', ['notification.completed', 'notification.failed', 'subscriber.created'], true],
                ['https://old.acme.dev/webhook', 'Legacy endpoint — disabled after repeated 404s', 'live', ['notification.completed'], false],
            ];

            foreach ($hooks as $i => [$url, $description, $env, $events, $active]) {
                $hook = Webhook::query()->create([
                    'project_id' => $primary->id,
                    'url' => $url,
                    'description' => $description,
                    'environment' => $env,
                    'secret' => Token::webhookSecret(),
                    'events' => $events,
                    'is_active' => $active,
                    'last_response_code' => $active ? 200 : 404,
                    'last_triggered_at' => now()->subMinutes($i * 20 + 3),
                ]);

                for ($d = 0; $d < 4; $d++) {
                    WebhookDelivery::query()->create([
                        'webhook_id' => $hook->id,
                        'event' => $events[$d % count($events)],
                        'payload' => ['demo' => true],
                        'status' => $d === 3 ? 'failed' : 'delivered',
                        'response_code' => $d === 3 ? 503 : 200,
                        'attempts' => $d === 3 ? 4 : 1,
                        'duration_ms' => mt_rand(70, 300),
                        'delivered_at' => $d === 3 ? null : now()->subMinutes($d * 12 + 3),
                        'created_at' => now()->subMinutes($d * 12 + 3),
                    ]);
                }
            }
        }

        if (AuditLog::query()->count() === 0) {
            AuditLog::query()->create([
                'admin_id' => $admin->id,
                'action' => 'system.installed',
                'description' => 'Mira CMS installed and demo content seeded.',
                'ip_address' => '127.0.0.1',
                'created_at' => now()->subDay(),
            ]);
        }
    }
}
