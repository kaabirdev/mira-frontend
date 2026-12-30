<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Models\Subscription;
use App\Support\CronRunner;
use App\Support\Payments\GatewayException;
use App\Support\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class BillingFlowTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_billing_seed_data_is_installed_with_encrypted_gateway_credentials(): void
    {
        $this->assertSame(3, \App\Models\Plan::query()->count());
        $this->assertSame(7, PaymentGateway::query()->count());
        $this->assertTrue(PaymentGateway::query()->where('code', 'stripe')->firstOrFail()->is_enabled === false);
        $this->assertSame(0, PaymentGateway::query()->where('is_enabled', true)->count());

        $free = $this->freePlan();
        $this->assertTrue($free->is_default);
        $this->assertTrue($free->isFree());

        $gateway = $this->enableGateway('stripe');
        $this->assertSame('sk_test_mira', $gateway->credentials['secret_key']);

        $raw = DB::table('payment_gateways')->where('id', $gateway->id)->value('credentials');
        $this->assertStringNotContainsString('sk_test_mira', (string) $raw);

        $this->assertSame('INV', mira_setting('billing.invoice_prefix'));
        $this->assertSame('USD', mira_setting('billing.currency'));
    }

    public function test_checkout_creates_pending_payment_with_currency_conversion_and_idempotency(): void
    {
        $gateway = $this->enableGateway('razorpay', null, ['currency' => 'INR', 'exchange_rate' => 83]);
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();

        Http::fake([
            'https://api.razorpay.com/v1/payment_links' => Http::response([
                'id' => 'plink_1',
                'short_url' => 'https://rzp.io/i/abc123',
            ], 200),
        ]);

        $service = app(PaymentService::class);
        $payment = $service->createCheckout($user, $project, $plan, $gateway, 'month', [
            'name' => 'Buyer Name',
            'email' => 'buyer@example.com',
            'phone' => '+8801700000000',
        ], 'idem-key-1');

        $this->assertSame('pending', $payment->status);
        $this->assertSame($plan->priceFor('month'), $payment->base_amount);
        $this->assertSame('USD', $payment->base_currency);
        $this->assertSame(1900 * 83, $payment->amount);
        $this->assertSame('INR', $payment->currency);
        $this->assertSame('plink_1', $payment->gateway_order_id);
        $this->assertSame('https://rzp.io/i/abc123', $payment->metadata['checkout_url']);
        $this->assertSame('buyer@example.com', $payment->customer['email']);

        Http::assertSentCount(1);

        $repeat = $service->createCheckout($user, $project, $plan, $gateway, 'month', [], 'idem-key-1');
        $this->assertSame($payment->id, $repeat->id);
        Http::assertSentCount(1);

        // Reusing the key after the payment left pending is rejected.
        $payment->update(['status' => 'failed']);
        try {
            $service->createCheckout($user, $project, $plan, $gateway, 'month', [], 'idem-key-1');
            $this->fail('Expected a duplicate idempotency key to be rejected.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('already been processed', $e->getMessage());
        }
    }

    public function test_checkout_rejects_invalid_plan_gateway_project_and_currency_inputs(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser('other@example.com');
        $project = $this->makeProject($user);
        $otherProject = $this->makeProject($other, 'Other Project');
        $plan = $this->growthPlan();
        $service = app(PaymentService::class);

        $gateway = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();

        // Disabled gateway.
        try {
            $service->createCheckout($user, $project, $plan, $gateway);
            $this->fail('Disabled gateway should fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('not enabled', $e->getMessage());
        }

        // Enabled but unconfigured.
        $gateway->update(['is_enabled' => true, 'credentials' => []]);
        try {
            $service->createCheckout($user, $project, $plan, $gateway);
            $this->fail('Unconfigured gateway should fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('missing required credentials', $e->getMessage());
        }

        $gateway = $this->enableGateway('stripe');

        // Free plan.
        try {
            $service->createCheckout($user, $project, $this->freePlan(), $gateway);
            $this->fail('Free plan should not require payment.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('free', $e->getMessage());
        }

        // Someone else's project.
        try {
            $service->createCheckout($user, $otherProject, $plan, $gateway);
            $this->fail('Foreign project should fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('own projects', $e->getMessage());
        }

        // Inactive plan.
        $inactive = $this->growthPlan();
        $inactive->update(['is_active' => false]);
        try {
            $service->createCheckout($user, $project, $inactive, $gateway);
            $this->fail('Inactive plan should fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('not available', $e->getMessage());
        }

        // Unsupported gateway currency.
        $bad = $this->enableGateway('razorpay', null, ['currency' => 'USD']);
        try {
            $service->createCheckout($user, $project, $plan, $bad);
            $this->fail('Unsupported currency should fail.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('does not support', $e->getMessage());
        }

        // Gateway failure marks the payment failed and records an event.
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response(['error' => ['message' => 'Invalid API key']], 401),
        ]);
        try {
            $service->createCheckout($user, $project, $plan, $gateway, 'month', [], 'failing-key');
            $this->fail('Gateway failure should throw.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('Invalid API key', $e->getMessage());
        }

        $failed = Payment::query()->where('idempotency_key', 'failing-key')->firstOrFail();
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('Invalid API key', $failed->failure_reason);
        $this->assertTrue(PaymentEvent::query()->where('payment_id', $failed->id)->where('event_type', 'checkout.failed')->exists());
    }

    public function test_stripe_checkout_return_confirms_payment_activates_entitlements_and_sends_emails(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $reference = null;

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_1',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_1',
                'status' => 'open',
            ], 200),
            'https://api.stripe.com/v1/checkout/sessions/cs_test_1' => function ($request) use (&$reference) {
                $status = $reference ? 'paid' : 'unpaid';

                return Http::response([
                    'id' => 'cs_test_1',
                    'status' => $status === 'paid' ? 'complete' : 'open',
                    'payment_status' => $status,
                    'currency' => 'usd',
                    'amount_total' => 1900,
                    'payment_intent' => 'pi_test_1',
                    'metadata' => ['payment_reference' => $reference],
                    'client_reference_id' => $reference,
                ], 200);
            },
            'https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_test_1', 'status' => 'succeeded'], 200),
        ]);

        $service = app(PaymentService::class);
        $payment = $service->createCheckout($user, $project, $plan, $gateway, 'month', [], 'flow-key');
        $reference = $payment->reference;

        $this->assertSame('MIR'.now()->format('ymd'), substr($payment->reference, 0, 9));

        // Stripe only substitutes its placeholder when the braces are literal in
        // the request body, not percent-encoded as %7BCHECKOUT_SESSION_ID%7D.
        Http::assertSent(function (ClientRequest $request) {
            if ($request->url() !== 'https://api.stripe.com/v1/checkout/sessions') {
                return false;
            }

            $body = $request->body();

            return str_contains($body, 'session_id%3D{CHECKOUT_SESSION_ID}')
                && ! str_contains($body, '%7BCHECKOUT_SESSION_ID%7D');
        });

        $result = $service->processReturn($payment, \Illuminate\Http\Request::create('/payments/return/stripe', 'GET', [
            'payment' => $payment->reference,
            'session_id' => 'cs_test_1',
        ]));

        $this->assertSame('paid', $result['status']);
        $this->assertStringContainsString('Payment confirmed', $result['message']);

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('pi_test_1', $payment->gateway_payment_id);
        $this->assertNotNull($payment->paid_at);

        $project->refresh();
        $this->assertSame($plan->id, $project->plan_id);
        $this->assertSame('Growth', $project->plan);
        $this->assertSame(50000, $project->daily_limit);
        $this->assertSame('active', $project->subscription_status);
        $this->assertTrue($project->plan_expires_at->isFuture());
        $this->assertEqualsWithDelta(now()->addMonthNoOverflow()->timestamp, $project->plan_expires_at->timestamp, 120);

        $subscription = Subscription::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('active', $subscription->status);
        $this->assertSame($project->id, $subscription->project_id);
        $this->assertSame('month', $subscription->billing_cycle);

        $invoice = Invoice::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^INV-\d{4}-\d{6}$/', $invoice->number);
        $this->assertSame(1900, $invoice->total);
        $this->assertSame('USD', $invoice->currency);
        $this->assertNotNull($invoice->email_sent_at);

        $this->assertTrue(EmailLog::query()->where('to_email', $user->email)->where('template_key', 'payment-receipt')->where('status', 'sent')->exists());
        $this->assertTrue(EmailLog::query()->where('to_email', $user->email)->where('template_key', 'invoice-ready')->where('status', 'sent')->exists());

        // A repeated return must not duplicate entitlements, invoices or emails.
        $service->processReturn($payment->fresh(), \Illuminate\Http\Request::create('/payments/return/stripe', 'GET', [
            'payment' => $payment->reference,
            'session_id' => 'cs_test_1',
        ]));
        $this->assertSame(1, Invoice::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, Subscription::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1, EmailLog::query()->where('template_key', 'payment-receipt')->count());

        // A failure webhook that arrives after payment must never downgrade the payment.
        $failedEvent = json_encode([
            'id' => 'evt_failed_after_paid',
            'type' => 'payment_intent.payment_failed',
            'data' => ['object' => ['id' => 'pi_test_1', 'last_payment_error' => ['message' => 'Late failure']]],
        ]);
        $this->postStripeWebhook($failedEvent, 'whsec_mira');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('active', $project->fresh()->subscription_status);
    }

    public function test_stripe_webhook_verification_idempotency_and_amount_checks(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_order_id' => 'cs_webhook_1',
            'metadata' => ['checkout_url' => 'https://checkout.stripe.com/cs_webhook_1'],
        ]);

        $payload = [
            'id' => 'evt_paid_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_webhook_1',
                'payment_status' => 'paid',
                'amount_total' => 1900,
                'currency' => 'usd',
                'payment_intent' => 'pi_webhook_1',
                'metadata' => ['payment_reference' => $payment->reference],
                'client_reference_id' => $payment->reference,
            ]],
        ];
        $body = json_encode($payload);

        // Missing or invalid signatures are rejected and recorded.
        $bad = $this->postStripeWebhook($body, 'wrong-secret');
        $bad->assertStatus(400)->assertJsonPath('message', 'Invalid webhook signature or payload.');
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertTrue(PaymentEvent::query()->where('gateway_code', 'stripe')->where('status', 'invalid')->exists());

        $ok = $this->postStripeWebhook($body, 'whsec_mira');
        $ok->assertOk()->assertJsonPath('message', 'Event processed.');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('Growth', $project->fresh()->plan);

        // Replaying the same event is a 200 no-op.
        $duplicate = $this->postStripeWebhook($body, 'whsec_mira');
        $duplicate->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, PaymentEvent::query()->where('event_id', 'evt_paid_1')->count());
        $this->assertSame(1, Invoice::query()->where('payment_id', $payment->id)->count());

        // Unknown gateway and disabled gateway return 404.
        $this->postJson('http://mira.localhost/payments/webhook/unknown', $payload)->assertNotFound();
        $gateway->update(['is_enabled' => false]);
        $this->postJson('http://mira.localhost/payments/webhook/stripe', ['id' => 'evt_disabled'])->assertNotFound();

        // Amount mismatch marks a fresh pending payment as failed without granting entitlements.
        $gateway->update(['is_enabled' => true]);
        $user2 = $this->makeUser('mismatch@example.com');
        $project2 = $this->makeProject($user2, 'Mismatch Project');
        $payment2 = $this->makePendingPayment($gateway, $user2, $project2, $plan, 'month', [
            'gateway_order_id' => 'cs_webhook_2',
        ]);
        $mismatch = json_encode([
            'id' => 'evt_mismatch',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_webhook_2',
                'payment_status' => 'paid',
                'amount_total' => 100,
                'currency' => 'usd',
                'metadata' => ['payment_reference' => $payment2->reference],
            ]],
        ]);
        $this->postStripeWebhook($mismatch, 'whsec_mira')->assertOk();

        $payment2->refresh();
        $this->assertSame('failed', $payment2->status);
        $this->assertStringContainsString('amount does not match', $payment2->failure_reason);
        $this->assertSame('Free', $project2->fresh()->plan);
        $this->assertFalse(Invoice::query()->where('payment_id', $payment2->id)->exists());
        $this->assertTrue(PaymentEvent::query()->where('event_id', 'evt_mismatch')->where('status', 'processed')->exists());

        // Currency mismatch is also rejected.
        $payment3 = $this->makePendingPayment($gateway, $user2, $project2, $plan, 'month', [
            'gateway_order_id' => 'cs_webhook_3',
        ]);
        $wrongCurrency = json_encode([
            'id' => 'evt_currency',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_webhook_3',
                'payment_status' => 'paid',
                'amount_total' => 1900,
                'currency' => 'eur',
                'metadata' => ['payment_reference' => $payment3->reference],
            ]],
        ]);
        $this->postStripeWebhook($wrongCurrency, 'whsec_mira')->assertOk();
        $this->assertSame('failed', $payment3->fresh()->status);
        $this->assertStringContainsString('currency does not match', $payment3->fresh()->failure_reason);
    }

    public function test_failed_or_cancelled_payment_can_still_be_promoted_by_a_verified_paid_webhook(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_order_id' => 'cs_late_paid',
        ]);

        $service = app(PaymentService::class);
        $return = $service->processReturn($payment, \Illuminate\Http\Request::create('/payments/return/stripe', 'GET', [
            'payment' => $payment->reference,
            'cancelled' => '1',
        ]));
        $this->assertSame('cancelled', $return['status']);
        $this->assertSame('cancelled', $payment->fresh()->status);

        $body = json_encode([
            'id' => 'evt_late_paid',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_late_paid',
                'payment_status' => 'paid',
                'amount_total' => 1900,
                'currency' => 'usd',
                'payment_intent' => 'pi_late_paid',
                'metadata' => ['payment_reference' => $payment->reference],
            ]],
        ]);
        $this->postStripeWebhook($body, 'whsec_mira')->assertOk();

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('Growth', $project->fresh()->plan);
        $this->assertSame('active', $project->fresh()->subscription_status);
        $this->assertSame(1, Invoice::query()->where('payment_id', $payment->id)->count());
    }

    public function test_partial_and_full_refunds_update_payment_cancel_subscription_and_downgrade_project(): void
    {
        $gateway = $this->enableGateway('stripe');
        $admin = Admin::query()->firstOrFail();
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan);

        $refundIds = ['re_part', 're_full'];
        Http::fake(function (ClientRequest $request) use (&$refundIds) {
            if ($request->url() === 'https://api.stripe.com/v1/refunds') {
                return Http::response(['id' => array_shift($refundIds), 'status' => 'succeeded'], 200);
            }

            return Http::response([], 404);
        });

        $service = app(PaymentService::class);
        $service->applyGatewayResult($payment, [
            'status' => 'paid',
            'gateway_payment_id' => 'pi_refundable',
            'amount' => 1900,
            'currency' => 'USD',
        ]);
        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('Growth', $project->fresh()->plan);

        $partial = $service->refund($payment, 500, 'Partial adjustment', $admin);
        $this->assertSame('completed', $partial->status);
        $this->assertSame('re_part', $partial->gateway_refund_id);
        $this->assertSame($admin->id, $partial->admin_id);

        $payment->refresh();
        $this->assertSame('partially_refunded', $payment->status);
        $this->assertSame(500, $payment->refunded_amount);
        $this->assertSame('Growth', $project->fresh()->plan);
        $this->assertSame('active', Subscription::query()->where('payment_id', $payment->id)->value('status'));

        // Exceeding the remaining balance is rejected before calling the gateway.
        try {
            $service->refund($payment, 1401);
            $this->fail('Over-refund should be rejected.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('exceeds the remaining refundable balance', $e->getMessage());
        }
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());

        $full = $service->refund($payment->fresh(), 1400, 'Customer request', $admin);
        $this->assertSame('completed', $full->status);
        $this->assertSame('re_full', $full->gateway_refund_id);

        $payment->refresh();
        $this->assertSame('refunded', $payment->status);
        $this->assertSame(1900, $payment->refunded_amount);

        $subscription = Subscription::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('cancelled', $subscription->status);
        $this->assertNotNull($subscription->cancelled_at);

        $project->refresh();
        $free = $this->freePlan();
        $this->assertSame($free->id, $project->plan_id);
        $this->assertSame('Free', $project->plan);
        $this->assertSame(1000, $project->daily_limit);
        $this->assertSame('cancelled', $project->subscription_status);
        $this->assertNull($project->plan_expires_at);

        $this->assertTrue(EmailLog::query()->where('template_key', 'subscription-cancelled')->where('to_email', $user->email)->exists());
    }

    public function test_failed_refund_records_failure_and_leaves_payment_untouched(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_payment_id' => 'pi_fail_refund',
        ]);

        $service = app(PaymentService::class);
        $service->applyGatewayResult($payment, [
            'status' => 'paid',
            'amount' => 1900,
            'currency' => 'USD',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/refunds' => Http::response(['error' => ['message' => 'Refund not permitted']], 402),
        ]);

        try {
            $service->refund($payment->fresh(), 500, 'Test');
            $this->fail('Refund error should throw.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('Refund not permitted', $e->getMessage());
        }

        $refund = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('failed', $refund->status);
        $this->assertStringContainsString('Refund not permitted', $refund->failure_reason);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(0, $payment->fresh()->refunded_amount);
        $this->assertTrue(PaymentEvent::query()->where('payment_id', $payment->id)->where('event_type', 'refund.failed')->exists());

        // Non-paid payments cannot be refunded.
        $pending = $this->makePendingPayment($gateway, $user, $project, $plan);
        try {
            $service->refund($pending, 100);
            $this->fail('Pending payment should not be refundable.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('Only paid payments', $e->getMessage());
        }
    }

    public function test_pending_refund_reserves_balance_and_refund_webhook_settles_it(): void
    {
        $gateway = $this->enableGateway('paystack', null, ['currency' => 'NGN', 'exchange_rate' => 1500]);
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan);

        $service = app(PaymentService::class);
        $service->applyGatewayResult($payment, [
            'status' => 'paid',
            'gateway_payment_id' => 'ps_tx_1',
            'amount' => $payment->amount,
            'currency' => 'NGN',
        ]);
        $this->assertSame(2850000, $payment->fresh()->amount);

        Http::fake([
            'https://api.paystack.co/refund' => Http::response([
                'status' => true,
                'data' => ['id' => 77, 'status' => 'pending'],
            ], 200),
        ]);

        $refund = $service->refund($payment->fresh(), 1000000, 'Awaiting bank');
        $this->assertSame('pending', $refund->status);
        $this->assertSame('77', $refund->gateway_refund_id);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(0, $payment->fresh()->refunded_amount);

        // The pending refund reserves part of the balance.
        try {
            $service->refund($payment->fresh(), 1850001);
            $this->fail('Pending refund should reserve balance.');
        } catch (GatewayException $e) {
            $this->assertStringContainsString('exceeds the remaining refundable balance', $e->getMessage());
        }

        $payload = json_encode([
            'event' => 'refund.processed',
            'data' => [
                'id' => 77,
                'amount' => 1000000,
                'currency' => 'NGN',
                'transaction' => ['id' => 991, 'reference' => $payment->reference],
            ],
        ]);
        $signature = hash_hmac('sha512', $payload, 'sk_test_paystack');

        $response = $this->call('POST', 'http://mira.localhost/payments/webhook/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ], $payload);
        $response->assertOk()->assertJsonPath('message', 'Event processed.');

        $refund->refresh();
        $this->assertSame('completed', $refund->status);
        $this->assertNotNull($refund->processed_at);

        $payment->refresh();
        $this->assertSame('partially_refunded', $payment->status);
        $this->assertSame(1000000, $payment->refunded_amount);
    }

    public function test_unsolicited_refund_webhook_creates_synthetic_refund_and_full_refund_downgrades(): void
    {
        $gateway = $this->enableGateway('paystack', null, ['currency' => 'NGN', 'exchange_rate' => 1500]);
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan);

        $service = app(PaymentService::class);
        $service->applyGatewayResult($payment, [
            'status' => 'paid',
            'gateway_payment_id' => 'ps_tx_2',
            'amount' => $payment->amount,
            'currency' => 'NGN',
        ]);

        $payload = json_encode([
            'event' => 'refund.processed',
            'data' => [
                'id' => 88,
                'amount' => $payment->amount,
                'currency' => 'NGN',
                'transaction' => ['id' => 992, 'reference' => $payment->reference],
            ],
        ]);
        $signature = hash_hmac('sha512', $payload, 'sk_test_paystack');

        $this->call('POST', 'http://mira.localhost/payments/webhook/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature,
        ], $payload)->assertOk();

        $synthetic = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertSame('completed', $synthetic->status);
        $this->assertSame($payment->amount, $synthetic->amount);
        $this->assertStringContainsString('Refund reported by paystack webhook', $synthetic->reason);

        $payment->refresh();
        $this->assertSame('refunded', $payment->status);
        $this->assertSame('cancelled', Subscription::query()->where('payment_id', $payment->id)->value('status'));
        $this->assertSame('Free', $project->fresh()->plan);
        $this->assertSame('cancelled', $project->fresh()->subscription_status);
    }

    public function test_stripe_refund_webhook_variants_for_one_refund_are_idempotent(): void
    {
        $gateway = $this->enableGateway('stripe');
        $admin = Admin::query()->firstOrFail();
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_order_id' => 'cs_refund_idem',
        ]);

        $service = app(PaymentService::class);
        $service->applyGatewayResult($payment, [
            'status' => 'paid',
            'gateway_payment_id' => 'pi_refund_idem',
            'amount' => 1900,
            'currency' => 'USD',
        ]);
        $payment->refresh();

        Http::fake([
            'https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_refund_idem', 'status' => 'succeeded'], 200),
        ]);

        $refund = $service->refund($payment, 500, 'Partial adjustment', $admin);
        $this->assertSame('completed', $refund->status);
        $this->assertSame('re_refund_idem', $refund->gateway_refund_id);
        $this->assertSame(500, $payment->fresh()->refunded_amount);

        $refundObject = [
            'id' => 're_refund_idem',
            'object' => 'refund',
            'amount' => 500,
            'currency' => 'usd',
            'status' => 'succeeded',
            'payment_intent' => 'pi_refund_idem',
            'charge' => 'ch_refund_idem',
            'metadata' => ['refund_uuid' => $refund->uuid, 'reason' => 'Partial adjustment'],
        ];

        foreach (['refund.created', 'charge.refunded', 'refund.updated'] as $index => $type) {
            $object = $type === 'charge.refunded'
                ? [
                    'id' => 'ch_refund_idem',
                    'object' => 'charge',
                    'amount' => 1900,
                    'amount_refunded' => 500,
                    'currency' => 'usd',
                    'payment_intent' => 'pi_refund_idem',
                    'metadata' => ['payment_reference' => $payment->reference],
                ]
                : $refundObject;

            $payload = json_encode([
                'id' => 'evt_refund_variant_'.$index,
                'type' => $type,
                'data' => ['object' => $object],
            ]);

            $this->postStripeWebhook($payload, 'whsec_mira')
                ->assertOk()
                ->assertJsonPath('message', 'Event processed.');

            $payment->refresh();
            $this->assertSame('partially_refunded', $payment->status);
            $this->assertSame(500, $payment->refunded_amount);
            $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
            $this->assertSame('active', Subscription::query()->where('payment_id', $payment->id)->value('status'));
            $this->assertSame('Growth', $project->fresh()->plan);
        }
    }

    public function test_unsolicited_stripe_refund_webhooks_do_not_double_count_in_any_order(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $payment = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_order_id' => 'cs_refund_external',
        ]);

        $service = app(PaymentService::class);
        $service->applyGatewayResult($payment, [
            'status' => 'paid',
            'gateway_payment_id' => 'pi_refund_external',
            'amount' => 1900,
            'currency' => 'USD',
        ]);
        $payment->refresh();

        $chargeRefunded = fn (string $eventId, int $cumulative) => json_encode([
            'id' => $eventId,
            'type' => 'charge.refunded',
            'data' => ['object' => [
                'id' => 'ch_refund_external',
                'object' => 'charge',
                'amount' => 1900,
                'amount_refunded' => $cumulative,
                'currency' => 'usd',
                'payment_intent' => 'pi_refund_external',
                'metadata' => ['payment_reference' => $payment->reference],
            ]],
        ]);
        $refundEvent = fn (string $eventId, string $type, string $refundId, int $amount) => json_encode([
            'id' => $eventId,
            'type' => $type,
            'data' => ['object' => [
                'id' => $refundId,
                'object' => 'refund',
                'amount' => $amount,
                'currency' => 'usd',
                'status' => 'succeeded',
                'payment_intent' => 'pi_refund_external',
                'charge' => 'ch_refund_external',
                'metadata' => [],
            ]],
        ]);

        // charge.refunded arrives first and records the delta once.
        $this->postStripeWebhook($chargeRefunded('evt_ext_charge_1', 500), 'whsec_mira')->assertOk();
        $payment->refresh();
        $this->assertSame('partially_refunded', $payment->status);
        $this->assertSame(500, $payment->refunded_amount);
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $synthetic = Refund::query()->where('payment_id', $payment->id)->firstOrFail();
        $this->assertStringStartsWith('webhook-', $synthetic->gateway_refund_id);

        // refund.created and refund.updated for that same refund adopt the synthetic
        // entry instead of booking another $5.00.
        $this->postStripeWebhook($refundEvent('evt_ext_created_1', 'refund.created', 're_external_1', 500), 'whsec_mira')->assertOk();
        $this->postStripeWebhook($refundEvent('evt_ext_updated_1', 'refund.updated', 're_external_1', 500), 'whsec_mira')->assertOk();
        $payment->refresh();
        $this->assertSame(500, $payment->refunded_amount);
        $this->assertSame(1, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame('re_external_1', $synthetic->fresh()->gateway_refund_id);
        $this->assertSame('Growth', $project->fresh()->plan);

        // A later cumulative charge.refunded webhook for the remaining $14.00
        // completes the refund and downgrades the project exactly once.
        $this->postStripeWebhook($chargeRefunded('evt_ext_charge_2', 1900), 'whsec_mira')->assertOk();
        $payment->refresh();
        $this->assertSame('refunded', $payment->status);
        $this->assertSame(1900, $payment->refunded_amount);
        $this->assertSame(2, Refund::query()->where('payment_id', $payment->id)->count());
        $this->assertSame(1900, (int) Refund::query()->where('payment_id', $payment->id)->sum('amount'));
        $this->assertSame('cancelled', Subscription::query()->where('payment_id', $payment->id)->value('status'));
        $this->assertSame('Free', $project->fresh()->plan);
    }

    public function test_renewal_extends_existing_plan_and_supersedes_previous_subscription(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $service = app(PaymentService::class);

        $first = $this->makePendingPayment($gateway, $user, $project, $plan, 'month');
        $service->applyGatewayResult($first, ['status' => 'paid', 'amount' => 1900, 'currency' => 'USD']);
        $firstExpiry = $project->fresh()->plan_expires_at->copy();

        $second = $this->makePendingPayment($gateway, $user, $project, $plan, 'year');
        $service->applyGatewayResult($second, ['status' => 'paid', 'amount' => 19000, 'currency' => 'USD']);

        $project->refresh();
        $this->assertEqualsWithDelta(
            $firstExpiry->copy()->addMonthsNoOverflow(12)->timestamp,
            $project->plan_expires_at->timestamp,
            120
        );
        $this->assertSame('superseded', Subscription::query()->where('payment_id', $first->id)->value('status'));
        $this->assertSame('active', Subscription::query()->where('payment_id', $second->id)->value('status'));
        $this->assertSame(2, Invoice::query()->where('user_id', $user->id)->count());
    }

    public function test_maintenance_expires_abandoned_payments_reconciles_pending_and_downgrades_lapsed_plans(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();
        $service = app(PaymentService::class);

        $expired = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'expires_at' => now()->subHour(),
        ]);

        $reconcilable = $this->makePendingPayment($gateway, $user, $project, $plan, 'month', [
            'gateway_order_id' => 'cs_reconcile',
            'expires_at' => now()->addHour(),
        ]);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_reconcile' => Http::response([
                'id' => 'cs_reconcile',
                'status' => 'complete',
                'payment_status' => 'paid',
                'currency' => 'usd',
                'amount_total' => 1900,
                'payment_intent' => 'pi_reconcile',
                'metadata' => ['payment_reference' => $reconcilable->reference],
            ], 200),
        ]);

        // A separate project with a lapsed subscription.
        $lapsedProject = $this->makeProject($user, 'Lapsed Project');
        $lapsedPayment = $this->makePendingPayment($gateway, $user, $lapsedProject, $plan, 'month');
        $service->applyGatewayResult($lapsedPayment, ['status' => 'paid', 'amount' => 1900, 'currency' => 'USD']);
        Subscription::query()->where('payment_id', $lapsedPayment->id)->update(['ends_at' => now()->subDay()]);
        $lapsedProject->update(['plan_expires_at' => now()->subDay()]);

        $result = $service->runMaintenance();

        $this->assertSame(1, $result['expired_payments']);
        $this->assertSame('expired', $expired->fresh()->status);
        $this->assertSame(1, $result['reconciled']);
        $this->assertSame('paid', $reconcilable->fresh()->status);
        $this->assertSame('Growth', $project->fresh()->plan);
        $this->assertSame(1, $result['expired_subscriptions']);
        $this->assertSame(1, $result['downgraded']);
        $this->assertSame('expired', Subscription::query()->where('payment_id', $lapsedPayment->id)->value('status'));
        $this->assertSame('Free', $lapsedProject->fresh()->plan);
        $this->assertSame('expired', $lapsedProject->fresh()->subscription_status);

        $run = CronRunner::run('billing');
        $this->assertSame('success', $run->status);
        $this->assertStringContainsString('reconciled', $run->output);
    }

    public function test_customer_checkout_http_endpoint_and_invoice_authorization(): void
    {
        $gateway = $this->enableGateway('stripe');
        $user = $this->makeUser();
        $other = $this->makeUser('other@example.com');
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_http_1',
                'url' => 'https://checkout.stripe.com/c/pay/cs_http_1',
            ], 200),
        ]);

        $this->actingAs($user)
            ->postJson('http://mira.localhost/app/billing/checkout', [
                'project_id' => $project->id,
                'plan_id' => $plan->id,
                'billing_cycle' => 'month',
                'gateway' => 'stripe',
                'idempotency_key' => 'http-key-1',
            ])
            ->assertOk()
            ->assertJsonPath('redirect_url', 'https://checkout.stripe.com/c/pay/cs_http_1');

        $payment = Payment::query()->where('idempotency_key', 'http-key-1')->firstOrFail();

        // Retry resumes the stored checkout URL without creating a second payment.
        $this->actingAs($user)
            ->postJson('http://mira.localhost/app/billing/checkout', [
                'project_id' => $project->id,
                'plan_id' => $plan->id,
                'billing_cycle' => 'month',
                'gateway' => 'stripe',
                'idempotency_key' => 'http-key-1',
            ])
            ->assertOk()
            ->assertJsonPath('redirect_url', 'https://checkout.stripe.com/c/pay/cs_http_1');
        $this->assertSame(1, Payment::query()->count());

        // Someone else's project is rejected with a validation error.
        $this->actingAs($user)
            ->postJson('http://mira.localhost/app/billing/checkout', [
                'project_id' => $project->id,
                'plan_id' => $plan->id,
                'billing_cycle' => 'month',
                'gateway' => 'missing-gateway',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('gateway');

        // Unknown/disallowed gateway error is returned as a JSON 422.
        $this->actingAs($user)
            ->postJson('http://mira.localhost/app/billing/checkout', [
                'project_id' => $project->id,
                'plan_id' => $plan->id,
                'billing_cycle' => 'month',
                'gateway' => 'paypal',
            ])
            ->assertStatus(422);

        // Paid invoice is visible to its owner only.
        \Illuminate\Support\Facades\Http::fake();
        app(PaymentService::class)->applyGatewayResult($payment, [
            'status' => 'paid',
            'amount' => 1900,
            'currency' => 'USD',
        ]);
        $invoice = Invoice::query()->where('payment_id', $payment->id)->firstOrFail();

        $this->actingAs($user)
            ->get("http://mira.localhost/app/billing/invoices/{$invoice->uuid}")
            ->assertOk()
            ->assertSee($invoice->number);

        $this->actingAs($other)
            ->get("http://mira.localhost/app/billing/invoices/{$invoice->uuid}")
            ->assertNotFound();
    }

    public function test_checkout_always_uses_real_stripe_hosted_session_even_with_legacy_demo_flag(): void
    {
        $gateway = $this->enableGateway('stripe', null, [
            'settings' => ['demo_checkout' => true],
        ]);
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $plan = $this->growthPlan();

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_4242',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_4242',
            ], 200),
        ]);

        $payment = app(PaymentService::class)->createCheckout($user, $project, $plan, $gateway, 'month', [
            'name' => $user->name,
            'email' => $user->email,
        ]);

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_4242', $payment->metadata['checkout_url']);
        $this->assertSame('cs_test_4242', $payment->gateway_order_id);
        $this->assertFalse(Route::has('payments.demo'));
        $this->assertFalse(Route::has('payments.demo.complete'));

        Http::assertSent(function (ClientRequest $request) use ($payment) {
            $body = $request->body();
            $headers = collect($request->headers())->flatten()->implode(' ');

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && str_contains($headers, 'Bearer sk_test_mira')
                && str_contains($body, 'client_reference_id='.$payment->reference)
                && str_contains($body, '%5Bcurrency%5D=usd')
                && str_contains($body, '%5Bunit_amount%5D=1900');
        });
    }

    public function test_demo_seeder_stripe_test_keys_drive_real_hosted_checkout(): void
    {
        config([
            'services.stripe.test_secret_key' => 'sk_test_4242DemoSecret',
            'services.stripe.test_publishable_key' => 'pk_test_4242DemoPublishable',
            'services.stripe.test_webhook_secret' => 'whsec_4242DemoWebhook',
        ]);

        $this->seed(\Database\Seeders\DemoSeeder::class);

        $gateway = PaymentGateway::query()->where('code', 'stripe')->firstOrFail();
        $this->assertTrue($gateway->is_enabled);
        $this->assertSame('sandbox', $gateway->mode);
        $this->assertArrayNotHasKey('demo_checkout', $gateway->settings ?? []);

        $user = \App\Models\User::query()->where('email', 'demo@mira.local')->firstOrFail();
        $project = \App\Models\Project::query()->where('user_id', $user->id)->orderBy('id')->firstOrFail();
        $plan = $this->growthPlan();

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_4242_demo',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_4242_demo',
            ], 200),
        ]);

        $payment = app(PaymentService::class)->createCheckout($user, $project, $plan, $gateway, 'month', [
            'name' => $user->name,
            'email' => $user->email,
        ]);

        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_4242_demo', $payment->metadata['checkout_url']);
        $this->assertSame('cs_test_4242_demo', $payment->gateway_order_id);

        Http::assertSent(function (ClientRequest $request) use ($payment) {
            $headers = collect($request->headers())->flatten()->implode(' ');

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && str_contains($headers, 'Bearer sk_test_4242DemoSecret')
                && str_contains($request->body(), 'client_reference_id='.$payment->reference);
        });
    }

    public function test_usage_page_shows_plans_and_checkout_when_gateway_is_ready(): void
    {
        $user = $this->makeUser();
        $this->makeProject($user);
        $this->enableGateway('stripe');

        $this->actingAs($user)
            ->get('http://mira.localhost/app/usage')
            ->assertOk()
            ->assertSee('Usage &amp; billing', false)
            ->assertSee('Growth')
            ->assertSee('Stripe')
            ->assertSee('Continue to secure checkout');
    }

    protected function postStripeWebhook(string $body, string $secret)
    {
        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        return $this->call('POST', 'http://mira.localhost/payments/webhook/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature,
        ], $body);
    }
}
