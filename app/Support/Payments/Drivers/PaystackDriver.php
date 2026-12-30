<?php

namespace App\Support\Payments\Drivers;

use App\Models\Payment;
use App\Models\Refund;
use App\Support\Payments\GatewayDriver;
use App\Support\Payments\InvalidWebhookException;
use Illuminate\Http\Request;

class PaystackDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'paystack';
    }

    public function name(): string
    {
        return 'Paystack';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'secret', 'required' => true, 'placeholder' => 'sk_live_... or sk_test_...', 'help' => 'Paystack Dashboard -> Settings -> API Keys & Webhooks. Webhooks are signed with this key.'],
            ['key' => 'public_key', 'label' => 'Public key', 'type' => 'text', 'required' => false, 'placeholder' => 'pk_live_... or pk_test_...', 'help' => 'Optional. Stored for reference.'],
        ];
    }

    public function supportedCurrencies(): array
    {
        return ['NGN', 'GHS', 'ZAR', 'KES', 'USD'];
    }

    protected function apiBase(): string
    {
        return 'https://api.paystack.co';
    }

    protected function auth(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withToken((string) $this->credential('secret_key'));
    }

    public function createCheckout(Payment $payment): array
    {
        $response = $this->auth()->post($this->apiBase().'/transaction/initialize', [
            'email' => $payment->customer['email'] ?? optional($payment->user)->email,
            'amount' => $payment->amount,
            'currency' => $this->currency(),
            'reference' => $payment->reference,
            'callback_url' => $this->returnUrl($payment),
            'metadata' => [
                'payment_reference' => $payment->reference,
                'payment_uuid' => $payment->uuid,
                'plan' => $payment->plan_name,
                'project_id' => $payment->project_id,
            ],
        ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Paystack could not initialize the transaction');
        }

        $data = $response->json('data') ?? [];
        $this->ensure(! empty($data['authorization_url']) && ! empty($data['reference']), 'Paystack returned an incomplete transaction.');

        return [
            'redirect_url' => (string) $data['authorization_url'],
            'gateway_order_id' => (string) $data['reference'],
            'metadata' => ['paystack_reference' => $data['reference'], 'paystack_access_code' => $data['access_code'] ?? null],
            'response' => $this->sanitize($response->json() ?? []),
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        if ($request->boolean('cancelled')) {
            return $this->result('cancelled', failure: 'Checkout was cancelled by the customer.');
        }

        return $this->verifyTransaction($payment);
    }

    public function reconcile(Payment $payment): ?array
    {
        try {
            return $this->verifyTransaction($payment);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function verifyTransaction(Payment $payment): array
    {
        $reference = $payment->reference;
        $response = $this->auth()->get($this->apiBase().'/transaction/verify/'.rawurlencode($reference));

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Paystack could not verify the transaction');
        }

        $data = $response->json('data') ?? [];
        $status = strtolower((string) ($data['status'] ?? ''));
        $returnedRef = (string) ($data['reference'] ?? '');
        if ($returnedRef !== '' && $returnedRef !== $payment->reference) {
            return $this->result('failed', failure: 'Paystack reference does not match this payment.');
        }

        $currency = strtoupper((string) ($data['currency'] ?? ''));
        $amount = (int) ($data['amount'] ?? 0);

        if ($status === 'success') {
            if (! $this->amountMatches($payment, $amount / 100, $currency)) {
                return $this->result('failed', failure: 'Paystack amount or currency does not match the payment.', response: $this->sanitize($response->json() ?? []));
            }

            return $this->result('paid', [
                'gateway_order_id' => $returnedRef ?: $payment->gateway_order_id,
                'gateway_payment_id' => isset($data['id']) ? (string) $data['id'] : null,
                'amount' => $amount,
                'currency' => $currency,
                'metadata' => [
                    'paystack_reference' => $returnedRef,
                    'paystack_channel' => $data['channel'] ?? null,
                    'paystack_fees' => $data['fees'] ?? null,
                    'paystack_gateway_response' => $data['gateway_response'] ?? null,
                ],
                'response' => $this->sanitize($response->json() ?? []),
            ]);
        }

        if (in_array($status, ['failed', 'reversed'], true)) {
            return $this->result('failed', failure: (string) ($data['gateway_response'] ?? 'Paystack transaction failed.'), response: $this->sanitize($response->json() ?? []));
        }

        if ($status === 'abandoned') {
            return $this->result('cancelled', failure: 'Paystack transaction was abandoned.', response: $this->sanitize($response->json() ?? []));
        }

        return $this->result('pending', response: $this->sanitize($response->json() ?? []));
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        $secret = (string) $this->credential('secret_key');
        $signature = (string) $request->header('x-paystack-signature', '');

        if ($secret === '' || $signature === '' || ! hash_equals(hash_hmac('sha512', $rawBody, $secret), $signature)) {
            throw new InvalidWebhookException('Paystack webhook signature verification failed.');
        }

        $payload = json_decode($rawBody, true);
        $this->ensure(is_array($payload) && ! empty($payload['event']), 'Invalid Paystack webhook payload.');

        $eventType = (string) $payload['event'];
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $base = [
            'event_id' => hash('sha256', $rawBody),
            'event_type' => $eventType,
            'status' => 'ignored',
            'reference' => $data['reference'] ?? null,
            'gateway_order_id' => $data['reference'] ?? null,
            'gateway_payment_id' => isset($data['id']) ? (string) $data['id'] : null,
            'amount' => null,
            'currency' => null,
            'failure_reason' => null,
            'metadata' => [],
            'payload' => $this->sanitize($payload),
        ];

        if ($eventType === 'charge.success') {
            $currency = strtoupper((string) ($data['currency'] ?? ''));

            return array_merge($base, [
                'status' => strtolower((string) ($data['status'] ?? '')) === 'success' ? 'paid' : 'pending',
                'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
                'currency' => $currency,
                'metadata' => [
                    'paystack_reference' => $data['reference'] ?? null,
                    'paystack_channel' => $data['channel'] ?? null,
                ],
            ]);
        }

        if (in_array($eventType, ['refund.processed', 'refund.pending', 'refund.failed'], true)) {
            $transaction = $data['transaction'] ?? [];
            $transactionRef = is_array($transaction) ? ($transaction['reference'] ?? null) : null;
            $transactionId = is_array($transaction) ? ($transaction['id'] ?? null) : null;

            return array_merge($base, [
                'status' => $eventType === 'refund.processed' ? 'refunded' : ($eventType === 'refund.failed' ? 'refund_failed' : 'refund_pending'),
                'reference' => $transactionRef,
                'gateway_payment_id' => $transactionId !== null ? (string) $transactionId : null,
                'amount' => isset($data['amount']) ? (int) $data['amount'] : null,
                'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
                'metadata' => ['paystack_refund_id' => $data['id'] ?? null],
            ]);
        }

        return $base;
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $response = $this->auth()->post($this->apiBase().'/refund', [
            'transaction' => $payment->gateway_payment_id ?: $payment->reference,
            'amount' => $refund->amount,
            'merchant_note' => mb_substr((string) ($refund->reason ?: 'Refund issued by Mira'), 0, 255),
        ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Paystack refund failed');
        }

        $data = $response->json('data') ?? [];
        $status = strtolower((string) ($data['status'] ?? 'pending'));
        $mapped = in_array($status, ['processed', 'success'], true) ? 'completed' : (in_array($status, ['failed'], true) ? 'failed' : 'pending');

        return [
            'status' => $mapped,
            'gateway_refund_id' => isset($data['id']) ? (string) $data['id'] : null,
            'failure_reason' => $mapped === 'failed' ? (string) ($data['message'] ?? 'Paystack rejected the refund.') : null,
            'response' => $this->sanitize($response->json() ?? []),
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
