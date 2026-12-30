<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitePricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_landing_pricing_is_dynamic_and_respects_visibility_flags(): void
    {
        $growth = Plan::query()->where('slug', 'growth')->firstOrFail();
        $scale = Plan::query()->where('slug', 'scale')->firstOrFail();

        $growth->update([
            'name' => 'Launch',
            'price' => 2500,
            'yearly_price' => 25000,
            'description' => 'Launch plan description',
        ]);
        $scale->update(['name' => 'Hidden Scale', 'show_on_landing' => false]);

        Plan::query()->create([
            'slug' => 'starter',
            'name' => 'Starter',
            'description' => 'Starter plan description',
            'price' => 500,
            'yearly_price' => 5000,
            'currency' => 'USD',
            'daily_limit' => 5000,
            'features' => ['Starter feature'],
            'is_active' => true,
            'is_default' => false,
            'show_on_landing' => true,
            'show_on_pricing' => false,
            'sort' => 3,
        ]);

        Plan::query()->create([
            'slug' => 'inactive',
            'name' => 'Inactive Plan',
            'price' => 900,
            'currency' => 'USD',
            'daily_limit' => 9000,
            'is_active' => false,
            'show_on_landing' => true,
            'show_on_pricing' => true,
            'sort' => 4,
        ]);

        $this->get('http://mira.localhost/')
            ->assertOk()
            ->assertSee('Launch')
            ->assertSee('$25.00')
            ->assertSee('Launch plan description')
            ->assertSee('Starter')
            ->assertSee('Starter feature')
            ->assertDontSee('Hidden Scale')
            ->assertDontSee('Hidden Scale description')
            ->assertDontSee('Inactive Plan')
            ->assertSee('justify-center', false);

        // The old hardcoded demo price and landing copy must be gone.
        $this->get('http://mira.localhost/')->assertDontSee('$19');
    }

    public function test_pricing_page_uses_pricing_visibility_and_clears_stale_content(): void
    {
        $pricing = Page::query()->where('key', 'pricing')->firstOrFail();
        $this->assertSame('pricing', $pricing->template);
        $this->assertSame('', (string) $pricing->content);

        $growth = Plan::query()->where('slug', 'growth')->firstOrFail();
        $scale = Plan::query()->where('slug', 'scale')->firstOrFail();
        $growth->update(['name' => 'Growth Pricing Only', 'show_on_pricing' => true, 'show_on_landing' => false]);
        $scale->update(['name' => 'Scale Landing Only', 'show_on_landing' => true, 'show_on_pricing' => false]);

        $this->get('http://mira.localhost/pricing')
            ->assertOk()
            ->assertSee('Growth Pricing Only')
            ->assertSee('$19.00')
            ->assertDontSee('Scale Landing Only')
            ->assertDontSee('$29')
            ->assertDontSee('Custom')
            ->assertSee('justify-center', false);
    }

    public function test_mobile_navigation_has_shared_toggle_markup_and_no_split_alpine_scope(): void
    {
        $html = $this->get('http://mira.localhost/')->assertOk()->getContent();

        $this->assertStringContainsString('data-mobile-nav-toggle', $html);
        $this->assertStringContainsString('data-mobile-nav', $html);
        $this->assertStringContainsString('aria-controls="mobile-nav"', $html);
        $this->assertStringContainsString('id="mobile-nav"', $html);
        $this->assertStringNotContainsString('x-data="{ open: false }"', $html);
    }

    public function test_simulated_demo_checkout_routes_and_view_are_removed(): void
    {
        $this->get('http://mira.localhost/payments/demo/anything')->assertNotFound();
        // Only the GET catch-all page route remains, so POST is not routed.
        $this->post('http://mira.localhost/payments/demo/anything')->assertStatus(405);
        $this->assertFalse(view()->exists('payments.demo'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('payments.demo'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('payments.demo.complete'));
    }
}
