<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Refund;
use App\Support\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class BillingAdminTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    protected function admin(): Admin
    {
        return Admin::query()->firstOrFail();
    }

    public function test_admin_billing_pages_require_admin_authentication(): void
    {
        $this->get('http://admin.mira.localhost/billing/plans')
            ->assertRedirect('http://admin.mira.localhost/login');
        $this->get('http://admin.mira.localhost/billing/gateways')
            ->assertRedirect('http://admin.mira.localhost/login');
        $this->get('http://admin.mira.localhost/billing/payments')
            ->assertRedirect('http://admin.mira.localhost/login');

        $user = $this->makeUser();
        $this->actingAs($user)
            ->get('http://admin.mira.localhost/billing/plans')
            ->assertRedirect('http://admin.mira.localhost/login');
    }

    public function test_admin_can_view_billing_pages(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');

        $this->get('http://admin.mira.localhost/billing/plans')
            ->assertOk()
            ->assertSee('Plans')
            ->assertSee('Growth');
        $this->get('http://admin.mira.localhost/billing/plans/create')->assertOk();
        $growth = $this->growthPlan();
        $this->get("http://admin.mira.localhost/billing/plans/{$growth->id}/edit")
            ->assertOk()
            ->assertSee('Growth');

        $this->get('http://admin.mira.localhost/billing/gateways')
            ->assertOk()
            ->assertSee('Stripe')
            ->assertSee('bKash');
        $stripe = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();
        $this->get("http://admin.mira.localhost/billing/gateways/{$stripe->id}/edit")
            ->assertOk()
            ->assertSee('Webhook signing secret');

        // A paid payment with a full history renders index, show and invoice views.
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan);
        app(PaymentService::class)->applyGatewayResult($payment, [
            'status' => 'paid',
            'gateway_payment_id' => 'pi_admin_show',
            'amount' => 1900,
            'currency' => 'USD',
        ]);

        $this->get('http://admin.mira.localhost/billing/payments')
            ->assertOk()
            ->assertSee($payment->reference)
            ->assertSee('USD collected');
        $this->get("http://admin.mira.localhost/billing/payments/{$payment->uuid}")
            ->assertOk()
            ->assertSee($payment->reference)
            ->assertSee($user->email);
        $this->get("http://admin.mira.localhost/billing/payments/{$payment->uuid}/invoice")
            ->assertOk()
            ->assertSee($payment->invoice->number);
    }

    public function test_admin_can_create_update_toggle_and_delete_plans(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');

        $this->post('http://admin.mira.localhost/billing/plans', [
            'name' => 'Business',
            'slug' => 'business',
            'description' => 'For teams',
            'currency' => 'eur',
            'price' => '29.50',
            'yearly_price' => '295',
            'daily_limit' => '250000',
            'features' => "Unlimited projects\nPriority support",
            'sort' => '5',
            'is_active' => '1',
            'show_on_landing' => '1',
            'show_on_pricing' => '1',
        ])->assertRedirect('http://admin.mira.localhost/billing/plans');

        $plan = Plan::query()->where('slug', 'business')->firstOrFail();
        $this->assertSame(2950, $plan->price);
        $this->assertSame(29500, $plan->yearly_price);
        $this->assertSame('EUR', $plan->currency);
        $this->assertSame(250000, $plan->daily_limit);
        $this->assertSame(['Unlimited projects', 'Priority support'], $plan->features);
        $this->assertTrue($plan->is_active);
        $this->assertTrue($plan->show_on_landing);
        $this->assertTrue($plan->show_on_pricing);
        $this->assertTrue(AuditLog::query()->where('action', 'plan.created')->exists());

        // The default fallback plan must be free.
        $this->from('http://admin.mira.localhost/billing/plans/create')
            ->post('http://admin.mira.localhost/billing/plans', [
                'name' => 'Bad default',
                'slug' => 'bad-default',
                'currency' => 'USD',
                'price' => '10',
                'daily_limit' => '1000',
                'is_active' => '1',
                'is_default' => '1',
            ])
            ->assertSessionHasErrors('is_default');
        $this->assertFalse(Plan::query()->where('slug', 'bad-default')->exists());

        $this->put("http://admin.mira.localhost/billing/plans/{$plan->id}", [
            'name' => 'Business Plus',
            'slug' => 'business',
            'currency' => 'EUR',
            'price' => '39',
            'yearly_price' => '',
            'daily_limit' => '300000',
            'is_active' => '1',
            'show_on_landing' => '1',
        ])->assertRedirect('http://admin.mira.localhost/billing/plans');

        $plan->refresh();
        $this->assertSame('Business Plus', $plan->name);
        $this->assertSame(3900, $plan->price);
        $this->assertNull($plan->yearly_price);
        $this->assertSame(3900 * 12, $plan->priceFor('year'));
        $this->assertTrue($plan->show_on_landing);
        $this->assertFalse($plan->show_on_pricing);

        // Promoting a paid plan to default is rejected.
        $this->from("http://admin.mira.localhost/billing/plans/{$plan->id}/edit")
            ->put("http://admin.mira.localhost/billing/plans/{$plan->id}", [
                'name' => 'Business Plus',
                'slug' => 'business',
                'currency' => 'EUR',
                'price' => '39',
                'daily_limit' => '300000',
                'is_active' => '1',
                'is_default' => '1',
            ])
            ->assertSessionHasErrors('is_default');

        $free = $this->freePlan();
        $this->from('http://admin.mira.localhost/billing/plans')
            ->delete("http://admin.mira.localhost/billing/plans/{$free->id}")
            ->assertSessionHas('error');
        $this->from('http://admin.mira.localhost/billing/plans')
            ->post("http://admin.mira.localhost/billing/plans/{$free->id}/toggle")
            ->assertSessionHas('error');
        $this->assertTrue($free->fresh()->is_active);

        // A plan with payment history cannot be deleted, only disabled.
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan);
        $this->from('http://admin.mira.localhost/billing/plans')
            ->delete("http://admin.mira.localhost/billing/plans/{$plan->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($plan->fresh());

        $this->post("http://admin.mira.localhost/billing/plans/{$plan->id}/toggle")->assertRedirect();
        $this->assertFalse($plan->fresh()->is_active);

        $unused = Plan::query()->create([
            'slug' => 'temp', 'name' => 'Temp', 'price' => 500, 'currency' => 'USD',
            'daily_limit' => 5000, 'is_active' => true, 'is_default' => false, 'sort' => 9,
        ]);
        $this->delete("http://admin.mira.localhost/billing/plans/{$unused->id}")
            ->assertRedirect('http://admin.mira.localhost/billing/plans');
        $this->assertNull(Plan::query()->find($unused->id));
        $this->assertSame($payment->id, Payment::query()->firstOrFail()->id);
    }

    public function test_admin_gateway_configuration_encrypts_and_preserves_secrets(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');
        $stripe = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();

        $this->put("http://admin.mira.localhost/billing/gateways/{$stripe->id}", [
            'name' => 'Stripe Live',
            'mode' => 'live',
            'currency' => 'usd',
            'exchange_rate' => '1.25',
            'is_enabled' => '1',
            'credentials' => [
                'secret_key' => 'sk_live_real_secret',
                'publishable_key' => 'pk_live_public',
                'webhook_secret' => 'whsec_real_secret',
            ],
        ])->assertRedirect('http://admin.mira.localhost/billing/gateways');

        $stripe->refresh();
        $this->assertSame('Stripe Live', $stripe->name);
        $this->assertSame('live', $stripe->mode);
        $this->assertSame('USD', $stripe->currency);
        $this->assertTrue($stripe->is_enabled);
        $this->assertSame('sk_live_real_secret', $stripe->credentials['secret_key']);
        $this->assertSame('whsec_real_secret', $stripe->credentials['webhook_secret']);

        $raw = DB::table('payment_gateways')->where('id', $stripe->id)->value('credentials');
        $this->assertStringNotContainsString('sk_live_real_secret', (string) $raw);
        $this->assertStringNotContainsString('whsec_real_secret', (string) $raw);
        $this->assertTrue(AuditLog::query()->where('action', 'payment_gateway.updated')->exists());

        // Write-only secrets are kept when the submitted field is blank.
        $this->put("http://admin.mira.localhost/billing/gateways/{$stripe->id}", [
            'name' => 'Stripe Live',
            'mode' => 'live',
            'currency' => 'USD',
            'exchange_rate' => '1.25',
            'is_enabled' => '1',
            'credentials' => [
                'secret_key' => '',
                'publishable_key' => 'pk_live_updated',
                'webhook_secret' => '',
            ],
        ])->assertRedirect('http://admin.mira.localhost/billing/gateways');

        $stripe->refresh();
        $this->assertSame('sk_live_real_secret', $stripe->credentials['secret_key']);
        $this->assertSame('whsec_real_secret', $stripe->credentials['webhook_secret']);
        $this->assertSame('pk_live_updated', $stripe->credentials['publishable_key']);

        // Unsupported currency is rejected.
        $razorpay = PaymentGateway::query()->where('code', 'razorpay')->firstOrFail();
        $this->from("http://admin.mira.localhost/billing/gateways/{$razorpay->id}/edit")
            ->put("http://admin.mira.localhost/billing/gateways/{$razorpay->id}", [
                'name' => 'Razorpay',
                'mode' => 'sandbox',
                'currency' => 'USD',
                'exchange_rate' => '1',
                'credentials' => $this->defaultCredentials('razorpay'),
            ])
            ->assertSessionHasErrors('currency');
        $this->assertSame('INR', $razorpay->fresh()->currency);

        // Required credentials must be present before enabling.
        $paystack = PaymentGateway::query()->where('code', 'paystack')->firstOrFail();
        $this->from("http://admin.mira.localhost/billing/gateways/{$paystack->id}/edit")
            ->put("http://admin.mira.localhost/billing/gateways/{$paystack->id}", [
                'name' => 'Paystack',
                'mode' => 'sandbox',
                'currency' => 'NGN',
                'exchange_rate' => '1',
                'is_enabled' => '1',
                'credentials' => ['secret_key' => ''],
            ])
            ->assertSessionHasErrors('credentials');
        $this->assertFalse($paystack->fresh()->is_enabled);

        // Toggle refuses to enable an unconfigured gateway and allows disabling a configured one.
        $this->from('http://admin.mira.localhost/billing/gateways')
            ->post("http://admin.mira.localhost/billing/gateways/{$paystack->id}/toggle")
            ->assertSessionHas('error');
        $this->assertFalse($paystack->fresh()->is_enabled);

        $this->post("http://admin.mira.localhost/billing/gateways/{$stripe->id}/toggle")->assertRedirect();
        $this->assertFalse($stripe->fresh()->is_enabled);
        $this->post("http://admin.mira.localhost/billing/gateways/{$stripe->id}/toggle")->assertRedirect();
        $this->assertTrue($stripe->fresh()->is_enabled);
    }

    public function test_stripe_gateway_validation_rejects_webhook_urls_and_mode_mismatches(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');
        $stripe = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();

        $payload = [
            'name' => 'Stripe',
            'mode' => 'sandbox',
            'currency' => 'USD',
            'exchange_rate' => '1',
            'is_enabled' => '1',
        ];

        // Pasting the webhook URL into the signing secret field is rejected.
        $this->from("http://admin.mira.localhost/billing/gateways/{$stripe->id}/edit")
            ->put("http://admin.mira.localhost/billing/gateways/{$stripe->id}", $payload + [
                'credentials' => [
                    'secret_key' => 'sk_test_51MiraSecret',
                    'publishable_key' => 'pk_test_51MiraPublic',
                    'webhook_secret' => 'http://192.168.1.100:8000/payments/webhook/stripe',
                ],
            ])
            ->assertSessionHasErrors('credentials');
        $this->assertSame([], $stripe->fresh()->credentials ?? []);

        // Sandbox keys cannot be saved while the gateway is in live mode.
        $this->from("http://admin.mira.localhost/billing/gateways/{$stripe->id}/edit")
            ->put("http://admin.mira.localhost/billing/gateways/{$stripe->id}", array_merge($payload, ['mode' => 'live']) + [
                'credentials' => [
                    'secret_key' => 'sk_test_51MiraSecret',
                    'publishable_key' => 'pk_test_51MiraPublic',
                    'webhook_secret' => 'whsec_mira_signing_secret',
                ],
            ])
            ->assertSessionHasErrors('credentials');
        $this->assertSame([], $stripe->fresh()->credentials ?? []);

        // Valid sandbox credentials save normally.
        $this->put("http://admin.mira.localhost/billing/gateways/{$stripe->id}", $payload + [
            'credentials' => [
                'secret_key' => 'sk_test_51MiraSecret',
                'publishable_key' => 'pk_test_51MiraPublic',
                'webhook_secret' => 'whsec_mira_signing_secret',
            ],
        ])->assertRedirect('http://admin.mira.localhost/billing/gateways');
        $this->assertSame('whsec_mira_signing_secret', $stripe->fresh()->credentials['webhook_secret']);

        // Existing bad data is flagged on the edit page without revealing secrets.
        $stripe->forceFill(['credentials' => [
            'secret_key' => 'sk_test_51MiraSecret',
            'webhook_secret' => 'https://example.com/payments/webhook/stripe',
        ]])->save();

        $this->get("http://admin.mira.localhost/billing/gateways/{$stripe->id}/edit")
            ->assertOk()
            ->assertSee('Stored credentials need attention')
            ->assertSee('Webhook signing secret looks like a URL')
            ->assertDontSee('sk_test_51MiraSecret')
            ->assertDontSee('https://example.com/payments/webhook/stripe');
    }

    public function test_admin_can_refund_and_reconcile_payments_via_billing_endpoints(): void
    {
        $gateway = $this->enableGateway('stripe');
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');

        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();

        $paid = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_payment_id' => 'pi_admin_refund',
        ]);
        app(PaymentService::class)->applyGatewayResult($paid, [
            'status' => 'paid',
            'amount' => 1900,
            'currency' => 'USD',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_admin_1', 'status' => 'succeeded'], 200),
        ]);

        $this->post("http://admin.mira.localhost/billing/payments/{$paid->uuid}/refund", [
            'amount' => '5.00',
            'reason' => 'Goodwill',
        ])->assertRedirect("http://admin.mira.localhost/billing/payments/{$paid->uuid}");

        $refund = Refund::query()->where('payment_id', $paid->id)->firstOrFail();
        $this->assertSame('completed', $refund->status);
        $this->assertSame(500, $refund->amount);
        $this->assertSame('partially_refunded', $paid->fresh()->status);
        $this->assertSame(500, $paid->fresh()->refunded_amount);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.refunded')->exists());

        // Refunding more than the remaining balance is rejected with an error flash.
        Http::fake([
            'https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_admin_2', 'status' => 'succeeded'], 200),
        ]);
        $this->from("http://admin.mira.localhost/billing/payments/{$paid->uuid}")
            ->post("http://admin.mira.localhost/billing/payments/{$paid->uuid}/refund", [
                'amount' => '500.00',
            ])
            ->assertSessionHas('error');
        $this->assertSame(500, $paid->fresh()->refunded_amount);
        $this->assertSame(1, Refund::query()->where('payment_id', $paid->id)->count());

        // Reconcile a pending payment from the gateway.
        $pending = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_order_id' => 'cs_admin_reconcile',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_admin_reconcile' => Http::response([
                'id' => 'cs_admin_reconcile',
                'status' => 'complete',
                'payment_status' => 'paid',
                'currency' => 'usd',
                'amount_total' => 1900,
                'payment_intent' => 'pi_admin_reconcile',
                'metadata' => ['payment_reference' => $pending->reference],
            ], 200),
        ]);

        $this->post("http://admin.mira.localhost/billing/payments/{$pending->uuid}/reconcile")
            ->assertRedirect();
        $this->assertSame('paid', $pending->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.reconciled')->exists());
    }
}
