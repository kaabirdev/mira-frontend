<?php

namespace Tests\Feature;

use App\Models\PaymentGateway;
use App\Models\Refund;
use App\Support\Payments\GatewayManager;
use App\Support\Payments\InvalidWebhookException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithBilling;
use Tests\TestCase;

class GatewayDriversTest extends TestCase
{
    use InteractsWithBilling;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    protected function gatewayPayment(string $code, array $overrides = []): array
    {
        $gateway = $this->enableGateway($code);
        $user = $this->makeUser();
        $project = $this->makeProject($user);
        $payment = $this->makePendingPayment($gateway, $user, $project, $this->growthPlan(), 'month', $overrides);

        return [$gateway, $payment->fresh()];
    }

    protected function refundFor($payment, int $amount): Refund
    {
        return Refund::query()->create([
            'payment_id' => $payment->id,
            'amount' => $amount,
            'currency' => $payment->currency,
            'status' => 'pending',
            'reason' => 'Test refund',
        ]);
    }

    public function test_stripe_driver_checkout_return_webhook_and_refund(): void
    {
        [$gateway, $payment] = $this->gatewayPayment('stripe');
        $driver = GatewayManager::driver($gateway);

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_driver_1',
                'url' => 'https://checkout.stripe.com/c/pay/cs_driver_1',
            ], 200),
            'https://api.stripe.com/v1/checkout/sessions/cs_driver_1' => Http::response([
                'id' => 'cs_driver_1',
                'status' => 'complete',
                'payment_status' => 'paid',
                'currency' => 'usd',
                'amount_total' => 1900,
                'payment_intent' => ['id' => 'pi_driver_1'],
                'metadata' => ['payment_reference' => $payment->reference],
                'client_reference_id' => $payment->reference,
            ], 200),
            'https://api.stripe.com/v1/refunds' => Http::response(['id' => 're_driver_1', 'status' => 'succeeded'], 200),
        ]);

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_driver_1', $checkout['redirect_url']);
        $this->assertSame('cs_driver_1', $checkout['gateway_order_id']);
        Http::assertSent(function (ClientRequest $request) use ($payment) {
            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer sk_test_mira')
                && str_contains($request->body(), 'client_reference_id='.$payment->reference)
                && str_contains($request->body(), 'unit_amount')
                && str_contains($request->body(), '1900');
        });

        $payment->update(['gateway_order_id' => 'cs_driver_1']);
        $result = $driver->verifyReturn($payment, Request::create('/payments/return/stripe', 'GET', [
            'session_id' => 'cs_driver_1',
        ]));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('pi_driver_1', $result['gateway_payment_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('USD', $result['currency']);

        // A session belonging to a different payment is rejected.
        $other = $this->makePendingPayment($gateway, $this->makeUser('other-stripe@example.com'), $this->makeProject($this->makeUser('other-proj@example.com'), 'Other'), $this->growthPlan());
        $this->assertSame('failed', $driver->verifyReturn($other, Request::create('/payments/return/stripe', 'GET', ['session_id' => 'cs_driver_1']))['status']);

        $payload = json_encode([
            'id' => 'evt_stripe_driver',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => 'cs_driver_1',
                'payment_status' => 'paid',
                'amount_total' => 1900,
                'currency' => 'usd',
                'payment_intent' => 'pi_driver_1',
                'metadata' => ['payment_reference' => $payment->reference],
            ]],
        ]);
        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_mira');
        $webhook = $driver->parseWebhook(
            Request::create('/payments/webhook/stripe', 'POST', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$timestamp.',v1='.$signature]),
            $payload
        );
        $this->assertSame('paid', $webhook['status']);
        $this->assertSame('evt_stripe_driver', $webhook['event_id']);
        $this->assertSame('cs_driver_1', $webhook['gateway_order_id']);

        $failedPayload = json_encode([
            'id' => 'evt_stripe_failed',
            'type' => 'payment_intent.payment_failed',
            'data' => ['object' => [
                'id' => 'pi_failed_driver',
                'last_payment_error' => ['message' => 'Your card was declined.'],
                'metadata' => ['payment_reference' => $payment->reference],
            ]],
        ]);
        $failedTimestamp = now()->timestamp;
        $failedSignature = hash_hmac('sha256', $failedTimestamp.'.'.$failedPayload, 'whsec_mira');
        $failed = $driver->parseWebhook(
            Request::create('/payments/webhook/stripe', 'POST', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$failedTimestamp.',v1='.$failedSignature]),
            $failedPayload
        );
        $this->assertSame('failed', $failed['status']);
        $this->assertNull($failed['gateway_order_id']);
        $this->assertSame('pi_failed_driver', $failed['gateway_payment_id']);
        $this->assertSame('Your card was declined.', $failed['failure_reason']);

        $expiredTimestamp = now()->subMinutes(10)->timestamp;
        $expiredSignature = hash_hmac('sha256', $expiredTimestamp.'.'.$payload, 'whsec_mira');
        try {
            $driver->parseWebhook(
                Request::create('/payments/webhook/stripe', 'POST', [], [], [], ['HTTP_STRIPE_SIGNATURE' => 't='.$expiredTimestamp.',v1='.$expiredSignature]),
                $payload
            );
            $this->fail('Expired Stripe timestamp should be rejected.');
        } catch (InvalidWebhookException $e) {
            $this->assertStringContainsString('tolerance', $e->getMessage());
        }

        $payment->update(['gateway_payment_id' => 'pi_driver_1']);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('re_driver_1', $refund['gateway_refund_id']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request->hasHeader('Idempotency-Key'));
    }

    public function test_paypal_driver_checkout_return_webhook_and_refund(): void
    {
        [$gateway, $payment] = $this->gatewayPayment('paypal');
        $driver = GatewayManager::driver($gateway);

        $order = function (string $status) use ($payment): array {
            return [
                'id' => 'ORDER1',
                'status' => $status,
                'payer' => ['email_address' => 'buyer@example.com'],
                'purchase_units' => [[
                    'custom_id' => $payment->reference,
                    'reference_id' => $payment->reference,
                    'amount' => ['currency_code' => 'USD', 'value' => '19.00'],
                    'payments' => ['captures' => [[
                        'id' => 'CAP1',
                        'status' => 'COMPLETED',
                    ]]],
                ]],
            ];
        };

        $verificationStatus = 'SUCCESS';
        $base = 'https://api-m.sandbox.paypal.com';

        Http::fake(function (ClientRequest $request) use ($order, &$verificationStatus, $base) {
            $url = $request->url();

            if ($url === $base.'/v1/oauth2/token') {
                return Http::response(['access_token' => 'ACCESS-TOKEN', 'expires_in' => 3600], 200);
            }
            if ($url === $base.'/v2/checkout/orders') {
                return Http::response([
                    'id' => 'ORDER1',
                    'status' => 'CREATED',
                    'links' => [
                        ['rel' => 'self', 'href' => $base.'/v2/checkout/orders/ORDER1'],
                        ['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1'],
                    ],
                ], 200);
            }
            if ($url === $base.'/v2/checkout/orders/ORDER1/capture') {
                return Http::response($order('COMPLETED'), 200);
            }
            if ($url === $base.'/v2/checkout/orders/ORDER1') {
                return Http::response($order('APPROVED'), 200);
            }
            if ($url === $base.'/v1/notifications/verify-webhook-signature') {
                return Http::response(['verification_status' => $verificationStatus], 200);
            }
            if ($url === $base.'/v2/payments/captures/CAP1/refund') {
                return Http::response(['id' => 'REFUND1', 'status' => 'COMPLETED'], 200);
            }

            return Http::response([], 404);
        });

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1', $checkout['redirect_url']);
        $this->assertSame('ORDER1', $checkout['gateway_order_id']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api-m.sandbox.paypal.com/v2/checkout/orders'
            && $request->hasHeader('PayPal-Request-Id', 'checkout-'.$payment->reference));

        $payment->update(['gateway_order_id' => 'ORDER1']);
        $result = $driver->verifyReturn($payment, Request::create('/payments/return/paypal', 'GET', ['token' => 'ORDER1']));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('CAP1', $result['gateway_payment_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('USD', $result['currency']);
        $this->assertSame('buyer@example.com', $result['metadata']['payer_email']);

        // A token for another order is rejected.
        $other = $this->makePendingPayment($gateway, $this->makeUser('other-paypal@example.com'), $this->makeProject($this->makeUser('other-paypal-proj@example.com'), 'Other'), $this->growthPlan(), 'month', ['gateway_order_id' => 'ORDER-OTHER']);
        try {
            $driver->verifyReturn($other, Request::create('/payments/return/paypal', 'GET', ['token' => 'ORDER1']));
            $this->fail('A PayPal order for another payment should be rejected.');
        } catch (\App\Support\Payments\GatewayException $e) {
            $this->assertStringContainsString('does not match', $e->getMessage());
        }

        $webhookPayload = [
            'id' => 'WH-EVT-1',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => [
                'id' => 'CAP1',
                'amount' => ['currency_code' => 'USD', 'value' => '19.00'],
                'supplementary_data' => ['related_ids' => ['order_id' => 'ORDER1']],
            ],
        ];
        $webhook = $driver->parseWebhook(
            Request::create('/payments/webhook/paypal', 'POST', [], [], [], ['HTTP_PAYPAL_TRANSMISSION_ID' => 'TX1']),
            json_encode($webhookPayload)
        );
        $this->assertSame('paid', $webhook['status']);
        $this->assertSame('WH-EVT-1', $webhook['event_id']);
        $this->assertSame('ORDER1', $webhook['gateway_order_id']);
        $this->assertSame('CAP1', $webhook['gateway_payment_id']);
        $this->assertSame(1900, $webhook['amount']);

        $verificationStatus = 'FAILURE';
        try {
            $driver->parseWebhook(Request::create('/payments/webhook/paypal', 'POST'), json_encode($webhookPayload));
            $this->fail('Failed PayPal verification should be rejected.');
        } catch (InvalidWebhookException $e) {
            $this->assertStringContainsString('signature verification failed', $e->getMessage());
        }

        $payment->update(['gateway_payment_id' => 'CAP1']);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('REFUND1', $refund['gateway_refund_id']);
    }

    public function test_razorpay_driver_checkout_return_webhook_and_refund(): void
    {
        [$gateway, $payment] = $this->gatewayPayment('razorpay');
        $driver = GatewayManager::driver($gateway);

        Http::fake([
            'https://api.razorpay.com/v1/payment_links' => Http::response([
                'id' => 'plink_driver',
                'short_url' => 'https://rzp.io/i/driver',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_driver' => Http::response([
                'id' => 'pay_driver',
                'status' => 'captured',
                'amount' => 1900,
                'currency' => 'INR',
                'notes' => ['payment_reference' => $payment->reference],
            ], 200),
            'https://api.razorpay.com/v1/payment_links/plink_driver' => Http::response([
                'id' => 'plink_driver',
                'reference_id' => $payment->reference,
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_driver/refund' => Http::response([
                'id' => 'rfnd_driver',
                'status' => 'processed',
            ], 200),
        ]);

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://rzp.io/i/driver', $checkout['redirect_url']);
        $this->assertSame('plink_driver', $checkout['gateway_order_id']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.razorpay.com/v1/payment_links'
            && $request['reference_id'] === $payment->reference
            && $request['amount'] === 1900);

        $payment->update(['gateway_order_id' => 'plink_driver']);
        $query = [
            'razorpay_payment_id' => 'pay_driver',
            'razorpay_payment_link_id' => 'plink_driver',
            'razorpay_payment_link_status' => 'paid',
            'razorpay_payment_link_reference_id' => $payment->reference,
        ];
        $query['razorpay_signature'] = hash_hmac('sha256', implode('|', [
            $query['razorpay_payment_link_id'],
            $query['razorpay_payment_link_reference_id'],
            $query['razorpay_payment_link_status'],
            $query['razorpay_payment_id'],
        ]), 'rzp_secret_mira');

        $result = $driver->verifyReturn($payment, Request::create('/payments/return/razorpay', 'GET', $query));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('pay_driver', $result['gateway_payment_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('INR', $result['currency']);

        $tampered = $query;
        $tampered['razorpay_signature'] = str_repeat('a', 64);
        $bad = $driver->verifyReturn($payment, Request::create('/payments/return/razorpay', 'GET', $tampered));
        $this->assertSame('failed', $bad['status']);
        $this->assertStringContainsString('signature verification failed', $bad['failure_reason']);

        $webhookBody = json_encode([
            'event' => 'payment_link.paid',
            'payload' => [
                'payment_link' => ['entity' => [
                    'id' => 'plink_driver',
                    'reference_id' => $payment->reference,
                    'amount_paid' => 1900,
                    'currency' => 'INR',
                ]],
                'payment' => ['entity' => ['id' => 'pay_driver']],
            ],
        ]);
        $signature = hash_hmac('sha256', $webhookBody, 'rzp_webhook_mira');
        $webhook = $driver->parseWebhook(
            Request::create('/payments/webhook/razorpay', 'POST', [], [], [], [
                'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
                'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rzp_1',
            ]),
            $webhookBody
        );
        $this->assertSame('paid', $webhook['status']);
        $this->assertSame('evt_rzp_1', $webhook['event_id']);
        $this->assertSame($payment->reference, $webhook['reference']);
        $this->assertSame('plink_driver', $webhook['gateway_order_id']);
        $this->assertSame(1900, $webhook['amount']);

        try {
            $driver->parseWebhook(
                Request::create('/payments/webhook/razorpay', 'POST', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => 'invalid']),
                $webhookBody
            );
            $this->fail('Invalid Razorpay signature should be rejected.');
        } catch (InvalidWebhookException $e) {
            $this->assertStringContainsString('signature verification failed', $e->getMessage());
        }

        // Refund webhook statuses.
        $refundBody = json_encode([
            'event' => 'refund.processed',
            'payload' => ['refund' => ['entity' => [
                'id' => 'rfnd_driver',
                'payment_id' => 'pay_driver',
                'amount' => 500,
                'currency' => 'INR',
            ]]],
        ]);
        $parsedRefund = $driver->parseWebhook(
            Request::create('/payments/webhook/razorpay', 'POST', [], [], [], [
                'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $refundBody, 'rzp_webhook_mira'),
                'HTTP_X_RAZORPAY_EVENT_ID' => 'evt_rzp_refund',
            ]),
            $refundBody
        );
        $this->assertSame('refunded', $parsedRefund['status']);
        $this->assertSame('pay_driver', $parsedRefund['gateway_payment_id']);
        $this->assertSame('rfnd_driver', $parsedRefund['metadata']['razorpay_refund_id']);

        $payment->update(['gateway_payment_id' => 'pay_driver']);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('rfnd_driver', $refund['gateway_refund_id']);
    }

    public function test_paystack_driver_checkout_return_webhook_and_refund(): void
    {
        [$gateway, $payment] = $this->gatewayPayment('paystack');
        $driver = GatewayManager::driver($gateway);

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/abc',
                    'reference' => $payment->reference,
                    'access_code' => 'access_abc',
                ],
            ], 200),
            'https://api.paystack.co/transaction/verify/'.$payment->reference => Http::response([
                'status' => true,
                'data' => [
                    'id' => 55,
                    'status' => 'success',
                    'reference' => $payment->reference,
                    'amount' => 1900,
                    'currency' => 'NGN',
                    'channel' => 'card',
                    'fees' => 50,
                    'gateway_response' => 'Successful',
                ],
            ], 200),
            'https://api.paystack.co/refund' => Http::response([
                'status' => true,
                'data' => ['id' => 99, 'status' => 'processed'],
            ], 200),
        ]);

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://checkout.paystack.com/abc', $checkout['redirect_url']);
        $this->assertSame($payment->reference, $checkout['gateway_order_id']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.paystack.co/transaction/initialize'
            && $request['amount'] === 1900
            && $request['currency'] === 'NGN'
            && $request['reference'] === $payment->reference);

        $payment->update(['gateway_order_id' => $payment->reference]);
        $result = $driver->verifyReturn($payment, Request::create('/payments/return/paystack', 'GET'));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('55', $result['gateway_payment_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('NGN', $result['currency']);

        $webhookBody = json_encode([
            'event' => 'charge.success',
            'data' => [
                'id' => 55,
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => 1900,
                'currency' => 'NGN',
                'channel' => 'card',
            ],
        ]);
        $signature = hash_hmac('sha512', $webhookBody, 'sk_test_paystack');
        $webhook = $driver->parseWebhook(
            Request::create('/payments/webhook/paystack', 'POST', [], [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => $signature]),
            $webhookBody
        );
        $this->assertSame('paid', $webhook['status']);
        $this->assertSame($payment->reference, $webhook['reference']);
        $this->assertSame(1900, $webhook['amount']);

        try {
            $driver->parseWebhook(
                Request::create('/payments/webhook/paystack', 'POST', [], [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => 'bad']),
                $webhookBody
            );
            $this->fail('Invalid Paystack signature should be rejected.');
        } catch (InvalidWebhookException $e) {
            $this->assertStringContainsString('signature verification failed', $e->getMessage());
        }

        $payment->update(['gateway_payment_id' => '55']);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('99', $refund['gateway_refund_id']);
    }

    public function test_sslcommerz_driver_checkout_return_ipn_and_refund(): void
    {
        [$gateway, $payment] = $this->gatewayPayment('sslcommerz');
        $driver = GatewayManager::driver($gateway);

        $validatorAmount = '19.00';
        $validatorStatus = 'VALID';

        Http::fake(function (ClientRequest $request) use (&$validatorAmount, &$validatorStatus, $payment) {
            $url = $request->url();

            if ($url === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php') {
                return Http::response([
                    'status' => 'SUCCESS',
                    'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/session',
                    'sessionkey' => 'sess_key',
                ], 200);
            }

            if (str_contains($url, 'validationserverAPI.php')) {
                return Http::response([
                    'status' => $validatorStatus,
                    'tran_id' => $payment->reference,
                    'currency' => 'BDT',
                    'amount' => $validatorAmount,
                    'bank_tran_id' => 'BANK1',
                    'card_type' => 'VISA-Debit',
                    'card_brand' => 'VISA',
                    'store_amount' => '18.50',
                    'risk_level' => '0',
                ], 200);
            }

            if (str_contains($url, 'merchantTransIDvalidationAPI.php')) {
                return Http::response([
                    'APIConnect' => 'DONE',
                    'status' => 'success',
                    'refund_ref_id' => 'RFD1',
                ], 200);
            }

            return Http::response([], 404);
        });

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://sandbox.sslcommerz.com/EasyCheckOut/session', $checkout['redirect_url']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            && $request['store_id'] === 'mira_store'
            && $request['tran_id'] === $payment->reference
            && $request['total_amount'] === '19.00'
            && $request['currency'] === 'BDT'
            && $request['ipn_url'] === url('/payments/webhook/sslcommerz'));

        $result = $driver->verifyReturn($payment, Request::create('/payments/return/sslcommerz', 'GET', [
            'outcome' => 'success',
            'status' => 'VALID',
            'val_id' => 'VAL1',
            'tran_id' => $payment->reference,
        ]));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('BANK1', $result['gateway_payment_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('BDT', $result['currency']);
        $this->assertSame('VAL1', $result['metadata']['sslcommerz_val_id']);

        $cancelled = $driver->verifyReturn($payment, Request::create('/payments/return/sslcommerz', 'GET', ['outcome' => 'cancelled']));
        $this->assertSame('cancelled', $cancelled['status']);

        // A mismatched amount in the validator response is rejected.
        $validatorAmount = '1.00';
        $mismatch = $driver->verifyReturn($payment, Request::create('/payments/return/sslcommerz', 'GET', [
            'status' => 'VALID',
            'val_id' => 'VAL1',
            'tran_id' => $payment->reference,
        ]));
        $this->assertSame('failed', $mismatch['status']);
        $this->assertStringContainsString('amount or currency does not match', $mismatch['failure_reason']);

        // An invalid validation status is also rejected.
        $validatorAmount = '19.00';
        $validatorStatus = 'INVALID';
        $invalid = $driver->verifyReturn($payment, Request::create('/payments/return/sslcommerz', 'GET', [
            'status' => 'VALID',
            'val_id' => 'VAL1',
            'tran_id' => $payment->reference,
        ]));
        $this->assertSame('failed', $invalid['status']);
        $this->assertStringContainsString('INVALID', $invalid['failure_reason']);

        // IPN re-validates through the validator API.
        $validatorStatus = 'VALID';
        $ipn = $driver->parseWebhook(
            Request::create('/payments/webhook/sslcommerz', 'POST', [
                'status' => 'VALID',
                'val_id' => 'VAL2',
                'tran_id' => $payment->reference,
                'bank_tran_id' => 'BANK1',
            ]),
            ''
        );
        $this->assertSame('paid', $ipn['status']);
        $this->assertSame($payment->reference, $ipn['reference']);
        $this->assertSame('VAL2', $ipn['metadata']['sslcommerz_val_id']);

        $failedIpn = $driver->parseWebhook(
            Request::create('/payments/webhook/sslcommerz', 'POST', [
                'status' => 'FAILED',
                'tran_id' => $payment->reference,
            ]),
            ''
        );
        $this->assertSame('failed', $failedIpn['status']);

        $payment->update(['gateway_payment_id' => 'BANK1']);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('RFD1', $refund['gateway_refund_id']);
    }

    public function test_bkash_driver_checkout_return_refund_and_webhook_support(): void
    {
        [$gateway, $payment] = $this->gatewayPayment('bkash');
        $driver = GatewayManager::driver($gateway);
        $this->assertFalse($driver->supportsWebhook());

        Http::fake([
            'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/token/grant' => Http::response([
                'id_token' => 'BKASH-TOKEN',
                'refresh_token' => 'BKASH-REFRESH',
                'expires_in' => 3600,
            ], 200),
            'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/payment/create' => Http::response([
                'statusCode' => '0000',
                'paymentID' => 'BKPAY1',
                'bkashURL' => 'https://sandbox.bka.sh/checkout/BKPAY1',
            ], 200),
            'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/payment/execute' => Http::response([
                'statusCode' => '0000',
                'paymentID' => 'BKPAY1',
                'transactionStatus' => 'Completed',
                'trxID' => 'TRX1',
                'amount' => '19.00',
                'currency' => 'BDT',
                'merchantInvoiceNumber' => $payment->reference,
            ], 200),
            'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/query/payment' => Http::response([
                'paymentID' => 'BKPAY1',
                'transactionStatus' => 'initiated',
            ], 200),
            'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/payment/refund' => Http::response([
                'statusCode' => '0000',
                'transactionStatus' => 'completed',
                'refundTrxID' => 'RTRX1',
            ], 200),
        ]);

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://sandbox.bka.sh/checkout/BKPAY1', $checkout['redirect_url']);
        $this->assertSame('BKPAY1', $checkout['gateway_order_id']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/payment/create'
            && $request->hasHeader('Authorization', 'BKASH-TOKEN')
            && $request->hasHeader('X-APP-Key', 'bkash_key')
            && $request['mode'] === '0011'
            && $request['merchantInvoiceNumber'] === $payment->reference
            && $request['amount'] === '19.00');

        $payment->update(['gateway_order_id' => 'BKPAY1']);
        $result = $driver->verifyReturn($payment, Request::create('/payments/return/bkash', 'GET', [
            'paymentID' => 'BKPAY1',
            'status' => 'success',
        ]));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('TRX1', $result['gateway_payment_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('BDT', $result['currency']);

        // A cancel callback still queries the gateway and reports cancellation for an unfinished payment.
        $cancel = $driver->verifyReturn($payment, Request::create('/payments/return/bkash', 'GET', [
            'paymentID' => 'BKPAY1',
            'status' => 'cancel',
        ]));
        $this->assertSame('cancelled', $cancel['status']);

        // Mismatched payment ID is rejected before any gateway call.
        try {
            $driver->verifyReturn($payment, Request::create('/payments/return/bkash', 'GET', [
                'paymentID' => 'OTHER',
                'status' => 'success',
            ]));
            $this->fail('A bKash payment ID for another payment should be rejected.');
        } catch (\App\Support\Payments\GatewayException $e) {
            $this->assertStringContainsString('does not match', $e->getMessage());
        }

        $payment->update([
            'gateway_payment_id' => 'TRX1',
            'metadata' => array_merge($payment->metadata ?? [], ['bkash_payment_id' => 'BKPAY1']),
        ]);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('RTRX1', $refund['gateway_refund_id']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout/payment/refund'
            && $request['paymentID'] === 'BKPAY1'
            && $request['trxID'] === 'TRX1'
            && $request['amount'] === '5.00');

        try {
            $driver->parseWebhook(Request::create('/payments/webhook/bkash', 'POST'), '{}');
            $this->fail('bKash should reject webhooks.');
        } catch (InvalidWebhookException $e) {
            $this->assertStringContainsString('does not send signed webhooks', $e->getMessage());
        }
    }

    public function test_nagad_driver_checkout_return_refund_validation_and_webhook_support(): void
    {
        $opensslConfig = getenv('OPENSSL_CONF') ?: (dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf');
        $keyOptions = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        if (is_file($opensslConfig)) {
            $keyOptions['config'] = $opensslConfig;
        }

        $key = openssl_pkey_new($keyOptions);
        $this->assertNotFalse($key, 'OpenSSL RSA key generation must be available for Nagad tests.');
        $this->assertTrue(openssl_pkey_export($key, $privatePem, null, is_file($opensslConfig) ? ['config' => $opensslConfig] : []));
        $publicPem = openssl_pkey_get_details($key)['key'];

        $gateway = $this->enableGateway('nagad', [
            'merchant_id' => 'NAGADMERCHANT',
            'merchant_number' => '01700000000',
            'public_key' => $publicPem,
            'private_key' => $privatePem,
        ]);
        $driver = GatewayManager::driver($gateway);
        $this->assertFalse($driver->supportsWebhook());
        $this->assertSame([], $driver->validateCredentials($gateway->credentials));

        $badErrors = $driver->validateCredentials([
            'merchant_id' => 'NAGADMERCHANT',
            'merchant_number' => '01700000000',
            'public_key' => 'not-a-key',
            'private_key' => 'not-a-key',
        ]);
        $this->assertNotEmpty($badErrors);
        $this->assertTrue(collect($badErrors)->contains(fn ($error) => str_contains($error, 'public key')));
        $this->assertTrue(collect($badErrors)->contains(fn ($error) => str_contains($error, 'private key')));

        $user = $this->makeUser('nagad@example.com');
        $project = $this->makeProject($user);
        $payment = $this->makePendingPayment($gateway, $user, $project, $this->growthPlan());

        $state = (object) ['orderId' => null, 'mode' => 'normal'];

        $wrongKey = openssl_pkey_new($keyOptions + ['config' => $opensslConfig]);
        openssl_pkey_export($wrongKey, $wrongPrivatePem, null, ['config' => $opensslConfig]);

        $encrypt = function (string $plain) use ($publicPem): string {
            openssl_public_encrypt($plain, $encrypted, $publicPem, OPENSSL_PKCS1_PADDING);

            return base64_encode($encrypted);
        };
        $sign = function (string $plain, ?string $key = null) use ($privatePem): string {
            openssl_sign($plain, $signature, $key ?? $privatePem, OPENSSL_ALGO_SHA256);

            return base64_encode($signature);
        };

        Http::fake(function (ClientRequest $request) use ($state, $encrypt, $sign, $wrongPrivatePem) {
            $url = $request->url();

            if (str_contains($url, '/check-out/initialize/')) {
                preg_match('#/check-out/initialize/[^/]+/([^/?]+)#', $url, $matches);
                $state->orderId = urldecode($matches[1] ?? '');

                return Http::response([
                    'paymentReferenceId' => 'PAYREF1',
                    'challenge' => 'server-challenge',
                ], 200);
            }

            if (str_contains($url, '/check-out/complete/')) {
                return Http::response([
                    'status' => 'success',
                    'callBackUrl' => 'https://sandbox.mynagad.com/checkout/PAYREF1',
                ], 200);
            }

            if (str_contains($url, '/verify/payment/')) {
                $plain = json_encode([
                    'merchantId' => 'NAGADMERCHANT',
                    'orderId' => $state->orderId,
                    'amount' => '19.00',
                    'status' => 'success',
                    'statusCode' => '000',
                    'issuerPaymentRefNo' => 'ISSUER1',
                    'message' => 'Success',
                ]);

                return Http::response([
                    'sensitiveData' => $encrypt($plain),
                    'signature' => $sign($plain, $state->mode === 'tampered' ? $wrongPrivatePem : null),
                ], 200);
            }

            if (str_contains($url, '/purchase/cancel')) {
                return Http::response([
                    'status' => 'success',
                    'statusCode' => '000',
                    'cancelReferenceNo' => 'CANCEL1',
                ], 200);
            }

            return Http::response([], 404);
        });

        $checkout = $driver->createCheckout($payment);
        $this->assertSame('https://sandbox.mynagad.com/checkout/PAYREF1', $checkout['redirect_url']);
        $this->assertSame($state->orderId, $checkout['gateway_order_id']);
        $this->assertMatchesRegularExpression('/^MR\d{12}[A-Z0-9]{6}$/', $checkout['gateway_order_id']);
        Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/check-out/initialize/NAGADMERCHANT/')
            && $request->hasHeader('X-KM-Api-Version', 'v-0.2.0')
            && $request['accountNumber'] === '01700000000'
            && ! empty($request['sensitiveData'])
            && ! empty($request['signature']));

        $payment->update([
            'gateway_order_id' => $state->orderId,
            'metadata' => array_merge($payment->metadata ?? [], [
                'nagad_order_id' => $state->orderId,
                'nagad_payment_ref_id' => 'PAYREF1',
            ]),
        ]);

        $result = $driver->verifyReturn($payment, Request::create('/payments/return/nagad', 'GET', [
            'status' => 'success',
            'payment_ref_id' => 'PAYREF1',
            'order_id' => $state->orderId,
        ]));
        $this->assertSame('paid', $result['status']);
        $this->assertSame('ISSUER1', $result['gateway_payment_id']);
        $this->assertSame($state->orderId, $result['gateway_order_id']);
        $this->assertSame(1900, $result['amount']);
        $this->assertSame('BDT', $result['currency']);

        $cancelled = $driver->verifyReturn($payment, Request::create('/payments/return/nagad', 'GET', [
            'status' => 'cancel',
        ]));
        $this->assertSame('cancelled', $cancelled['status']);

        // A tampered encrypted response signature is rejected.
        $state->mode = 'tampered';
        try {
            $driver->verifyReturn($payment, Request::create('/payments/return/nagad', 'GET', [
                'payment_ref_id' => 'PAYREF1',
                'order_id' => $state->orderId,
            ]));
            $this->fail('Tampered Nagad signature should be rejected.');
        } catch (\App\Support\Payments\GatewayException $e) {
            $this->assertStringContainsString('signature verification failed', $e->getMessage());
        }
        $state->mode = 'normal';

        $payment->update(['gateway_payment_id' => 'ISSUER1']);
        $refund = $driver->refund($this->refundFor($payment, 500), $payment);
        $this->assertSame('completed', $refund['status']);
        $this->assertSame('CANCEL1', $refund['gateway_refund_id']);

        try {
            $driver->parseWebhook(Request::create('/payments/webhook/nagad', 'POST'), '{}');
            $this->fail('Nagad should reject webhooks.');
        } catch (InvalidWebhookException $e) {
            $this->assertStringContainsString('webhooks are not used', $e->getMessage());
        }
    }

    public function test_gateway_manager_resolves_all_seven_drivers_and_rejects_unknown_codes(): void
    {
        $this->assertSame(
            ['stripe', 'paypal', 'razorpay', 'paystack', 'sslcommerz', 'bkash', 'nagad'],
            array_keys(GatewayManager::DRIVERS)
        );

        foreach (GatewayManager::DRIVERS as $code => $class) {
            $gateway = PaymentGateway::query()->where('code', $code)->firstOrFail();
            $this->assertInstanceOf($class, GatewayManager::driver($gateway));
        }

        $unknown = new PaymentGateway(['code' => 'unknown', 'name' => 'Unknown']);
        $this->expectException(\InvalidArgumentException::class);
        GatewayManager::driver($unknown);
    }

    public function test_webhook_endpoint_rejects_webhooks_for_bkash_and_nagad(): void
    {
        $this->enableGateway('bkash');
        $this->enableGateway('nagad');

        $this->postJson('http://mira.localhost/payments/webhook/bkash', ['paymentID' => 'x'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Invalid webhook signature or payload.');
        $this->postJson('http://mira.localhost/payments/webhook/nagad', ['status' => 'success'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Invalid webhook signature or payload.');

        $this->assertTrue(\App\Models\PaymentEvent::query()->where('gateway_code', 'bkash')->where('status', 'invalid')->exists());
        $this->assertTrue(\App\Models\PaymentEvent::query()->where('gateway_code', 'nagad')->where('status', 'invalid')->exists());
    }
}
