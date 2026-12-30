<?php

namespace App\Support\Payments\Drivers;

use App\Models\Payment;
use App\Models\Refund;
use App\Support\Payments\GatewayDriver;
use App\Support\Payments\GatewayException;
use App\Support\Payments\InvalidWebhookException;
use App\Support\Payments\Money;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class BkashDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'bkash';
    }

    public function name(): string
    {
        return 'bKash';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'app_key', 'label' => 'App key', 'type' => 'text', 'required' => true, 'placeholder' => 'bKash app key', 'help' => 'From the bKash Merchant (PGW) portal -> Tokenized Checkout credentials.'],
            ['key' => 'app_secret', 'label' => 'App secret', 'type' => 'secret', 'required' => true, 'placeholder' => 'Stored write-only', 'help' => 'Used with the grant-token API.'],
            ['key' => 'username', 'label' => 'Username', 'type' => 'text', 'required' => true, 'placeholder' => 'bKash API username', 'help' => 'Sent as the username header on token grant.'],
            ['key' => 'password', 'label' => 'Password', 'type' => 'secret', 'required' => true, 'placeholder' => 'Stored write-only', 'help' => 'Sent as the password header on token grant.'],
        ];
    }

    public function supportedCurrencies(): array
    {
        return ['BDT'];
    }

    public function supportsWebhook(): bool
    {
        return false;
    }

    protected function apiBase(): string
    {
        return $this->isLive()
            ? 'https://tokenized.pay.bka.sh/v2/tokenized-checkout'
            : 'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout';
    }

    protected function cacheKey(): string
    {
        return 'mira.bkash.token.'.sha1($this->apiBase().'|'.$this->credential('app_key').'|'.$this->credential('username'));
    }

    protected function token(bool $forceRefresh = false): string
    {
        $key = $this->cacheKey();
        $cached = Cache::get($key);

        if (! $forceRefresh && is_array($cached) && ! empty($cached['id_token']) && (int) ($cached['expires_at'] ?? 0) > time()) {
            return (string) $cached['id_token'];
        }

        if (is_array($cached) && ! empty($cached['refresh_token'])) {
            $refresh = $this->http()
                ->withHeaders(['X-APP-Key' => (string) $this->credential('app_key')])
                ->post($this->apiBase().'/token/refresh', [
                    'app_key' => (string) $this->credential('app_key'),
                    'refresh_token' => (string) $cached['refresh_token'],
                ]);

            if ($refresh->successful() && ! empty($refresh->json('id_token'))) {
                return $this->storeToken($key, $refresh->json() ?? [], (string) ($cached['refresh_token'] ?? ''), (int) ($cached['expires_at'] ?? (time() + 3300)));
            }
        }

        $response = $this->http()
            ->withHeaders([
                'username' => (string) $this->credential('username'),
                'password' => (string) $this->credential('password'),
                'Content-Type' => 'application/json',
            ])
            ->post($this->apiBase().'/token/grant', [
                'app_key' => (string) $this->credential('app_key'),
                'app_secret' => (string) $this->credential('app_secret'),
            ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'bKash authentication failed');
        }

        $data = $response->json() ?? [];
        $this->ensure(! empty($data['id_token']), 'bKash did not return an access token.');

        return $this->storeToken($key, $data, (string) ($data['refresh_token'] ?? ''), time() + 3300);
    }

    protected function storeToken(string $key, array $data, string $refreshToken, int $fallbackExpiry): string
    {
        $expiresIn = max(60, (int) ($data['expires_in'] ?? 3600) - 60);
        $expiresAt = min($fallbackExpiry, time() + $expiresIn);
        Cache::put($key, [
            'id_token' => (string) $data['id_token'],
            'refresh_token' => (string) ($data['refresh_token'] ?? $refreshToken),
            'expires_at' => $expiresAt,
        ], $expiresIn);

        return (string) $data['id_token'];
    }

    protected function auth(): \Illuminate\Http\Client\PendingRequest
    {
        return $this->http()->withHeaders([
            'Authorization' => $this->token(),
            'X-APP-Key' => (string) $this->credential('app_key'),
            'Content-Type' => 'application/json',
        ]);
    }

    /**
     * Execute a request and refresh the token once if bKash reports 401.
     *
     * @param  callable(\Illuminate\Http\Client\PendingRequest): Response  $callback
     */
    protected function withToken(callable $callback): Response
    {
        $response = $callback($this->auth());
        if ($response->status() === 401) {
            Cache::forget($this->cacheKey());
            $this->token(true);
            $response = $callback($this->auth());
        }

        return $response;
    }

    public function createCheckout(Payment $payment): array
    {
        $response = $this->withToken(fn ($http) => $http->post($this->apiBase().'/payment/create', [
            'mode' => '0011',
            'payerReference' => $payment->customer['phone'] ?? $payment->user?->email ?? $payment->reference,
            'callbackURL' => $this->returnUrl($payment),
            'amount' => Money::toDecimal($payment->amount, $this->currency()),
            'currency' => $this->currency(),
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->reference,
        ]));

        if (! $response->successful()) {
            $this->failFromResponse($response, 'bKash could not create the payment');
        }

        $data = $response->json() ?? [];
        $url = $data['bkashURL'] ?? $data['bkashUrl'] ?? null;
        $this->ensure(
            (string) ($data['statusCode'] ?? '') === '0000' && ! empty($data['paymentID']) && is_string($url),
            'bKash rejected the payment: '.($data['statusMessage'] ?? 'unknown error')
        );

        return [
            'redirect_url' => $url,
            'gateway_order_id' => (string) $data['paymentID'],
            'metadata' => ['bkash_payment_id' => (string) $data['paymentID']],
            'response' => $this->sanitize($data),
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        $paymentId = (string) ($request->query('paymentID') ?: $request->input('paymentID') ?: $payment->gateway_order_id);
        $this->ensure($paymentId !== '' && $paymentId === $payment->gateway_order_id, 'bKash payment ID does not match this payment.');

        $status = strtolower((string) $request->query('status', $request->input('status', '')));
        if (in_array($status, ['failure', 'cancel', 'cancelled'], true)) {
            $queried = $this->queryPaymentById($paymentId);
            if ($queried && $this->isSuccess($queried)) {
                return $this->interpretPayment($payment, $queried);
            }
            if ($queried && $this->isFailed($queried)) {
                return $this->interpretPayment($payment, $queried);
            }

            return $this->result($status === 'cancel' || $status === 'cancelled' ? 'cancelled' : 'failed', failure: 'bKash checkout was '.$status.'.', response: $queried ?? []);
        }

        $execute = $this->withToken(fn ($http) => $http->post($this->apiBase().'/payment/execute', [
            'paymentID' => $paymentId,
        ]));

        $data = $execute->successful() ? ($execute->json() ?? []) : [];
        if (! $this->isSuccess($data)) {
            // Execute is only valid once. If it timed out, was already executed, or errored, query the status.
            $queried = $this->queryPaymentById($paymentId);
            if ($queried && ($this->isSuccess($queried) || $this->isFailed($queried) || $this->isPending($queried))) {
                $data = $queried;
            } elseif (! $execute->successful()) {
                $this->failFromResponse($execute, 'bKash could not execute the payment');
            }
        }

        return $this->interpretPayment($payment, $data);
    }

    public function reconcile(Payment $payment): ?array
    {
        $paymentId = $payment->metadata['bkash_payment_id'] ?? $payment->gateway_order_id;
        if (! $paymentId) {
            return null;
        }

        try {
            $data = $this->queryPaymentById((string) $paymentId);
            if (! $data) {
                return null;
            }

            return $this->interpretPayment($payment, $data);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function queryPaymentById(string $paymentId): ?array
    {
        $response = $this->withToken(fn ($http) => $http->post($this->apiBase().'/query/payment', [
            'paymentID' => $paymentId,
        ]));

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    protected function isSuccess(array $data): bool
    {
        return (string) ($data['statusCode'] ?? '') === '0000'
            && strtolower((string) ($data['transactionStatus'] ?? '')) === 'completed'
            && ! empty($data['trxID']);
    }

    protected function isPending(array $data): bool
    {
        return in_array(strtolower((string) ($data['transactionStatus'] ?? '')), ['initiated', 'pending'], true)
            || (string) ($data['statusCode'] ?? '') === '0000' && empty($data['transactionStatus']);
    }

    protected function isFailed(array $data): bool
    {
        return in_array(strtolower((string) ($data['transactionStatus'] ?? '')), ['failed', 'cancelled', 'canceled', 'expired'], true)
            || ((string) ($data['statusCode'] ?? '') !== '' && (string) $data['statusCode'] !== '0000');
    }

    protected function interpretPayment(Payment $payment, array $data): array
    {
        $paymentId = (string) ($data['paymentID'] ?? $payment->gateway_order_id);
        if ($paymentId !== (string) $payment->gateway_order_id) {
            return $this->result('failed', failure: 'bKash payment ID does not match this payment.', response: $this->sanitize($data));
        }

        if ($this->isSuccess($data)) {
            $currency = strtoupper((string) ($data['currency'] ?? ''));
            $amount = (string) ($data['amount'] ?? '0');
            $invoice = (string) ($data['merchantInvoiceNumber'] ?? '');

            if ($currency !== strtoupper($payment->currency)
                || ! $this->amountMatches($payment, $amount, $currency)
                || ($invoice !== '' && $invoice !== $payment->reference)) {
                return $this->result('failed', failure: 'bKash amount, currency or invoice number does not match the payment.', response: $this->sanitize($data));
            }

            return $this->result('paid', [
                'gateway_order_id' => $paymentId,
                'gateway_payment_id' => (string) $data['trxID'],
                'amount' => $payment->amount,
                'currency' => $currency,
                'metadata' => [
                    'bkash_payment_id' => $paymentId,
                    'bkash_trx_id' => (string) $data['trxID'],
                    'bkash_transaction_status' => $data['transactionStatus'] ?? null,
                ],
                'response' => $this->sanitize($data),
            ]);
        }

        if ($this->isFailed($data)) {
            return $this->result('failed', failure: (string) ($data['statusMessage'] ?? 'bKash payment failed.'), response: $this->sanitize($data));
        }

        return $this->result('pending', response: $this->sanitize($data));
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        throw new InvalidWebhookException('bKash Tokenized Checkout does not send signed webhooks; payment status is verified server-side on callback and by reconciliation.');
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $paymentId = $payment->metadata['bkash_payment_id'] ?? $payment->gateway_order_id;
        $trxId = $payment->gateway_payment_id;
        $this->ensure(is_string($paymentId) && $paymentId !== '' && is_string($trxId) && $trxId !== '', 'bKash payment/transaction ID is missing; cannot refund.');

        $response = $this->withToken(fn ($http) => $http->post($this->apiBase().'/payment/refund', [
            'paymentID' => $paymentId,
            'trxID' => $trxId,
            'amount' => Money::toDecimal($refund->amount, $refund->currency),
            'currency' => $refund->currency,
            'sku' => 'subscription',
            'reason' => mb_substr((string) ($refund->reason ?: 'Refund issued by Mira'), 0, 255),
        ]));

        if (! $response->successful()) {
            $this->failFromResponse($response, 'bKash refund failed');
        }

        $data = $response->json() ?? [];
        $statusCode = (string) ($data['statusCode'] ?? '');
        $transactionStatus = strtolower((string) ($data['transactionStatus'] ?? ''));
        $refundTrx = $data['refundTrxID'] ?? $data['trxID'] ?? null;

        $completed = $statusCode === '0000' && ($transactionStatus === 'completed' || ! empty($refundTrx));
        $pending = $statusCode === '0000' && ! $completed && in_array($transactionStatus, ['initiated', 'pending', ''], true);

        return [
            'status' => $completed ? 'completed' : ($pending ? 'pending' : 'failed'),
            'gateway_refund_id' => is_scalar($refundTrx) ? (string) $refundTrx : null,
            'failure_reason' => $completed || $pending ? null : (string) ($data['statusMessage'] ?? 'bKash rejected the refund.'),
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
