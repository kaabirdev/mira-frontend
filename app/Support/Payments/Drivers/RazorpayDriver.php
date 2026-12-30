<?php

namespace App\Support\Payments\Drivers;

use App\Models\Payment;
use App\Models\Refund;
use App\Support\Payments\GatewayDriver;
use App\Support\Payments\GatewayException;
use App\Support\Payments\InvalidWebhookException;
use App\Support\Payments\Money;
use Illuminate\Http\Request;

class RazorpayDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'razorpay';
    }

    public function name(): string
    {
        return 'Razorpay';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'key_id', 'label' => 'Key ID', 'type' => 'text', 'required' => true, 'placeholder' => 'rzp_live_... or rzp_test_...', 'help' => 'Razorpay Dashboard -> Account & Settings -> API Keys.'],
            ['key' => 'key_secret', 'label' => 'Key secret', 'type' => 'secret', 'required' => true, 'placeholder' => 'Stored write-only', 'help' => 'Used for API basic auth and payment-link callback signatures.'],
            ['key' => 'webhook_secret', 'label' => 'Webhook secret', 'type' => 'secret', 'required' => true, 'placeholder' => 'Set when creating the webhook', 'help' => 'Razorpay Dashboard -> Webhooks -> secret. Used to verify X-Razorpay-Signature.'],
        ];
    }

    public function supportedCurrencies(): array
    {
        return ['INR'];
    }

    protected function apiBase(): string
    {
        return 'https://api.razorpay.com/v1';
    }

    protected function auth(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withBasicAuth((string) $this->credential('key_id'), (string) $this->credential('key_secret'));
    }

    public function createCheckout(Payment $payment): array
    {
        $payload = [
            'amount' => $payment->amount,
            'currency' => $this->currency(),
            'accept_partial' => false,
            'reference_id' => $payment->reference,
            'description' => ($payment->plan_name ?: 'Mira').' plan - '.$payment->billing_cycle.'ly',
            'customer' => array_filter([
                'name' => $payment->customer['name'] ?? null,
                'email' => $payment->customer['email'] ?? null,
                'contact' => $payment->customer['phone'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'notify' => ['sms' => false, 'email' => false],
            'reminder_enable' => false,
            'callback_url' => $this->returnUrl($payment),
            'callback_method' => 'get',
            'notes' => [
                'payment_reference' => $payment->reference,
                'payment_uuid' => $payment->uuid,
            ],
        ];

        if ($payment->expires_at) {
            $payload['expire_by'] = $payment->expires_at->timestamp;
        }

        $response = $this->auth()->post($this->apiBase().'/payment_links', $payload);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Razorpay could not create a payment link');
        }

        $data = $response->json() ?? [];
        $this->ensure(! empty($data['id']) && ! empty($data['short_url']), 'Razorpay returned an incomplete payment link.');

        return [
            'redirect_url' => (string) $data['short_url'],
            'gateway_order_id' => (string) $data['id'],
            'metadata' => ['razorpay_payment_link_id' => $data['id']],
            'response' => $this->sanitize($data),
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        if ($request->boolean('cancelled')) {
            return $this->result('cancelled', failure: 'Checkout was cancelled by the customer.');
        }

        $paymentId = (string) $request->query('razorpay_payment_id', '');
        $linkId = (string) $request->query('razorpay_payment_link_id', '');
        $linkStatus = (string) $request->query('razorpay_payment_link_status', '');
        $signature = (string) $request->query('razorpay_signature', '');
        $referenceId = (string) $request->query('razorpay_payment_link_reference_id', '');

        $this->ensure($paymentId !== '', 'Missing Razorpay payment ID.');
        $this->ensure($linkId === '' || $linkId === $payment->gateway_order_id, 'Razorpay payment link does not match this payment.');

        if ($signature !== '' && $linkId !== '') {
            $expected = hash_hmac('sha256', $linkId.'|'.$referenceId.'|'.$linkStatus.'|'.$paymentId, (string) $this->credential('key_secret'));
            if (! hash_equals($expected, $signature)) {
                return $this->result('failed', failure: 'Razorpay callback signature verification failed.');
            }
        }

        if (in_array(strtolower($linkStatus), ['cancelled', 'expired', 'failed'], true)) {
            return $this->result($linkStatus === 'failed' ? 'failed' : 'cancelled', failure: 'Razorpay payment link status: '.$linkStatus);
        }

        return $this->verifyPayment($payment, $paymentId);
    }

    protected function verifyPayment(Payment $payment, string $paymentId): array
    {
        $paymentResponse = $this->auth()->get($this->apiBase().'/payments/'.rawurlencode($paymentId));
        if (! $paymentResponse->successful()) {
            $this->failFromResponse($paymentResponse, 'Razorpay could not retrieve the payment');
        }

        $data = $paymentResponse->json() ?? [];
        $status = strtolower((string) ($data['status'] ?? ''));

        if ($status === 'authorized') {
            $capture = $this->auth()->post($this->apiBase().'/payments/'.rawurlencode($paymentId).'/capture', [
                'amount' => (int) ($data['amount'] ?? $payment->amount),
                'currency' => (string) ($data['currency'] ?? $this->currency()),
            ]);
            if ($capture->successful()) {
                $data = $capture->json() ?? $data;
                $status = strtolower((string) ($data['status'] ?? 'captured'));
            }
        }

        if (! in_array($status, ['captured'], true)) {
            if (in_array($status, ['failed'], true)) {
                return $this->result('failed', failure: (string) ($data['error_description'] ?? 'Razorpay payment failed.'), response: $this->sanitize($data));
            }

            return $this->result('pending', response: $this->sanitize($data));
        }

        $amount = (int) ($data['amount'] ?? 0);
        $currency = strtoupper((string) ($data['currency'] ?? ''));
        if ($amount !== (int) $payment->amount || $currency !== strtoupper($payment->currency)) {
            return $this->result('failed', failure: 'Razorpay amount or currency does not match the payment.', response: $this->sanitize($data));
        }

        $notesReference = $data['notes']['payment_reference'] ?? null;
        if (is_string($notesReference) && $notesReference !== '' && $notesReference !== $payment->reference) {
            return $this->result('failed', failure: 'Razorpay payment does not belong to this order.', response: $this->sanitize($data));
        }

        if ($payment->gateway_order_id) {
            $link = $this->auth()->get($this->apiBase().'/payment_links/'.rawurlencode($payment->gateway_order_id));
            if ($link->successful()) {
                $linkData = $link->json() ?? [];
                $linkReference = $linkData['reference_id'] ?? null;
                if ($linkReference !== null && $linkReference !== $payment->reference) {
                    return $this->result('failed', failure: 'Razorpay payment link reference does not match.', response: $this->sanitize($data));
                }
            }
        }

        return $this->result('paid', [
            'gateway_order_id' => $payment->gateway_order_id,
            'gateway_payment_id' => (string) ($data['id'] ?? $paymentId),
            'amount' => $amount,
            'currency' => $currency,
            'metadata' => ['razorpay_payment_id' => $data['id'] ?? $paymentId],
            'response' => $this->sanitize($data),
        ]);
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        $secret = (string) $this->credential('webhook_secret');
        $signature = (string) $request->header('X-Razorpay-Signature', '');

        if ($secret === '' || $signature === '' || ! hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature)) {
            throw new InvalidWebhookException('Razorpay webhook signature verification failed.');
        }

        $payload = json_decode($rawBody, true);
        $this->ensure(is_array($payload) && ! empty($payload['event']), 'Invalid Razorpay webhook payload.');

        $eventType = (string) $payload['event'];
        $eventId = (string) ($request->header('X-Razorpay-Event-Id') ?: hash('sha256', $rawBody));
        $entities = is_array($payload['payload'] ?? null) ? $payload['payload'] : [];
        $link = $entities['payment_link']['entity'] ?? [];
        $payment = $entities['payment']['entity'] ?? [];
        $refund = $entities['refund']['entity'] ?? [];

        $base = [
            'event_id' => $eventId,
            'event_type' => $eventType,
            'status' => 'ignored',
            'reference' => null,
            'gateway_order_id' => null,
            'gateway_payment_id' => null,
            'amount' => null,
            'currency' => null,
            'failure_reason' => null,
            'metadata' => [],
            'payload' => $this->sanitize($payload),
        ];

        if ($eventType === 'payment_link.paid' || $eventType === 'payment_link.partially_paid') {
            $entity = $link ?: $payment;
            $reference = $link['reference_id'] ?? ($payment['notes']['payment_reference'] ?? null);

            return array_merge($base, [
                'status' => $eventType === 'payment_link.paid' ? 'paid' : 'pending',
                'reference' => $reference,
                'gateway_order_id' => $link['id'] ?? null,
                'gateway_payment_id' => $payment['id'] ?? null,
                'amount' => isset($link['amount_paid']) ? (int) $link['amount_paid'] : (isset($link['amount']) ? (int) $link['amount'] : null),
                'currency' => isset($link['currency']) ? strtoupper((string) $link['currency']) : null,
                'metadata' => ['razorpay_payment_id' => $payment['id'] ?? null, 'razorpay_payment_link_id' => $link['id'] ?? null],
            ]);
        }

        if ($eventType === 'payment.captured') {
            $reference = $payment['notes']['payment_reference'] ?? $payment['notes']['reference_id'] ?? null;

            return array_merge($base, [
                'status' => 'paid',
                'reference' => $reference,
                'gateway_payment_id' => $payment['id'] ?? null,
                'amount' => isset($payment['amount']) ? (int) $payment['amount'] : null,
                'currency' => isset($payment['currency']) ? strtoupper((string) $payment['currency']) : null,
                'metadata' => ['razorpay_payment_id' => $payment['id'] ?? null],
            ]);
        }

        if ($eventType === 'payment.failed') {
            return array_merge($base, [
                'status' => 'failed',
                'reference' => $payment['notes']['payment_reference'] ?? $payment['notes']['reference_id'] ?? null,
                'gateway_payment_id' => $payment['id'] ?? null,
                'failure_reason' => (string) ($payment['error_description'] ?? 'Razorpay payment failed.'),
            ]);
        }

        if (in_array($eventType, ['refund.created', 'refund.processed', 'refund.failed'], true)) {
            $paymentId = $refund['payment_id'] ?? null;
            $status = match ($eventType) {
                'refund.processed' => 'refunded',
                'refund.failed' => 'refund_failed',
                default => 'refund_pending',
            };

            return array_merge($base, [
                'status' => $status,
                'gateway_payment_id' => $paymentId,
                'amount' => isset($refund['amount']) ? (int) $refund['amount'] : null,
                'currency' => isset($refund['currency']) ? strtoupper((string) $refund['currency']) : null,
                'metadata' => ['razorpay_refund_id' => $refund['id'] ?? null],
            ]);
        }

        return $base;
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $paymentId = $payment->metadata['razorpay_payment_id'] ?? $payment->gateway_payment_id;
        $this->ensure(is_string($paymentId) && $paymentId !== '', 'Razorpay payment ID is missing; cannot refund.');

        $response = $this->auth()->post($this->apiBase().'/payments/'.rawurlencode($paymentId).'/refund', [
            'amount' => $refund->amount,
            'speed' => 'normal',
            'receipt' => 'rfd'.str_replace('-', '', $refund->uuid),
            'notes' => ['reason' => mb_substr((string) ($refund->reason ?: 'Refund issued by Mira'), 0, 255)],
        ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Razorpay refund failed');
        }

        $data = $response->json() ?? [];
        $status = match (strtolower((string) ($data['status'] ?? ''))) {
            'processed' => 'completed',
            'pending', 'created' => 'pending',
            default => 'failed',
        };

        return [
            'status' => $status,
            'gateway_refund_id' => isset($data['id']) ? (string) $data['id'] : null,
            'failure_reason' => $status === 'failed' ? 'Razorpay rejected the refund.' : null,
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
