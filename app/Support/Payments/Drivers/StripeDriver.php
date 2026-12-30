<?php

namespace App\Support\Payments\Drivers;

use App\Models\Payment;
use App\Models\Refund;
use App\Support\Payments\GatewayDriver;
use App\Support\Payments\GatewayException;
use App\Support\Payments\InvalidWebhookException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;

class StripeDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'stripe';
    }

    public function name(): string
    {
        return 'Stripe';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_... or sk_test_...', 'help' => 'Stripe Dashboard -> Developers -> API keys. Use sk_test_... in Sandbox mode and sk_live_... in Live mode.'],
            ['key' => 'publishable_key', 'label' => 'Publishable key', 'type' => 'text', 'required' => false, 'placeholder' => 'pk_live_... or pk_test_...', 'help' => 'Optional. Stored for reference; checkout uses Stripe-hosted sessions.'],
            ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'secret', 'required' => true, 'placeholder' => 'whsec_...', 'help' => 'Starts with whsec_. In Stripe open Developers -> Webhooks -> your endpoint -> Signing secret (or copy it from stripe listen output). Paste the secret here, not the webhook URL.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<int, string>
     */
    public function validateCredentials(array $credentials): array
    {
        $errors = parent::validateCredentials($credentials);
        $live = $this->gateway->mode === 'live';

        $secret = trim((string) ($credentials['secret_key'] ?? ''));
        if ($secret !== '') {
            if (preg_match('#^https?://#i', $secret) || str_contains($secret, '/payments/webhook/')) {
                $errors[] = 'Stripe Secret key looks like a URL. Paste the API secret key from Stripe Dashboard -> Developers -> API keys.';
            } elseif (! preg_match('/^(sk|rk)_(test|live)_/', $secret)) {
                $errors[] = 'Stripe Secret key must start with sk_test_ or sk_live_ (or rk_test_/rk_live_ for a restricted key).';
            } else {
                $isTestKey = str_starts_with($secret, 'sk_test_') || str_starts_with($secret, 'rk_test_');
                if ($live && $isTestKey) {
                    $errors[] = 'Stripe Secret key is a test key but the gateway is set to Live mode.';
                } elseif (! $live && ! $isTestKey) {
                    $errors[] = 'Stripe Secret key is a live key but the gateway is set to Sandbox mode.';
                }
            }
        }

        $publishable = trim((string) ($credentials['publishable_key'] ?? ''));
        if ($publishable !== '') {
            if (! preg_match('/^pk_(test|live)_/', $publishable)) {
                $errors[] = 'Stripe Publishable key must start with pk_test_ or pk_live_.';
            } else {
                $isTestKey = str_starts_with($publishable, 'pk_test_');
                if ($live && $isTestKey) {
                    $errors[] = 'Stripe Publishable key is a test key but the gateway is set to Live mode.';
                } elseif (! $live && ! $isTestKey) {
                    $errors[] = 'Stripe Publishable key is a live key but the gateway is set to Sandbox mode.';
                }
            }
        }

        $webhook = trim((string) ($credentials['webhook_secret'] ?? ''));
        if ($webhook !== '') {
            if (preg_match('#^https?://#i', $webhook) || str_contains($webhook, '/payments/webhook/')) {
                $errors[] = 'Stripe Webhook signing secret looks like a URL. Copy the whsec_... signing secret from the Stripe webhook endpoint (or stripe listen) and paste that instead.';
            } elseif (! str_starts_with($webhook, 'whsec_')) {
                $errors[] = 'Stripe Webhook signing secret must start with whsec_.';
            }
        }

        return $errors;
    }

    public function supportedCurrencies(): array
    {
        return ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'NZD', 'SGD', 'HKD', 'JPY', 'INR', 'MYR', 'THB', 'BRL', 'MXN', 'SEK', 'NOK', 'DKK', 'CHF', 'PLN', 'CZK', 'AED', 'SAR', 'ZAR'];
    }

    protected function apiBase(): string
    {
        return 'https://api.stripe.com/v1';
    }

    protected function auth(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withToken((string) $this->credential('secret_key'));
    }

    protected function encodeForm(array $params): string
    {
        return str_replace('%7BCHECKOUT_SESSION_ID%7D', '{CHECKOUT_SESSION_ID}', http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    public function createCheckout(Payment $payment): array
    {
        $params = [
            'mode' => 'payment',
            // Append the placeholder after returnUrl() so its query encoder does not
            // turn the braces into %7B...%7D and prevent Stripe from substituting it.
            'success_url' => $this->returnUrl($payment).'&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $this->returnUrl($payment, ['cancelled' => '1']),
            'client_reference_id' => $payment->reference,
            'customer_email' => $payment->customer['email'] ?? null,
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($this->currency()),
                    'product_data' => ['name' => ($payment->plan_name ?: 'Mira').' plan - '.$payment->billing_cycle.'ly'],
                    'unit_amount' => $payment->amount,
                ],
                'quantity' => 1,
            ]],
            'metadata' => [
                'payment_reference' => $payment->reference,
                'payment_uuid' => $payment->uuid,
            ],
            'payment_intent_data' => [
                'metadata' => ['payment_reference' => $payment->reference],
            ],
        ];

        $response = $this->auth()
            ->withHeaders(['Content-Type' => 'application/x-www-form-urlencoded'])
            ->withBody($this->encodeForm(array_filter($params, fn ($v) => $v !== null)), 'application/x-www-form-urlencoded')
            ->post($this->apiBase().'/checkout/sessions');

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Stripe could not create a checkout session');
        }

        $data = $response->json();
        $this->ensure(! empty($data['url']) && ! empty($data['id']), 'Stripe returned an incomplete checkout session.');

        return [
            'redirect_url' => (string) $data['url'],
            'gateway_order_id' => (string) $data['id'],
            'metadata' => ['stripe_session_id' => $data['id']],
            'response' => $this->sanitize($data),
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        if ($request->boolean('cancelled')) {
            return $this->result('cancelled', failure: 'Checkout was cancelled by the customer.');
        }

        $sessionId = (string) ($request->query('session_id') ?: $payment->gateway_order_id);
        $this->ensure($sessionId !== '', 'Missing Stripe checkout session ID.');

        $response = $this->auth()->get($this->apiBase().'/checkout/sessions/'.rawurlencode($sessionId));

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Stripe could not verify the checkout session');
        }

        return $this->interpretSession($payment, $response->json() ?? []);
    }

    public function reconcile(Payment $payment): ?array
    {
        if (! $payment->gateway_order_id) {
            return null;
        }

        $response = $this->auth()->get($this->apiBase().'/checkout/sessions/'.rawurlencode($payment->gateway_order_id));
        if (! $response->successful()) {
            return null;
        }

        return $this->interpretSession($payment, $response->json() ?? []);
    }

    protected function interpretSession(Payment $payment, array $session): array
    {
        $reference = $session['metadata']['payment_reference'] ?? $session['client_reference_id'] ?? null;
        if ($reference !== $payment->reference) {
            return $this->result('failed', failure: 'Stripe session does not belong to this payment.');
        }

        $currency = strtoupper((string) ($session['currency'] ?? ''));
        $amount = (int) ($session['amount_total'] ?? 0);
        $status = (string) ($session['status'] ?? '');
        $paymentStatus = (string) ($session['payment_status'] ?? '');

        if ($paymentStatus === 'paid' && $this->amountMatches($payment, $amount / 100, $currency)) {
            return $this->result('paid', [
                'gateway_order_id' => $session['id'] ?? $payment->gateway_order_id,
                'gateway_payment_id' => is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : ($session['payment_intent']['id'] ?? null),
                'amount' => $amount,
                'currency' => $currency,
                'metadata' => ['stripe_session_id' => $session['id'] ?? null],
                'response' => $this->sanitize($session),
            ]);
        }

        if ($status === 'expired') {
            return $this->result('cancelled', failure: 'Stripe checkout session expired.');
        }

        if (in_array($status, ['complete'], true) && $paymentStatus !== 'paid' && $paymentStatus !== 'no_payment_required') {
            return $this->result('pending', response: $this->sanitize($session));
        }

        return $this->result('pending', response: $this->sanitize($session));
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        $this->verifySignature((string) $request->header('Stripe-Signature', ''), $rawBody);

        $payload = json_decode($rawBody, true);
        $this->ensure(is_array($payload), 'Invalid Stripe webhook payload.');
        $this->ensure(! empty($payload['id']) && ! empty($payload['type']), 'Stripe webhook is missing id or type.');

        $type = (string) $payload['type'];
        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];

        $base = [
            'event_id' => (string) $payload['id'],
            'event_type' => $type,
            'status' => 'ignored',
            'reference' => $object['metadata']['payment_reference'] ?? $object['client_reference_id'] ?? null,
            'gateway_order_id' => null,
            'gateway_payment_id' => null,
            'amount' => null,
            'currency' => null,
            'failure_reason' => null,
            'metadata' => [],
            'payload' => $this->sanitize($payload),
        ];

        if (in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            if (($object['payment_status'] ?? '') !== 'paid') {
                $base['status'] = 'pending';

                return $base;
            }

            return array_merge($base, [
                'status' => 'paid',
                'reference' => $object['metadata']['payment_reference'] ?? $object['client_reference_id'] ?? null,
                'gateway_order_id' => $object['id'] ?? null,
                'gateway_payment_id' => is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : ($object['payment_intent']['id'] ?? null),
                'amount' => isset($object['amount_total']) ? (int) $object['amount_total'] : null,
                'currency' => isset($object['currency']) ? strtoupper((string) $object['currency']) : null,
                'metadata' => ['stripe_session_id' => $object['id'] ?? null],
            ]);
        }

        if ($type === 'checkout.session.async_payment_failed') {
            return array_merge($base, [
                'status' => 'failed',
                'gateway_order_id' => $object['id'] ?? null,
                'gateway_payment_id' => is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : ($object['payment_intent']['id'] ?? null),
                'failure_reason' => $object['last_payment_error']['message'] ?? 'Stripe reported the payment as failed.',
            ]);
        }

        if ($type === 'payment_intent.payment_failed') {
            return array_merge($base, [
                'status' => 'failed',
                'gateway_payment_id' => $object['id'] ?? null,
                'failure_reason' => $object['last_payment_error']['message'] ?? 'Stripe reported the payment as failed.',
            ]);
        }

        if ($type === 'checkout.session.expired') {
            return array_merge($base, [
                'status' => 'cancelled',
                'gateway_order_id' => $object['id'] ?? null,
                'gateway_payment_id' => is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : null,
                'failure_reason' => 'Stripe checkout session expired.',
            ]);
        }

        if ($type === 'payment_intent.succeeded') {
            return array_merge($base, [
                'status' => 'paid',
                'gateway_payment_id' => $object['id'] ?? null,
                'amount' => isset($object['amount_received']) ? (int) $object['amount_received'] : (isset($object['amount']) ? (int) $object['amount'] : null),
                'currency' => isset($object['currency']) ? strtoupper((string) $object['currency']) : null,
            ]);
        }

        if ($type === 'charge.refunded') {
            return array_merge($base, [
                'status' => 'refunded',
                'gateway_payment_id' => is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : ($object['payment_intent']['id'] ?? null),
                'amount' => isset($object['amount_refunded']) ? (int) $object['amount_refunded'] : null,
                'currency' => isset($object['currency']) ? strtoupper((string) $object['currency']) : null,
                'metadata' => [
                    'charge_id' => $object['id'] ?? null,
                    // Charge.refunded reports the cumulative total refunded on the charge.
                    'refund_amount_cumulative' => true,
                ],
            ]);
        }

        if (in_array($type, ['refund.updated', 'refund.created', 'charge.refund.updated', 'refund.failed'], true)) {
            $refundStatus = strtolower((string) ($object['status'] ?? ''));
            $mappedStatus = match (true) {
                $type === 'refund.failed', in_array($refundStatus, ['failed', 'canceled', 'cancelled'], true) => 'refund_failed',
                $refundStatus === 'succeeded' => 'refunded',
                default => 'refund_pending',
            };

            return array_merge($base, [
                'status' => $mappedStatus,
                'gateway_payment_id' => is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : null,
                'amount' => isset($object['amount']) ? (int) $object['amount'] : null,
                'currency' => isset($object['currency']) ? strtoupper((string) $object['currency']) : null,
                'failure_reason' => $mappedStatus === 'refund_failed'
                    ? ($object['failure_reason'] ?? 'Stripe reported the refund as failed.')
                    : null,
                'metadata' => [
                    'stripe_refund_id' => $object['id'] ?? null,
                    'charge_id' => $object['charge'] ?? null,
                    'refund_uuid' => $object['metadata']['refund_uuid'] ?? null,
                    'refund_amount_cumulative' => false,
                ],
            ]);
        }

        return $base;
    }

    protected function verifySignature(string $header, string $rawBody): void
    {
        $secret = (string) $this->credential('webhook_secret');
        if ($secret === '') {
            throw new InvalidWebhookException('Stripe webhook secret is not configured.');
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't') {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $signatures[] = $pair[1];
            }
        }

        if (! $timestamp || $signatures === []) {
            throw new InvalidWebhookException('Missing Stripe signature headers.');
        }

        $tolerance = (int) config('mira.webhook_tolerance', 300);
        if (abs(time() - $timestamp) > $tolerance) {
            throw new InvalidWebhookException('Stripe webhook timestamp is outside the tolerance window.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new InvalidWebhookException('Stripe webhook signature verification failed.');
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $intent = $payment->gateway_payment_id ?: ($payment->metadata['payment_intent'] ?? null);
        $this->ensure(is_string($intent) && $intent !== '', 'Stripe payment intent is missing; cannot refund.');

        $response = $this->auth()
            ->withHeaders([
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Idempotency-Key' => $refund->idempotency_key,
            ])
            ->withBody($this->encodeForm([
                'payment_intent' => $intent,
                'amount' => $refund->amount,
                'metadata' => ['refund_uuid' => $refund->uuid, 'reason' => $refund->reason],
            ]), 'application/x-www-form-urlencoded')
            ->post($this->apiBase().'/refunds');

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Stripe refund failed');
        }

        $data = $response->json() ?? [];
        $status = match ((string) ($data['status'] ?? '')) {
            'succeeded' => 'completed',
            'pending' => 'pending',
            default => 'failed',
        };

        return [
            'status' => $status,
            'gateway_refund_id' => isset($data['id']) ? (string) $data['id'] : null,
            'failure_reason' => $status === 'failed' ? (string) ($data['failure_reason'] ?? 'Stripe rejected the refund.') : null,
            'response' => $this->sanitize($data),
        ];
    }

    protected function result(string $status, array $data = [], ?string $failure = null, array $response = []): array
    {
        $result = array_merge([
            'status' => $status,
            'gateway_order_id' => null,
            'gateway_payment_id' => null,
            'amount' => null,
            'currency' => null,
            'failure_reason' => $failure,
            'metadata' => [],
            'response' => [],
        ], $data);

        if ($response !== []) {
            $result['response'] = $response;
        }

        return $result;
    }

    protected function sanitize(array $data): array
    {
        unset($data['client_secret'], $data['secret']);

        return $data;
    }
}
