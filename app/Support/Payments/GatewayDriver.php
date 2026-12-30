<?php

namespace App\Support\Payments;

use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Refund;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

abstract class GatewayDriver
{
    public function __construct(protected PaymentGateway $gateway)
    {
    }

    abstract public function code(): string;

    abstract public function name(): string;

    /**
     * Admin-editable credential fields. Secret fields are write-only in the UI.
     *
     * @return array<int, array{key: string, label: string, type: string, required: bool, placeholder?: string, help?: string}>
     */
    abstract public function credentialFields(): array;

    /**
     * @return array<int, string>
     */
    abstract public function supportedCurrencies(): array;

    /**
     * @return array{redirect_url: string, gateway_order_id: ?string, metadata: array, response: array}
     */
    abstract public function createCheckout(Payment $payment): array;

    /**
     * Server-side verification of the customer's return request.
     *
     * @return array{status: string, gateway_order_id: ?string, gateway_payment_id: ?string, amount: ?int, currency: ?string, failure_reason: ?string, metadata: array, response: array}
     */
    abstract public function verifyReturn(Payment $payment, Request $request): array;

    /**
     * Verify and normalise a webhook/callback payload.
     *
     * @return array{event_id: string, event_type: string, status: string, reference: ?string, gateway_order_id: ?string, gateway_payment_id: ?string, amount: ?int, currency: ?string, failure_reason: ?string, metadata: array, payload: array}
     */
    abstract public function parseWebhook(Request $request, string $rawBody): array;

    /**
     * @return array{status: string, gateway_refund_id: ?string, failure_reason: ?string, response: array}
     */
    abstract public function refund(Refund $refund, Payment $payment): array;

    public function supportsWebhook(): bool
    {
        return true;
    }

    /**
     * Optional background reconciliation for payments left pending when the buyer
     * closed the browser before returning. Returns a verifyReturn-shaped array.
     */
    public function reconcile(Payment $payment): ?array
    {
        return null;
    }

    public function isConfigured(): bool
    {
        $credentials = $this->credentials();

        foreach ($this->credentialFields() as $field) {
            if (! ($field['required'] ?? false)) {
                continue;
            }

            $value = $credentials[$field['key']] ?? null;
            if (! is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate credentials before an administrator enables a gateway.
     *
     * @param  array<string, mixed>  $credentials
     * @return array<int, string>
     */
    public function validateCredentials(array $credentials): array
    {
        $errors = [];

        foreach ($this->credentialFields() as $field) {
            if (! ($field['required'] ?? false)) {
                continue;
            }

            $value = trim((string) ($credentials[$field['key']] ?? ''));
            if ($value === '') {
                $errors[] = $field['label'].' is required.';
            }
        }

        return $errors;
    }

    public function isLive(): bool
    {
        return $this->gateway->mode === 'live';
    }

    public function currency(): string
    {
        return strtoupper($this->gateway->currency ?: ($this->supportedCurrencies()[0] ?? 'USD'));
    }

    /**
     * @return array<string, mixed>
     */
    public function credentials(): array
    {
        $credentials = $this->gateway->credentials;

        return is_array($credentials) ? $credentials : [];
    }

    public function credential(string $key, mixed $default = null): mixed
    {
        $value = $this->credentials()[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    protected function http(): PendingRequest
    {
        return Http::connectTimeout(10)->timeout(30)->acceptJson();
    }

    protected function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new GatewayException($message);
        }
    }

    protected function failFromResponse(Response $response, string $prefix): never
    {
        $body = $response->json();
        $message = '';

        if (is_array($body)) {
            $message = (string) ($body['message']
                ?? $body['error']['message']
                ?? $body['error_description']
                ?? $body['errorReason']
                ?? $body['statusMessage']
                ?? $body['devMessage']
                ?? '');
        }

        $status = $response->status();

        throw new GatewayException(
            $prefix.($status ? ' (HTTP '.$status.')' : '').($message !== '' ? ': '.mb_substr($message, 0, 300) : '')
        );
    }

    protected function returnUrl(Payment $payment, array $query = []): string
    {
        return url('/payments/return/'.$this->code()).'?'.http_build_query(array_merge([
            'payment' => $payment->reference,
        ], $query));
    }

    protected function normalizeStatus(string $status): string
    {
        return match (strtolower($status)) {
            'paid', 'success', 'succeeded', 'completed', 'captured', 'valid', 'validated', 'done' => 'paid',
            'failed', 'failure', 'denied', 'declined', 'error', 'aborted' => 'failed',
            'cancelled', 'canceled', 'expired' => 'cancelled',
            'pending', 'processing', 'authorized', 'initiated', 'created', 'open' => 'pending',
            default => 'pending',
        };
    }

    protected function amountMatches(Payment $payment, int|float|string $amount, string $currency): bool
    {
        return strtoupper($currency) === strtoupper($payment->currency)
            && Money::toMinor($amount, $payment->currency) === (int) $payment->amount;
    }
}
