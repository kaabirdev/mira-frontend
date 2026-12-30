<?php

namespace App\Support\Payments\Drivers;

use App\Models\Payment;
use App\Models\Refund;
use App\Support\Payments\GatewayDriver;
use App\Support\Payments\GatewayException;
use App\Support\Payments\InvalidWebhookException;
use App\Support\Payments\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class NagadDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'nagad';
    }

    public function name(): string
    {
        return 'Nagad';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'merchant_id', 'label' => 'Merchant ID', 'type' => 'text', 'required' => true, 'placeholder' => 'Nagad merchant ID', 'help' => 'Provided by Nagad when your merchant account is approved.'],
            ['key' => 'merchant_number', 'label' => 'Merchant number', 'type' => 'text', 'required' => true, 'placeholder' => '01XXXXXXXXX', 'help' => 'Nagad wallet/account number tied to the merchant.'],
            ['key' => 'public_key', 'label' => 'Nagad public key', 'type' => 'textarea', 'required' => true, 'placeholder' => '-----BEGIN PUBLIC KEY-----', 'help' => 'Nagad exchange public key used to encrypt checkout payloads and verify responses.'],
            ['key' => 'private_key', 'label' => 'Merchant private key', 'type' => 'textarea', 'required' => true, 'placeholder' => '-----BEGIN RSA PRIVATE KEY-----', 'help' => 'Your RSA private key. Stored encrypted and never displayed again.'],
            ['key' => 'ip', 'label' => 'Whitelisted IP', 'type' => 'text', 'required' => false, 'placeholder' => '203.0.113.10', 'help' => 'Optional. Sent as X-KM-IP-V4. Use the IP whitelisted in the Nagad merchant panel.'],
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

    public function validateCredentials(array $credentials): array
    {
        $errors = parent::validateCredentials($credentials);
        if ($errors !== []) {
            return $errors;
        }

        $probeGateway = new \App\Models\PaymentGateway([
            'code' => 'nagad',
            'name' => 'Nagad',
            'mode' => $this->gateway->mode ?: 'sandbox',
            'currency' => $this->gateway->currency ?: 'BDT',
        ]);
        $probeGateway->credentials = $credentials;
        $probe = new self($probeGateway);

        try {
            $probe->publicKey();
        } catch (\Throwable $e) {
            $errors[] = 'Nagad public key could not be parsed. Paste the PEM public key provided by Nagad.';
        }

        try {
            $probe->privateKey();
        } catch (\Throwable $e) {
            $errors[] = 'Merchant private key could not be parsed. Paste your RSA private key in PEM format.';
        }

        return $errors;
    }

    protected function apiBase(): string
    {
        return $this->isLive()
            ? 'https://api.mynagad.com/api/dfs'
            : 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs';
    }

    protected function headers(): array
    {
        $ip = trim((string) $this->credential('ip', ''));

        if ($ip === '') {
            $ip = (string) (request()?->ip() ?: '127.0.0.1');
        }

        return [
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => $ip,
            'X-KM-Client-Type' => 'PC_WEB',
            'Content-Type' => 'application/json',
        ];
    }

    protected function publicKey(): \OpenSSLAsymmetricKey
    {
        $raw = trim((string) $this->credential('public_key'));
        $candidates = [];

        if (str_contains($raw, '-----BEGIN')) {
            $candidates[] = $raw;
        } else {
            $body = chunk_split(preg_replace('/\s+/', '', $raw), 64, "\n");
            $candidates[] = "-----BEGIN PUBLIC KEY-----\n".$body."-----END PUBLIC KEY-----\n";
            $candidates[] = "-----BEGIN RSA PUBLIC KEY-----\n".$body."-----END RSA PUBLIC KEY-----\n";
        }

        foreach ($candidates as $candidate) {
            $key = openssl_pkey_get_public($candidate);
            if ($key !== false) {
                return $key;
            }
        }

        throw new GatewayException('Nagad public key is invalid.');
    }

    protected function privateKey(): \OpenSSLAsymmetricKey
    {
        $raw = trim((string) $this->credential('private_key'));
        $candidates = [];

        if (str_contains($raw, '-----BEGIN')) {
            $candidates[] = $raw;
        } else {
            $body = chunk_split(preg_replace('/\s+/', '', $raw), 64, "\n");
            $candidates[] = "-----BEGIN RSA PRIVATE KEY-----\n".$body."-----END RSA PRIVATE KEY-----\n";
            $candidates[] = "-----BEGIN PRIVATE KEY-----\n".$body."-----END PRIVATE KEY-----\n";
        }

        foreach ($candidates as $candidate) {
            $key = openssl_pkey_get_private($candidate);
            if ($key !== false) {
                return $key;
            }
        }

        throw new GatewayException('Nagad merchant private key is invalid.');
    }

    protected function encrypt(string $plain): string
    {
        if (! openssl_public_encrypt($plain, $encrypted, $this->publicKey(), OPENSSL_PKCS1_PADDING)) {
            throw new GatewayException('Could not encrypt the Nagad payload.');
        }

        return base64_encode($encrypted);
    }

    protected function decrypt(string $encoded): string
    {
        $binary = base64_decode($encoded, true);
        if ($binary === false) {
            throw new GatewayException('Nagad returned malformed encrypted data.');
        }

        if (! openssl_private_decrypt($binary, $plain, $this->privateKey(), OPENSSL_PKCS1_PADDING)) {
            throw new GatewayException('Could not decrypt the Nagad response with the merchant private key.');
        }

        return $plain;
    }

    protected function sign(string $plain): string
    {
        if (! openssl_sign($plain, $signature, $this->privateKey(), OPENSSL_ALGO_SHA256)) {
            throw new GatewayException('Could not sign the Nagad payload.');
        }

        return base64_encode($signature);
    }

    protected function verify(string $plain, string $signature): bool
    {
        $binary = base64_decode($signature, true);
        if ($binary === false) {
            return false;
        }

        return openssl_verify($plain, $binary, $this->publicKey(), OPENSSL_ALGO_SHA256) === 1;
    }

    protected function decodeResponse(array $response): array
    {
        if (empty($response['sensitiveData'])) {
            return $response;
        }

        $plain = $this->decrypt((string) $response['sensitiveData']);

        if (! empty($response['signature']) && ! $this->verify($plain, (string) $response['signature'])) {
            throw new GatewayException('Nagad response signature verification failed.');
        }

        $decoded = json_decode($plain, true);
        if (! is_array($decoded)) {
            throw new GatewayException('Nagad returned an unreadable response payload.');
        }

        return array_merge($response, $decoded);
    }

    protected function jsonPayload(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    protected function dhakaNow(): string
    {
        return now('Asia/Dhaka')->format('YmdHis');
    }

    protected function newOrderId(): string
    {
        return 'MR'.now('Asia/Dhaka')->format('ymdHis').strtoupper(Str::random(6));
    }

    public function createCheckout(Payment $payment): array
    {
        $merchantId = (string) $this->credential('merchant_id');
        $orderId = $this->newOrderId();
        $challenge = Str::random(40);
        $dateTime = $this->dhakaNow();

        $plain = $this->jsonPayload([
            'merchantId' => $merchantId,
            'datetime' => $dateTime,
            'orderId' => $orderId,
            'challenge' => $challenge,
        ]);

        $response = $this->http()
            ->withHeaders($this->headers())
            ->post(
                $this->apiBase().'/check-out/initialize/'.rawurlencode($merchantId).'/'.rawurlencode($orderId),
                [
                    'accountNumber' => (string) $this->credential('merchant_number'),
                    'dateTime' => $dateTime,
                    'sensitiveData' => $this->encrypt($plain),
                    'signature' => $this->sign($plain),
                ]
            );

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Nagad could not initialize the checkout');
        }

        $init = $this->decodeResponse($response->json() ?? []);
        $paymentRefId = (string) ($init['paymentReferenceId'] ?? '');

        if ($paymentRefId === '') {
            throw new GatewayException('Nagad did not return a payment reference ID.');
        }

        $challenge = (string) ($init['challenge'] ?? $challenge);

        $completePlain = $this->jsonPayload([
            'merchantId' => $merchantId,
            'orderId' => $orderId,
            'currencyCode' => '050',
            'amount' => Money::toDecimal($payment->amount, $this->currency()),
            'challenge' => $challenge,
        ]);

        $complete = $this->http()
            ->withHeaders($this->headers())
            ->post(
                $this->apiBase().'/check-out/complete/'.rawurlencode($paymentRefId),
                [
                    'sensitiveData' => $this->encrypt($completePlain),
                    'signature' => $this->sign($completePlain),
                    'merchantCallbackURL' => $this->returnUrl($payment),
                    'additionalMerchantInfo' => [
                        'payment_reference' => $payment->reference,
                        'payment_uuid' => $payment->uuid,
                    ],
                ]
            );

        if (! $complete->successful()) {
            $this->failFromResponse($complete, 'Nagad could not start the checkout');
        }

        $data = $this->decodeResponse($complete->json() ?? []);
        $status = strtolower((string) ($data['status'] ?? ''));
        $callbackUrl = (string) ($data['callBackUrl'] ?? $data['callbackUrl'] ?? '');

        if ($status !== 'success' || $callbackUrl === '') {
            throw new GatewayException('Nagad rejected the checkout: '.($data['message'] ?? $data['status'] ?? 'unknown error'));
        }

        return [
            'redirect_url' => $callbackUrl,
            'gateway_order_id' => $orderId,
            'metadata' => [
                'nagad_order_id' => $orderId,
                'nagad_payment_ref_id' => $paymentRefId,
                'nagad_request_datetime' => $dateTime,
            ],
            'response' => [
                'status' => $data['status'] ?? null,
                'paymentReferenceId' => $paymentRefId,
                'orderId' => $orderId,
            ],
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        $status = strtolower((string) $request->query('status', $request->input('status', '')));
        $paymentRefId = trim((string) $request->query('payment_ref_id', $request->input('payment_ref_id', '')));
        $orderId = trim((string) $request->query('order_id', $request->input('order_id', '')));

        if (in_array($status, ['cancel', 'cancelled', 'canceled', 'abort', 'failed', 'failure'], true) && $paymentRefId === '') {
            return $this->result(
                in_array($status, ['cancel', 'cancelled', 'canceled', 'abort'], true) ? 'cancelled' : 'failed',
                failure: 'Nagad checkout was '.$status.'.'
            );
        }

        if ($paymentRefId === '') {
            return $this->result('failed', failure: 'Nagad callback did not include payment_ref_id.');
        }

        $expectedOrderId = $payment->metadata['nagad_order_id'] ?? $payment->gateway_order_id;
        if ($orderId !== '' && $expectedOrderId && $orderId !== $expectedOrderId) {
            return $this->result('failed', failure: 'Nagad order ID does not match this payment.');
        }

        return $this->verifyPayment($payment, $paymentRefId);
    }

    public function reconcile(Payment $payment): ?array
    {
        $paymentRefId = $payment->metadata['nagad_payment_ref_id'] ?? null;
        if (! is_string($paymentRefId) || $paymentRefId === '') {
            return null;
        }

        try {
            return $this->verifyPayment($payment, $paymentRefId);
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function verifyPayment(Payment $payment, string $paymentRefId): array
    {
        $response = $this->http()
            ->withHeaders($this->headers())
            ->get($this->apiBase().'/verify/payment/'.rawurlencode($paymentRefId));

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Nagad could not verify the payment');
        }

        $data = $this->decodeResponse($response->json() ?? []);
        $status = strtolower((string) ($data['status'] ?? ''));
        $statusCode = (string) ($data['statusCode'] ?? '');

        if ($status !== 'success' || ($statusCode !== '' && $statusCode !== '000')) {
            if (in_array($status, ['pending', 'processing', 'initiated'], true)) {
                return $this->result('pending', response: $this->sanitize($data));
            }

            return $this->result('failed', failure: (string) ($data['message'] ?? 'Nagad payment status: '.($data['status'] ?? 'unknown')), response: $this->sanitize($data));
        }

        $merchantId = (string) $this->credential('merchant_id');
        if (isset($data['merchantId']) && (string) $data['merchantId'] !== $merchantId) {
            return $this->result('failed', failure: 'Nagad merchant ID does not match this store.', response: $this->sanitize($data));
        }

        $expectedOrderId = $payment->metadata['nagad_order_id'] ?? $payment->gateway_order_id;
        $returnedOrderId = (string) ($data['orderId'] ?? '');
        if ($returnedOrderId !== '' && $expectedOrderId && $returnedOrderId !== $expectedOrderId) {
            return $this->result('failed', failure: 'Nagad order ID does not match this payment.', response: $this->sanitize($data));
        }

        if (! isset($data['amount']) || ! Money::matches($payment->amount, $data['amount'], $payment->currency)) {
            return $this->result('failed', failure: 'Nagad amount does not match the payment.', response: $this->sanitize($data));
        }

        $gatewayPaymentId = (string) ($data['issuerPaymentRefNo'] ?? $data['paymentRefId'] ?? $paymentRefId);

        return $this->result('paid', [
            'gateway_order_id' => $returnedOrderId !== '' ? $returnedOrderId : $expectedOrderId,
            'gateway_payment_id' => $gatewayPaymentId,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'metadata' => [
                'nagad_payment_ref_id' => $paymentRefId,
                'nagad_issuer_payment_ref' => $data['issuerPaymentRefNo'] ?? null,
                'nagad_payment_status' => $data['status'] ?? null,
            ],
            'response' => $this->sanitize($data),
        ]);
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        throw new InvalidWebhookException('Nagad confirms payments through the signed callback URL and server-side verification; webhooks are not used.');
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $paymentRefId = $payment->metadata['nagad_payment_ref_id'] ?? null;
        $orderId = $payment->metadata['nagad_order_id'] ?? $payment->gateway_order_id;

        $this->ensure(is_string($paymentRefId) && $paymentRefId !== '', 'Nagad payment reference ID is missing; cannot refund.');
        $this->ensure(is_string($orderId) && $orderId !== '', 'Nagad order ID is missing; cannot refund.');

        $originalDate = (string) ($payment->metadata['nagad_request_datetime']
            ?? ($payment->paid_at ? $payment->paid_at->copy()->setTimezone('Asia/Dhaka')->format('YmdHis') : $this->dhakaNow()));

        $plain = $this->jsonPayload([
            'merchantId' => (string) $this->credential('merchant_id'),
            'originalRequestDate' => $originalDate,
            'originalAmount' => Money::toDecimal($payment->amount, $payment->currency),
            'cancelAmount' => Money::toDecimal($refund->amount, $refund->currency),
            'referenceNo' => substr('RF'.str_replace('-', '', $refund->uuid), 0, 30),
            'referenceMessage' => mb_substr((string) ($refund->reason ?: 'Refund issued by Mira'), 0, 120),
        ]);

        $response = $this->http()
            ->withHeaders($this->headers())
            ->post(
                $this->apiBase().'/purchase/cancel?paymentRefId='.rawurlencode($paymentRefId).'&orderId='.rawurlencode($orderId),
                [
                    'sensitiveDataCancelRequest' => $this->encrypt($plain),
                    'signature' => $this->sign($plain),
                ]
            );

        if (! $response->successful()) {
            $this->failFromResponse($response, 'Nagad refund failed');
        }

        $data = $this->decodeResponse($response->json() ?? []);
        $status = strtolower((string) ($data['status'] ?? ''));
        $statusCode = (string) ($data['statusCode'] ?? '');

        if ($status === 'success' && ($statusCode === '' || $statusCode === '000')) {
            $refundId = $data['cancelReferenceNo'] ?? $data['refundReferenceNo'] ?? $data['referenceNo'] ?? null;

            return [
                'status' => 'completed',
                'gateway_refund_id' => is_scalar($refundId) ? (string) $refundId : null,
                'failure_reason' => null,
                'response' => $this->sanitize($data),
            ];
        }

        if (in_array($status, ['pending', 'processing', 'initiated'], true)) {
            return [
                'status' => 'pending',
                'gateway_refund_id' => isset($data['cancelReferenceNo']) ? (string) $data['cancelReferenceNo'] : null,
                'failure_reason' => null,
                'response' => $this->sanitize($data),
            ];
        }

        return [
            'status' => 'failed',
            'gateway_refund_id' => null,
            'failure_reason' => (string) ($data['message'] ?? 'Nagad rejected the refund.'),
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
        unset($data['sensitiveData'], $data['sensitiveDataCancelRequest']);

        return $data;
    }
}
