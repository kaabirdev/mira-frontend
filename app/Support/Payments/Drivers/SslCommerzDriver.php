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

class SslCommerzDriver extends GatewayDriver
{
    public function code(): string
    {
        return 'sslcommerz';
    }

    public function name(): string
    {
        return 'SSLCommerz';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'store_id', 'label' => 'Store ID', 'type' => 'text', 'required' => true, 'placeholder' => 'yourstore', 'help' => 'SSLCommerz merchant panel -> Store ID.'],
            ['key' => 'store_password', 'label' => 'Store password', 'type' => 'secret', 'required' => true, 'placeholder' => 'Stored write-only', 'help' => 'API/Store password from the SSLCommerz merchant panel.'],
        ];
    }

    public function supportedCurrencies(): array
    {
        return ['BDT', 'USD', 'EUR', 'GBP', 'INR', 'PKR'];
    }

    protected function apiBase(): string
    {
        return $this->isLive() ? 'https://securepay.sslcommerz.com' : 'https://sandbox.sslcommerz.com';
    }

    public function createCheckout(Payment $payment): array
    {
        $customer = $payment->customer ?? [];
        $user = $payment->user;

        $params = [
            'store_id' => (string) $this->credential('store_id'),
            'store_passwd' => (string) $this->credential('store_password'),
            'total_amount' => Money::toDecimal($payment->amount, $this->currency()),
            'currency' => $this->currency(),
            'tran_id' => $payment->reference,
            'success_url' => $this->returnUrl($payment, ['outcome' => 'success']),
            'fail_url' => $this->returnUrl($payment, ['outcome' => 'failed']),
            'cancel_url' => $this->returnUrl($payment, ['outcome' => 'cancelled']),
            'ipn_url' => $this->gateway->webhookUrl(),
            'cus_name' => $customer['name'] ?? $user?->name ?? 'Customer',
            'cus_email' => $customer['email'] ?? $user?->email ?? 'customer@example.com',
            'cus_add1' => 'N/A',
            'cus_add2' => 'N/A',
            'cus_city' => 'N/A',
            'cus_state' => 'N/A',
            'cus_postcode' => '0000',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $customer['phone'] ?? '01000000000',
            'shipping_method' => 'NO',
            'product_name' => ($payment->plan_name ?: 'Mira').' plan - '.$payment->billing_cycle.'ly',
            'product_category' => 'Subscription',
            'product_profile' => 'general',
            'num_of_item' => 1,
            'value_a' => $payment->reference,
            'value_b' => $payment->uuid,
        ];

        $response = $this->http()->asForm()->post($this->apiBase().'/gwprocess/v4/api.php', $params);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'SSLCommerz could not create a checkout session');
        }

        $data = $response->json() ?? [];
        $this->ensure(
            strtoupper((string) ($data['status'] ?? '')) === 'SUCCESS' && ! empty($data['GatewayPageURL']),
            'SSLCommerz rejected the checkout session: '.($data['failedreason'] ?? $data['status'] ?? 'unknown error')
        );

        return [
            'redirect_url' => (string) $data['GatewayPageURL'],
            'gateway_order_id' => $payment->reference,
            'metadata' => [
                'sslcommerz_sessionkey' => $data['sessionkey'] ?? null,
                'sslcommerz_val_id' => null,
            ],
            'response' => $this->sanitize($data),
        ];
    }

    public function verifyReturn(Payment $payment, Request $request): array
    {
        $outcome = strtolower((string) $request->input('outcome', ''));
        if (in_array($outcome, ['failed', 'cancelled'], true)) {
            return $this->result($outcome === 'failed' ? 'failed' : 'cancelled', failure: 'SSLCommerz checkout was '.$outcome.'.');
        }

        $status = strtoupper((string) $request->input('status', ''));
        if (in_array($status, ['FAILED', 'CANCELLED'], true)) {
            return $this->result($status === 'FAILED' ? 'failed' : 'cancelled', failure: 'SSLCommerz status: '.$status);
        }

        $valId = trim((string) $request->input('val_id', ''));
        $tranId = trim((string) $request->input('tran_id', ''));
        if ($tranId === '') {
            $tranId = (string) ($request->input('value_a') ?: '');
        }

        $this->ensure($tranId === $payment->reference, 'SSLCommerz transaction does not match this payment.');
        $this->ensure($valId !== '', 'Missing SSLCommerz validation ID.');

        return $this->validateTransaction($payment, $valId);
    }

    public function reconcile(Payment $payment): ?array
    {
        try {
            $response = $this->http()->get($this->apiBase().'/validator/api/merchantTransIDvalidationAPI.php', [
                'tran_id' => $payment->reference,
                'store_id' => (string) $this->credential('store_id'),
                'store_passwd' => (string) $this->credential('store_password'),
                'format' => 'json',
            ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            if (is_array($data) && array_is_list($data)) {
                $data = $data[0] ?? null;
            }
            if (! is_array($data) || empty($data['status'])) {
                return null;
            }

            $status = strtoupper((string) $data['status']);
            if (in_array($status, ['VALID', 'VALIDATED'], true) && ! empty($data['val_id'])) {
                return $this->validateTransaction($payment, (string) $data['val_id']);
            }

            if (in_array($status, ['FAILED', 'CANCELLED'], true)) {
                return $this->result($status === 'FAILED' ? 'failed' : 'cancelled', failure: 'SSLCommerz status: '.$status, response: $this->sanitize($data));
            }

            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function validateTransaction(Payment $payment, string $valId): array
    {
        $response = $this->http()->get($this->apiBase().'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => (string) $this->credential('store_id'),
            'store_passwd' => (string) $this->credential('store_password'),
            'format' => 'json',
        ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'SSLCommerz could not validate the transaction');
        }

        $data = $response->json() ?? [];
        $status = strtoupper((string) ($data['status'] ?? ''));
        if (! in_array($status, ['VALID', 'VALIDATED'], true)) {
            return $this->result('failed', failure: 'SSLCommerz validation status: '.($status ?: 'unknown'), response: $this->sanitize($data));
        }

        if (($data['tran_id'] ?? null) !== $payment->reference) {
            return $this->result('failed', failure: 'SSLCommerz transaction ID does not match this payment.', response: $this->sanitize($data));
        }

        $currency = strtoupper((string) ($data['currency'] ?? ''));
        $amount = (string) ($data['amount'] ?? '0');
        if (! $this->amountMatches($payment, $amount, $currency)) {
            return $this->result('failed', failure: 'SSLCommerz amount or currency does not match the payment.', response: $this->sanitize($data));
        }

        $bankTranId = (string) ($data['bank_tran_id'] ?? '');
        if ($bankTranId === '') {
            return $this->result('failed', failure: 'SSLCommerz response did not include bank_tran_id.', response: $this->sanitize($data));
        }

        return $this->result('paid', [
            'gateway_order_id' => $payment->reference,
            'gateway_payment_id' => $bankTranId,
            'amount' => $payment->amount,
            'currency' => $currency,
            'metadata' => [
                'sslcommerz_val_id' => $valId,
                'sslcommerz_bank_tran_id' => $bankTranId,
                'sslcommerz_card_type' => $data['card_type'] ?? null,
                'sslcommerz_card_brand' => $data['card_brand'] ?? null,
                'sslcommerz_store_amount' => $data['store_amount'] ?? null,
                'sslcommerz_risk_level' => $data['risk_level'] ?? null,
            ],
            'response' => $this->sanitize($data),
        ]);
    }

    public function parseWebhook(Request $request, string $rawBody): array
    {
        $valId = trim((string) $request->input('val_id', ''));
        $tranId = trim((string) $request->input('tran_id', ''));
        if ($tranId === '') {
            $tranId = trim((string) $request->input('value_a', ''));
        }

        if ($tranId === '') {
            throw new InvalidWebhookException('SSLCommerz IPN is missing tran_id.');
        }

        $payment = Payment::query()->where('reference', $tranId)->where('gateway_code', 'sslcommerz')->first();
        if (! $payment) {
            $eventId = hash('sha256', $tranId.'|'.(string) $request->input('status', '')).'|no-payment';

            return [
                'event_id' => $eventId,
                'event_type' => 'ipn.'.strtolower((string) $request->input('status', 'unknown')),
                'status' => 'ignored',
                'reference' => $tranId,
                'gateway_order_id' => null,
                'gateway_payment_id' => null,
                'amount' => null,
                'currency' => null,
                'failure_reason' => null,
                'metadata' => [],
                'payload' => $request->all(),
            ];
        }

        $status = strtoupper((string) $request->input('status', ''));

        if ($valId !== '') {
            $verified = $this->validateTransaction($payment, $valId);
            $verified['event_id'] = hash('sha256', $valId.'|'.(string) ($verified['status'] ?? ''));
            $verified['event_type'] = 'ipn.'.strtolower($status ?: 'validated');
            $verified['reference'] = $payment->reference;
            $verified['gateway_order_id'] = $payment->reference;
            $verified['payload'] = $request->all();

            return $verified;
        }

        if (in_array($status, ['FAILED', 'CANCELLED'], true)) {
            return [
                'event_id' => hash('sha256', $tranId.'|'.$status.'|'.(string) $request->input('bank_tran_id', '')),
                'event_type' => 'ipn.'.strtolower($status),
                'status' => $status === 'FAILED' ? 'failed' : 'cancelled',
                'reference' => $payment->reference,
                'gateway_order_id' => $payment->reference,
                'gateway_payment_id' => null,
                'amount' => null,
                'currency' => null,
                'failure_reason' => 'SSLCommerz IPN status: '.$status,
                'metadata' => [],
                'payload' => $request->all(),
            ];
        }

        throw new InvalidWebhookException('SSLCommerz IPN did not include a validation ID.');
    }

    public function refund(Refund $refund, Payment $payment): array
    {
        $bankTranId = $payment->gateway_payment_id ?: ($payment->metadata['sslcommerz_bank_tran_id'] ?? null);
        $this->ensure(is_string($bankTranId) && $bankTranId !== '', 'SSLCommerz bank_tran_id is missing; cannot refund.');

        $refundTransId = substr('RF'.str_replace('-', '', $refund->uuid), 0, 30);

        $response = $this->http()->get($this->apiBase().'/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $bankTranId,
            'refund_trans_id' => $refundTransId,
            'refund_amount' => Money::toDecimal($refund->amount, $refund->currency),
            'refund_remarks' => mb_substr((string) ($refund->reason ?: 'Refund issued by Mira'), 0, 255),
            'refe_id' => substr($refund->uuid, 0, 50),
            'store_id' => (string) $this->credential('store_id'),
            'store_passwd' => (string) $this->credential('store_password'),
            'format' => 'json',
        ]);

        if (! $response->successful()) {
            $this->failFromResponse($response, 'SSLCommerz refund failed');
        }

        $data = $response->json() ?? [];
        $apiConnect = strtoupper((string) ($data['APIConnect'] ?? ''));
        $status = strtolower((string) ($data['status'] ?? ''));

        if ($apiConnect !== 'DONE') {
            return [
                'status' => 'failed',
                'gateway_refund_id' => null,
                'failure_reason' => (string) ($data['errorReason'] ?? 'SSLCommerz API connection failed: '.$apiConnect),
                'response' => $this->sanitize($data),
            ];
        }

        $mapped = match ($status) {
            'success' => 'completed',
            'processing' => 'pending',
            default => 'failed',
        };

        return [
            'status' => $mapped,
            'gateway_refund_id' => isset($data['refund_ref_id']) ? (string) $data['refund_ref_id'] : null,
            'failure_reason' => $mapped === 'failed' ? (string) ($data['errorReason'] ?? 'SSLCommerz rejected the refund.') : null,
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
