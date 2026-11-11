<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Page;
use App\Models\Project;
use App\Support\Token;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiraTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_public_home_renders_with_seo_metadata(): void
    {
        $response = $this->get('http://mira.localhost/');

        $response->assertOk();
        $response->assertSee('Push notifications', false);
        $response->assertSee('<link rel="canonical"', false);
        $response->assertSee('application/ld+json', false);
    }

    public function test_admin_host_only_answers_admin_routes(): void
    {
        $this->get('http://mira.localhost/pages')->assertNotFound();
        $this->get('http://admin.mira.localhost/pricing')->assertNotFound();
        $this->get('http://admin.mira.localhost/app')->assertNotFound();
        $this->get('http://admin.mira.localhost/v1/health')->assertNotFound();
        $this->get('http://admin.mira.localhost/login')->assertOk();
    }

    public function test_renaming_a_handle_creates_a_permanent_redirect(): void
    {
        $admin = Admin::query()->firstOrFail();
        $this->actingAs($admin, 'admin');

        $payload = [
            'key' => 'test-page',
            'name' => 'Test page',
            'path' => 'test-page',
            'template' => 'default',
            'title' => 'Test page',
            'content' => '<p>Hello.</p>',
            'is_published' => '1',
            'in_sitemap' => '1',
            'sort' => '50',
            'robots' => 'index,follow',
            'twitter_card' => 'summary_large_image',
        ];

        $this->post('http://admin.mira.localhost/pages', $payload)->assertRedirect();
        $page = Page::query()->where('key', 'test-page')->firstOrFail();
        $this->get('http://mira.localhost/test-page')->assertOk();

        $this->put("http://admin.mira.localhost/pages/{$page->id}", array_merge($payload, [
            'path' => 'test-page-v2',
        ]))->assertRedirect();

        $old = $this->get('http://mira.localhost/test-page');
        $old->assertStatus(301);
        $old->assertRedirect('http://mira.localhost/test-page-v2');
        $this->get('http://mira.localhost/test-page-v2')->assertOk();
    }

    public function test_api_key_auth_and_usage_endpoint(): void
    {
        $project = Project::query()->firstOrFail();
        [$key, $plain] = Token::issue($project, 'Test key', 'secret', 'test', ['usage:read']);

        $this->getJson('http://mira.localhost/v1/usage', [
            'Authorization' => 'Bearer '.$plain,
        ])->assertOk()->assertJsonPath('data.limit', 1000);

        $this->getJson('http://mira.localhost/v1/usage')->assertUnauthorized();

        $key->update(['revoked_at' => now()]);
        $this->getJson('http://mira.localhost/v1/usage', [
            'Authorization' => 'Bearer '.$plain,
        ])->assertUnauthorized();
    }
}
