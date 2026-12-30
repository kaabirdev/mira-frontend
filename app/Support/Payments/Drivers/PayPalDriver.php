<?php

namespace App\Support\Payments\Drivers;

use App\Models\Payment;
use App\Models\Refund;
use App\Support\Payments\GatewayDriver;
use App\Support\Payments\GatewayException;
use App\Support\Payments\InvalidWebhookException;
use App\Support\Payments\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PayPalDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'paypal';
    }

    public function name(): string
    {
        return 'PayPal';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text', 'required' => true, 'placeholder' => 'Ae...', 'help' => 'PayPal Developer Dashboard -> Apps & Credentials -> REST API app.'],
            ['key' => 'client_secret', 'label' => 'Client secret', 'type' => 'secret', 'required' => true, 'placeholder' => 'EG...', 'help' => 'Stored write-only. Leave blank to keep the current secret.'],
            ['key' => 'webhook_id', 'label' => 'Webhook ID', 'type' => 'text', 'required' => true, 'placeholder' => 'WH-...', 'help' => 'Create a webhook with the URL shown below and paste its Webhook ID so signatures can be verified.'],
        ];
    }

    public function supportedCurrencies(): array
    {
        return ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'JPY', 'SGD', 'HKD', 'NZD', 'MYR', 'PHP', 'THB', 'BRL', 'MXN', 'PLN', 'SEK', 'NOK', 'DKK', 'CHF'];
    }

    protected function apiBase(): string
    {
        return $this->isLive() ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    protected function token(): string
    {
        $cacheKey = 'mira.paypal.token.'.sha1($this->apiBase().'|'.$this->credential('client_id').'|'.$this->credential('client_secret'));

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->http()
            ->asForm()
            ->withBasicAuth((string) $this->credential('client_id'), (string) $this->credential('client_secret'))
            ->post($this->apiBase().'/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'PayPal authentication failed');
        }

        $data = $response->json() ?? [];
        $this->ensure(! empty($data['access_token']), 'PayPal did not return an access token.');

        $ttl = max(60, (int) ($data['expires_in'] ?? 3600) - 60);
        Cache::put($cacheKey, (string) $data['access_token'], $ttl);

        return (string) $data['access_token'];
    }

    protected function auth(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withToken($this->token());
    }

    public function createCheckout(Payment $payment): array
    {
        $currency = $this->currency();
        $value = Money::toDecimal($payment->amount, $currency);

        $response = $this->auth()
            ->withHeaders(['PayPal-Request-Id' => 'checkout-'.$payment->reference])
            ->post($this->apiBase().'/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => $payment->reference,
                    'custom_id' => $payment->reference,
                    'invoice_id' => $payment->reference,
                    'description' => ($payment->plan_name ?: 'Mira').' plan - '.$payment->billing_cycle.'ly',
                    'amount' => ['currency_code' => $currency, 'value' => $value],
                ]],
                'application_context' => [
                    'brand_name' => (string) mira_setting('site.name', 'Mira'),
                    'user_action' => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                    'return_url' => $this->returnUrl($payment),
                    'cancel_url' => $this->returnUrl($payment, ['cancelled' => '1']),
                ],
            ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'PayPal could not create an order');
        }

        $data = $response->json() ?? [];
        $approve = null;
        foreach ((array) ($data['links'] ?? []) as $link) {
            if (($link['rel'] ?? '') === 'approve') {
                $approve = $link['href'] ?? null;
                break;
            }
        }

        $this->ensure(! empty($data['id']) && is_string($approve), 'PayPal returned an incomplete order.');

        return [
            'redirect_url' => $approve,
            'gateway_order_id' => (string) $data['id'],
            'metadata' => ['paypal_order_id' => $data['id']],
            'response' => ['id' => $data['id'], 'status' => $data['status'] ?? null],
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        if ($request->boolean('cancelled')) {
            return $this->result('cancelled', failure: 'Checkout was cancelled by the customer.');
        }

        $orderId = (string) ($request->query('token') ?: $payment->gateway_order_id);
        $this->ensure($orderId !== '' && $orderId === $payment->gateway_order_id, 'PayPal order does not match this payment.');

        $order = $this->fetchOrder($orderId);
        $status = strtoupper((string) ($order['status'] ?? ''));

        if ($status === 'APPROVED') {
            $capture = $this->auth()
                ->withHeaders(['PayPal-Request-Id' => 'capture-'.$payment->reference])
                ->withHeaders(['Prefer' => 'return=representation'])
                ->post($this->apiBase().'/v2/checkout/orders/'.rawurlencode($orderId).'/capture', (object) []);

            if ($capture->successful()) {
                $order = $capture->json() ?? [];
            } else {
                // A duplicate return or retry can hit an order that was already captured.
                $order = $this->fetchOrder($orderId);
            }
            $status = strtoupper((string) ($order['status'] ?? ''));
        }

        return $this->interpretOrder($payment, $order);
    }

    public function reconcile(Payment $payment): ?array
    {
        if (! $payment->gateway_order_id) {
            return null;
        }

        try {
            return $this->interpretOrder($payment, $this->fetchOrder($payment->gateway_order_id));
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function fetchOrder(string $orderId): array
    {
        $response = $this->auth()->get($this->apiBase().'/v2/checkout/orders/'.rawurlencode($orderId));
        if (! $response->successful()) {
            $this->failFromResponse($response, 'PayPal could not retrieve the order');
        }

        return $response->json() ?? [];
    }

    protected function interpretOrder(Payment $payment, array $order): array
    {
        $unit = $order['purchase_units'][0] ?? [];
        $reference = $unit['custom_id'] ?? $unit['reference_id'] ?? null;
        if ($reference !== $payment->reference) {
            return $this->result('failed', failure: 'PayPal order does not belong to this payment.');
        }

        $amount = $unit['amount'] ?? [];
        $currency = strtoupper((string) ($amount['currency_code'] ?? ''));
        $value = (string) ($amount['value'] ?? '');

        $status = strtoupper((string) ($order['status'] ?? ''));
        if ($status === 'COMPLETED') {
            $capture = $unit['payments']['captures'][0] ?? [];
            $captureStatus = strtoupper((string) ($capture['status'] ?? 'COMPLETED'));
            if (! in_array($captureStatus, ['COMPLETED', 'PENDING'], true)) {
                return $this->result('failed', failure: 'PayPal capture status: '.$captureStatus, response: $this->sanitize($order));
            }
            if ($captureStatus === 'COMPLETED' && ! $this->amountMatches($payment, $value, $currency)) {
                return $this->result('failed', failure: 'PayPal amount does not match the payment.', response: $this->sanitize($order));
            }

            return $this->result($captureStatus === 'COMPLETED' ? 'paid' : 'pending', [
                'gateway_order_id' => $order['id'] ?? $payment->gateway_order_id,
                'gateway_payment_id' => $capture['id'] ?? null,
                'amount' => Money::toMinor($value, $currency),
                'currency' => $currency,
                'metadata' => [
                    'paypal_order_id' => $order['id'] ?? null,
                    'paypal_capture_id' => $capture['id'] ?? null,
                    'payer_email' => $order['payer']['email_address'] ?? null,
                ],
                'response' => $this->sanitize($order),
            ]);
        }

        if (in_array($status, ['VOIDED', 'PAYER_ACTION_REQUIRED'], true)) {
            return $this->result($status === 'VOIDED' ? 'cancelled' : 'pending', failure: $status === 'VOIDED' ? 'PayPal order was voided.' : null, response: $this->sanitize($order));
        }

        return $this->result('pending', response: $this->sanitize($order));
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        $payload = json_decode($rawBody, true);
        $this->ensure(is_array($payload) && ! empty($payload['id']) && ! empty($payload['event_type']), 'Invalid PayPal webhook payload.');

        $verification = $this->auth()->post($this->apiBase().'/v1/notifications/verify-webhook-signature', [
            'auth_algo' => (string) $request->header('PayPal-Auth-Algo', ''),
            'cert_url' => (string) $request->header('PayPal-Cert-Url', ''),
            'transmission_id' => (string) $request->header('PayPal-Transmission-Id', ''),
            'transmission_sig' => (string) $request->header('PayPal-Transmission-Sig', ''),
            'transmission_time' => (string) $request->header('PayPal-Transmission-Time', ''),
            'webhook_id' => (string) $this->credential('webhook_id'),
            'webhook_event' => $payload,
        ]);

        if (! $verification->successful() || ($verification->json('verification_status') ?? '') !== 'SUCCESS') {
            throw new InvalidWebhookException('PayPal webhook signature verification failed.');
        }

        $eventType = (string) $payload['event_type'];
        $resource = is_array($payload['resource'] ?? null) ? $payload['resource'] : [];
        $orderId = $resource['supplementary_data']['related_ids']['order_id'] ?? null;

        $base = [
            'event_id' => (string) $payload['id'],
            'event_type' => $eventType,
            'status' => 'ignored',
            'reference' => $resource['custom_id'] ?? $resource['invoice_id'] ?? null,
            'gateway_order_id' => $orderId,
            'gateway_payment_id' => null,
            'amount' => null,
            'currency' => null,
            'failure_reason' => null,
            'metadata' => [],
            'payload' => $this->sanitize($payload),
        ];

        if (in_array($eventType, ['CHECKOUT.ORDER.APPROVED'], true)) {
            return array_merge($base, ['status' => 'pending', 'gateway_order_id' => $resource['id'] ?? $orderId]);
        }

        if (in_array($eventType, ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING'], true)) {
            $currency = strtoupper((string) ($resource['amount']['currency_code'] ?? ''));
            $value = (string) ($resource['amount']['value'] ?? '0');

            return array_merge($base, [
                'status' => $eventType === 'PAYMENT.CAPTURE.COMPLETED' ? 'paid' : 'pending',
                'gateway_payment_id' => $resource['id'] ?? null,
                'amount' => Money::toMinor($value, $currency),
                'currency' => $currency,
                'metadata' => ['paypal_capture_id' => $resource['id'] ?? null, 'paypal_order_id' => $orderId],
            ]);
        }

        if (in_array($eventType, ['PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.DECLINED', 'PAYMENT.CAPTURE.FAILED'], true)) {
            return array_merge($base, [
                'status' => 'failed',
                'gateway_payment_id' => $resource['id'] ?? null,
                'failure_reason' => 'PayPal capture failed: '.$eventType,
            ]);
        }

        if (in_array($eventType, ['PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.REVERSED'], true)) {
            $currency = strtoupper((string) ($resource['amount']['currency_code'] ?? ''));
            $value = (string) ($resource['amount']['value'] ?? '0');

            return array_merge($base, [
                'status' => 'refunded',
                'gateway_payment_id' => $resource['id'] ?? null,
                'amount' => Money::toMinor($value, $currency),
                'currency' => $currency,
                'metadata' => ['paypal_refund_from' => $resource['id'] ?? null],
            ]);
        }

        return $base;
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $captureId = $payment->metadata['paypal_capture_id'] ?? $payment->gateway_payment_id;
        $this->ensure(is_string($captureId) && $captureId !== '', 'PayPal capture ID is missing; cannot refund.');

        $response = $this->auth()
            ->withHeaders(['PayPal-Request-Id' => 'refund-'.$refund->idempotency_key])
            ->post($this->apiBase().'/v2/payments/captures/'.rawurlencode($captureId).'/refund', [
                'amount' => [
                    'value' => Money::toDecimal($refund->amount, $refund->currency),
                    'currency_code' => $refund->currency,
                ],
                'note_to_payer' => mb_substr((string) ($refund->reason ?: 'Refund issued by Mira'), 0, 255),
            ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'PayPal refund failed');
        }

        $data = $response->json() ?? [];
        $status = match (strtoupper((string) ($data['status'] ?? ''))) {
            'COMPLETED' => 'completed',
            'PENDING' => 'pending',
            default => 'failed',
        };

        return [
            'status' => $status,
            'gateway_refund_id' => isset($data['id']) ? (string) $data['id'] : null,
            'failure_reason' => $status === 'failed' ? 'PayPal did not accept the refund.' : null,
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
        return $data;
    }
}
