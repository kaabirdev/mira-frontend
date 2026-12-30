<?php

namespace App\Support\Payments;

use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Project;
use App\Models\Refund;
use App\Models\Subscription;
use App\Models\User;
use App\Support\MailTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentService
{
    /**
     * Create a pending payment and a hosted checkout session at the gateway.
     *
     * @param  array{name?: string, email?: string, phone?: string}  $customer
     */
    public function createCheckout(
        User $user,
        Project $project,
        Plan $plan,
        PaymentGateway $gateway,
        string $cycle = 'month',
        array $customer = [],
        ?string $idempotencyKey = null
    ): Payment {
        $cycle = $cycle === 'year' ? 'year' : 'month';

        if (! $plan->is_active) {
            throw new GatewayException('The selected plan is not available.');
        }

        if ($plan->isFree()) {
            throw new GatewayException('The selected plan is free and does not require payment.');
        }

        if ((int) $project->user_id !== (int) $user->id) {
            throw new GatewayException('You can only purchase plans for your own projects.');
        }

        if (! $gateway->is_enabled) {
            throw new GatewayException($gateway->name.' is not enabled for payments.');
        }

        if (! $gateway->isConfigured()) {
            throw new GatewayException($gateway->name.' is missing required credentials.');
        }

        $driver = $gateway->driver();
        $gatewayCurrency = $driver->currency();

        if (! in_array($gatewayCurrency, $driver->supportedCurrencies(), true)) {
            throw new GatewayException($gateway->name.' does not support '.$gatewayCurrency.'.');
        }

        $baseAmount = $plan->priceFor($cycle);
        if ($baseAmount <= 0) {
            throw new GatewayException('The selected plan has no price for this billing cycle.');
        }

        $amount = Money::convert($baseAmount, $plan->currency, $gatewayCurrency, $gateway->exchange_rate);
        if ($amount <= 0) {
            throw new GatewayException('The converted checkout amount is invalid.');
        }

        if ($idempotencyKey) {
            $existing = Payment::query()
                ->where('idempotency_key', $idempotencyKey)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                if ($existing->status === 'pending' && $existing->created_at->gt(now()->subMinutes(30))) {
                    return $existing;
                }

                throw new GatewayException('This checkout request has already been processed. Refresh the page and try again.');
            }
        }

        $payment = Payment::query()->create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'plan_id' => $plan->id,
            'gateway_id' => $gateway->id,
            'gateway_code' => $gateway->code,
            'amount' => $amount,
            'currency' => $gatewayCurrency,
            'base_amount' => $baseAmount,
            'base_currency' => $plan->currency,
            'exchange_rate' => $gateway->exchange_rate,
            'plan_name' => $plan->name,
            'billing_cycle' => $cycle,
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey,
            'attempts' => 1,
            'customer' => [
                'name' => trim((string) ($customer['name'] ?? $user->name)),
                'email' => trim((string) ($customer['email'] ?? $user->email)),
                'phone' => trim((string) ($customer['phone'] ?? '')),
            ],
            'metadata' => [
                'plan_slug' => $plan->slug,
                'project_name' => $project->name,
                'source' => 'checkout',
            ],
            'expires_at' => now()->addHours(24),
        ]);

        try {
            $result = $driver->createCheckout($payment);
        } catch (\Throwable $e) {
            $message = $e instanceof GatewayException ? $e->getMessage() : 'The payment gateway is unavailable: '.$e->getMessage();

            $payment->forceFill([
                'status' => 'failed',
                'failure_reason' => mb_substr($message, 0, 500),
            ])->save();

            $this->recordEvent($gateway, $payment, 'checkout.failed', 'error', false, [
                'reference' => $payment->reference,
                'message' => $message,
            ], $message);

            throw new GatewayException($message);
        }

        $metadata = array_merge((array) ($payment->metadata ?? []), (array) ($result['metadata'] ?? []), [
            'checkout_url' => (string) ($result['redirect_url'] ?? ''),
        ]);

        $payment->forceFill([
            'gateway_order_id' => $result['gateway_order_id'] ?? $payment->gateway_order_id,
            'metadata' => $metadata,
            'gateway_response' => $result['response'] ?? [],
        ])->save();

        return $payment->fresh();
    }

    /**
     * Verify a customer return from the gateway and update the payment.
     *
     * @return array{payment: Payment, status: string, message: string}
     */
    public function processReturn(Payment $payment, Request $request): array
    {
        $gateway = $payment->gateway ?: PaymentGateway::query()->where('code', $payment->gateway_code)->first();

        if (! $gateway) {
            return ['payment' => $payment, 'status' => 'failed', 'message' => 'The payment gateway is no longer configured.'];
        }

        try {
            $driver = GatewayManager::driver($gateway);
            $result = $driver->verifyReturn($payment, $request);
        } catch (\Throwable $e) {
            $message = $e instanceof GatewayException ? $e->getMessage() : 'We could not verify the payment. Please contact support if you were charged.';

            $this->recordEvent($gateway, $payment, 'return.verify_failed', 'error', false, $request->query(), $message);

            return ['payment' => $payment->fresh(), 'status' => $payment->status, 'message' => $message];
        }

        $this->applyGatewayResult($payment, $result, 'return');

        $fresh = $payment->fresh();
        $message = match ($fresh->status) {
            'paid', 'partially_refunded' => 'Payment confirmed. Your plan is now active.',
            'failed' => $fresh->failure_reason ?: 'The payment failed. You have not been charged.',
            'cancelled' => 'Checkout was cancelled. You have not been charged.',
            default => 'Your payment is still pending confirmation from the gateway.',
        };

        return ['payment' => $fresh, 'status' => $fresh->status, 'message' => $message];
    }

    /**
     * Apply a normalised gateway result to a payment with idempotent state transitions.
     */
    public function applyGatewayResult(Payment $payment, array $result, string $source = 'return', ?PaymentEvent $event = null): Payment
    {
        $incoming = strtolower((string) ($result['status'] ?? 'pending'));
        $activated = null;
        $failure = null;

        DB::transaction(function () use ($payment, $result, $incoming, $source, &$activated, &$failure): void {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            $metadata = $this->mergeMetadata((array) ($locked->metadata ?? []), (array) ($result['metadata'] ?? []));
            $response = ! empty($result['response']) ? (array) $result['response'] : (array) ($locked->gateway_response ?? []);

            if (! empty($result['gateway_order_id'])) {
                $locked->gateway_order_id = (string) $result['gateway_order_id'];
            }
            if (! empty($result['gateway_payment_id'])) {
                $locked->gateway_payment_id = (string) $result['gateway_payment_id'];
            }

            $alreadyPaid = in_array($locked->status, ['paid', 'partially_refunded', 'refunded'], true);

            if ($incoming === 'paid') {
                if ($alreadyPaid) {
                    return;
                }

                if (($result['amount'] ?? null) !== null && (int) $result['amount'] !== (int) $locked->amount) {
                    $failure = 'The paid amount does not match the order.';
                    $locked->forceFill([
                        'status' => 'failed',
                        'failure_reason' => $failure,
                        'metadata' => $metadata,
                        'gateway_response' => $response,
                    ])->save();

                    return;
                }

                if (($result['currency'] ?? null) !== null && strtoupper((string) $result['currency']) !== strtoupper((string) $locked->currency)) {
                    $failure = 'The paid currency does not match the order.';
                    $locked->forceFill([
                        'status' => 'failed',
                        'failure_reason' => $failure,
                        'metadata' => $metadata,
                        'gateway_response' => $response,
                    ])->save();

                    return;
                }

                $locked->forceFill([
                    'status' => 'paid',
                    'paid_at' => $locked->paid_at ?: now(),
                    'failure_reason' => null,
                    'metadata' => $metadata,
                    'gateway_response' => $response,
                ])->save();

                $activated = $this->activateEntitlements($locked);

                return;
            }

            if ($incoming === 'failed' || $incoming === 'cancelled') {
                if ($alreadyPaid) {
                    return;
                }

                if (in_array($locked->status, ['pending', 'processing'], true)) {
                    $failure = mb_substr((string) ($result['failure_reason'] ?? ($incoming === 'cancelled' ? 'Checkout was cancelled.' : 'The payment failed.')), 0, 500);
                    $locked->forceFill([
                        'status' => $incoming,
                        'failure_reason' => $failure,
                        'metadata' => $metadata,
                        'gateway_response' => $response,
                    ])->save();
                }

                return;
            }

            // Pending / informational update.
            if ($locked->status === 'pending') {
                $locked->forceFill([
                    'metadata' => $metadata,
                    'gateway_response' => $response,
                ])->save();
            }
        });

        $fresh = $payment->fresh();

        if ($event) {
            $attributes = [
                'payment_id' => $fresh->id,
                'status' => $incoming === 'pending' ? 'pending' : 'processed',
                'processed_at' => now(),
            ];
            if ($failure) {
                $attributes['error'] = $failure;
            }
            $event->forceFill($attributes)->save();
        }

        if ($activated) {
            $this->sendReceiptEmails($fresh, $activated);
        }

        return $fresh;
    }

    /**
     * Process an inbound webhook payload for a gateway.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function processWebhook(string $code, Request $request, string $rawBody): array
    {
        $gateway = PaymentGateway::query()->where('code', $code)->first();

        if (! $gateway) {
            return ['status' => 404, 'body' => ['message' => 'Unknown payment gateway.']];
        }

        if (! $gateway->is_enabled) {
            $this->recordEvent($gateway, null, 'webhook.disabled', 'rejected', false, ['body' => mb_substr($rawBody, 0, 5000)], 'Webhook received for a disabled gateway.');

            return ['status' => 404, 'body' => ['message' => 'Payment gateway is disabled.']];
        }

        try {
            $driver = GatewayManager::driver($gateway);
            if (! $driver->supportsWebhook()) {
                throw new InvalidWebhookException('This gateway does not use webhooks.');
            }
            $result = $driver->parseWebhook($request, $rawBody);
        } catch (InvalidWebhookException $e) {
            $decoded = json_decode($rawBody, true);
            $this->recordEvent($gateway, null, $request->header('X-Razorpay-Event-Id') ?: null, 'invalid', false, is_array($decoded) ? $decoded : ['body' => mb_substr($rawBody, 0, 5000)], $e->getMessage());

            return ['status' => 400, 'body' => ['message' => 'Invalid webhook signature or payload.']];
        } catch (\Throwable $e) {
            $decoded = json_decode($rawBody, true);
            $this->recordEvent($gateway, null, null, 'error', false, is_array($decoded) ? $decoded : ['body' => mb_substr($rawBody, 0, 5000)], $e->getMessage());

            return ['status' => 400, 'body' => ['message' => 'Webhook processing failed.']];
        }

        $eventId = (string) ($result['event_id'] ?? '');
        if ($eventId === '') {
            $eventId = hash('sha256', $rawBody);
        }

        $existing = PaymentEvent::query()
            ->where('gateway_code', $gateway->code)
            ->where('event_id', $eventId)
            ->first();

        if ($existing) {
            return ['status' => 200, 'body' => ['message' => 'Event already processed.', 'duplicate' => true]];
        }

        try {
            $event = PaymentEvent::query()->create([
                'gateway_id' => $gateway->id,
                'gateway_code' => $gateway->code,
                'event_id' => $eventId,
                'event_type' => mb_substr((string) ($result['event_type'] ?? 'unknown'), 0, 100),
                'status' => 'received',
                'signature_valid' => true,
                'payload' => $result['payload'] ?? [],
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Concurrent delivery of the same event.
            return ['status' => 200, 'body' => ['message' => 'Event already processed.', 'duplicate' => true]];
        }

        $payment = $this->findPaymentForWebhook($gateway, $result);

        if (! $payment) {
            $event->forceFill([
                'status' => 'ignored',
                'processed_at' => now(),
                'error' => 'No matching payment found for the webhook event.',
            ])->save();

            return ['status' => 200, 'body' => ['message' => 'Event ignored.']];
        }

        $incoming = strtolower((string) ($result['status'] ?? 'ignored'));

        if ($incoming === 'refunded' || $incoming === 'refund_pending' || $incoming === 'refund_failed') {
            $this->applyRefundWebhook($payment, $result, $event);
        } elseif ($incoming === 'ignored') {
            $event->forceFill([
                'payment_id' => $payment->id,
                'status' => 'ignored',
                'processed_at' => now(),
            ])->save();
        } else {
            $this->applyGatewayResult($payment, $result, 'webhook', $event);
        }

        return ['status' => 200, 'body' => ['message' => 'Event processed.']];
    }

    /**
     * Issue a full or partial refund for a paid payment.
     *
     * @throws GatewayException
     */
    public function refund(Payment $payment, int $amount, ?string $reason = null, ?Admin $admin = null): Refund
    {
        $payment->refresh();

        if (! in_array($payment->status, ['paid', 'partially_refunded'], true)) {
            throw new GatewayException('Only paid payments can be refunded.');
        }

        $pending = (int) Refund::query()->where('payment_id', $payment->id)->where('status', 'pending')->sum('amount');
        $available = (int) $payment->amount - (int) $payment->refunded_amount - $pending;

        if ($amount <= 0) {
            throw new GatewayException('The refund amount must be greater than zero.');
        }

        if ($amount > $available) {
            throw new GatewayException('The refund amount exceeds the remaining refundable balance of '.Money::format(max(0, $available), $payment->currency).'.');
        }

        $gateway = $payment->gateway ?: PaymentGateway::query()->where('code', $payment->gateway_code)->first();
        if (! $gateway) {
            throw new GatewayException('The payment gateway is no longer configured.');
        }

        $refund = Refund::query()->create([
            'payment_id' => $payment->id,
            'admin_id' => $admin?->id,
            'amount' => $amount,
            'currency' => $payment->currency,
            'status' => 'pending',
            'reason' => $reason !== null ? mb_substr(trim($reason), 0, 255) : null,
        ]);

        try {
            $result = GatewayManager::driver($gateway)->refund($refund, $payment);
        } catch (\Throwable $e) {
            $message = $e instanceof GatewayException ? $e->getMessage() : 'The gateway rejected the refund: '.$e->getMessage();

            $refund->forceFill([
                'status' => 'failed',
                'failure_reason' => mb_substr($message, 0, 500),
            ])->save();

            $this->recordEvent($gateway, $payment, 'refund.failed', 'error', true, [
                'refund_uuid' => $refund->uuid,
                'message' => $message,
            ], $message);

            throw new GatewayException($message);
        }

        $refundStatus = (string) ($result['status'] ?? 'pending');
        $refundId = $result['gateway_refund_id'] ?? null;

        if ($refundStatus === 'completed') {
            $cancelled = DB::transaction(function () use ($refund, $result, $refundId) {
                /** @var Payment $locked */
                $locked = Payment::query()->whereKey($refund->payment_id)->lockForUpdate()->firstOrFail();

                $refund->forceFill([
                    'status' => 'completed',
                    'gateway_refund_id' => $refundId,
                    'processed_at' => now(),
                    'failure_reason' => null,
                    'metadata' => ['response' => $result['response'] ?? []],
                ])->save();

                return $this->applyCompletedRefund($locked, (int) $refund->amount, $refund->metadata);
            });

            if ($cancelled) {
                $this->sendSubscriptionCancelledEmail($payment->fresh(['user']), $cancelled['project']);
            }
        } elseif ($refundStatus === 'failed') {
            $refund->forceFill([
                'status' => 'failed',
                'gateway_refund_id' => $refundId,
                'failure_reason' => mb_substr((string) ($result['failure_reason'] ?? 'The gateway rejected the refund.'), 0, 500),
                'metadata' => ['response' => $result['response'] ?? []],
            ])->save();
        } else {
            $refund->forceFill([
                'status' => 'pending',
                'gateway_refund_id' => $refundId,
                'metadata' => ['response' => $result['response'] ?? []],
            ])->save();
        }

        return $refund->fresh();
    }

    /**
     * Reconcile pending payments and expire lapsed subscriptions (cron task).
     *
     * @return array{expired_payments: int, reconciled: int, expired_subscriptions: int, downgraded: int}
     */
    public function runMaintenance(): array
    {
        $expiredPayments = Payment::query()
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update([
                'status' => 'expired',
                'failure_reason' => 'Checkout expired before payment was completed.',
                'updated_at' => now(),
            ]);

        $reconciled = 0;
        $pending = Payment::query()
            ->where('status', 'pending')
            ->where('created_at', '>', now()->subDays(2))
            ->whereNotNull('gateway_order_id')
            ->with('gateway')
            ->limit(50)
            ->get();

        foreach ($pending as $payment) {
            $gateway = $payment->gateway;
            if (! $gateway || ! $gateway->is_enabled || ! $gateway->isConfigured()) {
                continue;
            }

            try {
                $result = GatewayManager::driver($gateway)->reconcile($payment);
                if (is_array($result) && in_array($result['status'] ?? '', ['paid', 'failed', 'cancelled'], true)) {
                    $this->applyGatewayResult($payment, $result, 'reconcile');
                    $reconciled++;
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $expiredSubscriptions = 0;
        $downgraded = 0;

        $subscriptions = Subscription::query()
            ->where('status', 'active')
            ->where('ends_at', '<=', now())
            ->limit(200)
            ->get();

        foreach ($subscriptions as $subscription) {
            $didDowngrade = DB::transaction(function () use ($subscription): bool {
                /** @var Subscription|null $locked */
                $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();
                if (! $locked || $locked->status !== 'active') {
                    return false;
                }

                $locked->forceFill([
                    'status' => 'expired',
                    'cancelled_at' => $locked->cancelled_at ?: now(),
                ])->save();

                $stillActive = Subscription::query()
                    ->where('project_id', $locked->project_id)
                    ->where('status', 'active')
                    ->exists();

                if ($stillActive) {
                    return false;
                }

                $project = Project::query()->whereKey($locked->project_id)->lockForUpdate()->first();
                if (! $project) {
                    return false;
                }

                if ($project->plan_expires_at === null || $project->plan_expires_at->lte(now())) {
                    $this->downgradeProject($project, 'expired');

                    return true;
                }

                return false;
            });

            $expiredSubscriptions++;
            if ($didDowngrade) {
                $downgraded++;
            }
        }

        return [
            'expired_payments' => $expiredPayments,
            'reconciled' => $reconciled,
            'expired_subscriptions' => $expiredSubscriptions,
            'downgraded' => $downgraded,
        ];
    }

    public function defaultPlan(): ?Plan
    {
        return Plan::query()->where('is_default', true)->first()
            ?: Plan::query()->orderBy('price')->orderBy('sort')->first();
    }

    public function downgradeProject(Project $project, string $status = 'expired'): void
    {
        $default = $this->defaultPlan();

        $project->forceFill([
            'plan_id' => $default?->id,
            'plan' => $default?->name ?? 'Free',
            'daily_limit' => $default?->daily_limit ?? (int) config('mira.daily_free_units', 1000),
            'plan_expires_at' => null,
            'subscription_status' => $status,
        ])->save();
    }

    /**
     * @return array{plan: ?Plan, project: ?Project, subscription: ?Subscription, invoice: Invoice}|null
     */
    protected function activateEntitlements(Payment $payment): ?array
    {
        $plan = $payment->plan_id ? Plan::query()->find($payment->plan_id) : null;
        $project = $payment->project_id
            ? Project::query()->whereKey($payment->project_id)->lockForUpdate()->first()
            : null;

        $months = $payment->billing_cycle === 'year' ? 12 : 1;
        $subscription = null;

        if ($project) {
            $now = now();
            $samePlan = $plan && (int) $project->plan_id === (int) $plan->id;
            $start = ($samePlan && $project->plan_expires_at && $project->plan_expires_at->isFuture())
                ? $project->plan_expires_at->copy()
                : $now->copy();
            $endsAt = $start->copy()->addMonthsNoOverflow($months);

            if ($plan) {
                $project->forceFill([
                    'plan_id' => $plan->id,
                    'plan' => $plan->name,
                    'daily_limit' => $plan->daily_limit,
                    'plan_expires_at' => $endsAt,
                    'subscription_status' => 'active',
                ])->save();
            }

            Subscription::query()
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'superseded',
                    'cancelled_at' => $now,
                    'updated_at' => $now,
                ]);

            $subscription = Subscription::query()->firstOrCreate(
                ['payment_id' => $payment->id],
                [
                    'user_id' => $payment->user_id,
                    'project_id' => $project->id,
                    'plan_id' => $plan?->id,
                    'plan_name' => $plan?->name ?? $payment->plan_name,
                    'status' => 'active',
                    'billing_cycle' => $payment->billing_cycle,
                    'starts_at' => $start,
                    'ends_at' => $endsAt,
                ]
            );

            $payment->forceFill(['expires_at' => $endsAt])->save();
        }

        $invoice = Invoice::query()->where('payment_id', $payment->id)->first();

        if (! $invoice) {
            $planName = $plan?->name ?? ($payment->plan_name ?: 'Plan');
            $user = $payment->user;
            $customer = (array) ($payment->customer ?? []);

            $invoice = Invoice::query()->create([
                'number' => 'TMP-'.Str::uuid(),
                'user_id' => $payment->user_id,
                'payment_id' => $payment->id,
                'status' => 'paid',
                'subtotal' => $payment->amount,
                'total' => $payment->amount,
                'currency' => $payment->currency,
                'line_items' => [[
                    'description' => $planName.' plan - '.($payment->billing_cycle === 'year' ? 'yearly' : 'monthly'),
                    'quantity' => 1,
                    'unit_amount' => $payment->amount,
                    'amount' => $payment->amount,
                ]],
                'billing_name' => $customer['name'] ?? $user?->name,
                'billing_email' => $customer['email'] ?? $user?->email,
                'issued_at' => $payment->paid_at ?: now(),
                'paid_at' => $payment->paid_at ?: now(),
            ]);

            $prefix = trim((string) mira_setting('billing.invoice_prefix', 'INV')) ?: 'INV';
            $invoice->forceFill([
                'number' => $prefix.'-'.($payment->paid_at ?: now())->format('Y').'-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT),
            ])->save();
        }

        if (! $plan && ! $project) {
            return ['plan' => null, 'project' => null, 'subscription' => null, 'invoice' => $invoice];
        }

        return [
            'plan' => $plan,
            'project' => $project,
            'subscription' => $subscription,
            'invoice' => $invoice,
        ];
    }

    /**
     * Update payment totals after a refund completes. Must run inside a transaction
     * with the payment row already locked. Returns cancellation context on a full refund.
     *
     * @return array{project: ?Project, subscription: ?Subscription}|null
     */
    protected function applyCompletedRefund(Payment $payment, int $amount, array $metadata = []): ?array
    {
        if (! in_array($payment->status, ['paid', 'partially_refunded', 'refunded'], true)) {
            return null;
        }

        $refunded = min((int) $payment->amount, (int) $payment->refunded_amount + $amount);
        $fullyRefunded = $refunded >= (int) $payment->amount;

        $payment->forceFill([
            'refunded_amount' => $refunded,
            'status' => $fullyRefunded ? 'refunded' : 'partially_refunded',
        ])->save();

        if (! $fullyRefunded) {
            return null;
        }

        $subscription = Subscription::query()
            ->where('payment_id', $payment->id)
            ->where('status', 'active')
            ->first();

        if ($subscription) {
            $subscription->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_at' => now(),
            ])->save();
        }

        $project = $payment->project_id
            ? Project::query()->whereKey($payment->project_id)->lockForUpdate()->first()
            : null;

        if ($project) {
            $otherActive = Subscription::query()
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->exists();

            if (! $otherActive && (int) $project->plan_id === (int) $payment->plan_id) {
                $this->downgradeProject($project, 'cancelled');
            }
        }

        return ['project' => $project, 'subscription' => $subscription];
    }

    protected function applyRefundWebhook(Payment $payment, array $result, PaymentEvent $event): void
    {
        $incoming = strtolower((string) ($result['status'] ?? ''));
        $metadata = (array) ($result['metadata'] ?? []);
        $cumulative = ! empty($metadata['refund_amount_cumulative']);
        $gatewayRefundId = $metadata['stripe_refund_id']
            ?? $metadata['razorpay_refund_id']
            ?? $metadata['paystack_refund_id']
            ?? $metadata['paypal_refund_from']
            ?? null;
        if ($gatewayRefundId === null && ! $cumulative) {
            $gatewayRefundId = $result['gateway_payment_id'] ?? null;
        }
        $gatewayRefundId = is_scalar($gatewayRefundId) && (string) $gatewayRefundId !== '' ? (string) $gatewayRefundId : null;
        $refundUuid = is_string($metadata['refund_uuid'] ?? null) && $metadata['refund_uuid'] !== '' ? $metadata['refund_uuid'] : null;
        $chargeId = is_string($metadata['charge_id'] ?? null) && $metadata['charge_id'] !== '' ? $metadata['charge_id'] : null;
        $webhookAmount = isset($result['amount']) && $result['amount'] !== null ? (int) $result['amount'] : null;
        $response = (array) ($result['response'] ?? []);

        $cancelled = null;

        DB::transaction(function () use ($payment, $incoming, $gatewayRefundId, $refundUuid, $chargeId, $cumulative, $webhookAmount, $metadata, $response, $result, $event, &$cancelled): void {
            /** @var Payment $locked */
            $locked = Payment::query()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            $existing = null;
            if ($gatewayRefundId !== null || $refundUuid !== null) {
                $existingQuery = Refund::query()->where('payment_id', $locked->id);
                $existingQuery->where(function ($q) use ($gatewayRefundId, $refundUuid) {
                    if ($gatewayRefundId !== null) {
                        $q->where('gateway_refund_id', $gatewayRefundId);
                    }
                    if ($refundUuid !== null) {
                        $method = $gatewayRefundId !== null ? 'orWhere' : 'where';
                        $q->{$method}('id', $refundUuid);
                    }
                });
                $existing = $existingQuery->orderBy('id')->lockForUpdate()->first();
            }

            if ($existing) {
                // Stripe emits refund.created, charge.refunded and refund.updated for
                // one refund. Matching the stored refund or UUID makes all of them
                // idempotent instead of recording the same money more than once.
                if ($incoming === 'refunded') {
                    if ($existing->status !== 'completed') {
                        $existing->forceFill([
                            'status' => 'completed',
                            'gateway_refund_id' => $gatewayRefundId ?: $existing->gateway_refund_id,
                            'failure_reason' => null,
                            'processed_at' => $existing->processed_at ?: now(),
                            'metadata' => array_merge((array) ($existing->metadata ?? []), ['webhook' => $metadata]),
                        ])->save();

                        $cancelled = $this->applyCompletedRefund($locked, (int) $existing->amount, $metadata);
                    } elseif ($gatewayRefundId !== null && ! $existing->gateway_refund_id) {
                        $existing->forceFill(['gateway_refund_id' => $gatewayRefundId])->save();
                    }
                } elseif ($incoming === 'refund_failed' || $incoming === 'refund_pending') {
                    if ($existing->status !== 'completed') {
                        $existing->forceFill([
                            'status' => $incoming === 'refund_failed' ? 'failed' : 'pending',
                            'gateway_refund_id' => $gatewayRefundId ?: $existing->gateway_refund_id,
                            'failure_reason' => $incoming === 'refund_failed'
                                ? mb_substr((string) ($result['failure_reason'] ?? 'The gateway reported the refund as failed.'), 0, 500)
                                : $existing->failure_reason,
                            'metadata' => array_merge((array) ($existing->metadata ?? []), ['webhook' => $metadata]),
                        ])->save();
                    }
                }
            } else {
                $pendingQuery = Refund::query()->where('payment_id', $locked->id)->where('status', 'pending');
                if ($gatewayRefundId !== null) {
                    $pendingQuery->where(function ($q) use ($gatewayRefundId) {
                        $q->where('gateway_refund_id', $gatewayRefundId)->orWhereNull('gateway_refund_id');
                    });
                }
                $pending = (clone $pendingQuery)->orderBy('id')->lockForUpdate()->first();

                if ($incoming === 'refunded') {
                    if ($pending) {
                        $refundAmount = (int) $pending->amount;
                        $pending->forceFill([
                            'status' => 'completed',
                            'gateway_refund_id' => $gatewayRefundId ?: $pending->gateway_refund_id,
                            'processed_at' => now(),
                            'metadata' => array_merge((array) ($pending->metadata ?? []), ['webhook' => $metadata]),
                        ])->save();

                        $cancelled = $this->applyCompletedRefund($locked, $refundAmount, $metadata);
                    } else {
                        // Unsolicited refund (e.g. issued from the provider dashboard).
                        $remaining = max(0, (int) $locked->amount - (int) $locked->refunded_amount - $this->pendingRefundSum($locked->id));
                        if ($remaining > 0) {
                            $adopted = false;

                            // If charge.refunded arrived before refund.created, adopt the
                            // synthetic refund for the same charge instead of adding it twice.
                            if (! $cumulative && $gatewayRefundId !== null && $chargeId !== null && $webhookAmount !== null) {
                                $synthetic = Refund::query()
                                    ->where('payment_id', $locked->id)
                                    ->where('status', 'completed')
                                    ->where(function ($q) {
                                        $q->where('gateway_refund_id', 'like', 'webhook-%')->orWhereNull('gateway_refund_id');
                                    })
                                    ->orderBy('id')
                                    ->get()
                                    ->first(function (Refund $refund) use ($chargeId, $webhookAmount): bool {
                                        $webhook = (array) (($refund->metadata ?? [])['webhook'] ?? []);

                                        return ($webhook['charge_id'] ?? null) === $chargeId
                                            && (int) $refund->amount === $webhookAmount;
                                    });

                                if ($synthetic) {
                                    $synthetic->forceFill([
                                        'gateway_refund_id' => $gatewayRefundId,
                                        'metadata' => array_merge((array) ($synthetic->metadata ?? []), ['webhook' => $metadata]),
                                    ])->save();
                                    $adopted = true;
                                }
                            }

                            if (! $adopted) {
                                $target = $webhookAmount !== null && $webhookAmount > 0 ? min((int) $locked->amount, $webhookAmount) : $remaining;

                                if ($cumulative) {
                                    $delta = max(0, min($remaining, $target - (int) $locked->refunded_amount));
                                } else {
                                    $delta = max(0, min($remaining, $target));
                                }

                                if ($delta > 0) {
                                    Refund::query()->create([
                                        'payment_id' => $locked->id,
                                        'amount' => $delta,
                                        'currency' => $locked->currency,
                                        'status' => 'completed',
                                        'gateway_refund_id' => ($cumulative ? null : $gatewayRefundId) ?: 'webhook-'.($event->event_id ?: $event->id),
                                        'reason' => 'Refund reported by '.$locked->gateway_code.' webhook',
                                        'processed_at' => now(),
                                        'metadata' => ['webhook' => $metadata, 'response' => $response],
                                    ]);

                                    $cancelled = $this->applyCompletedRefund($locked, $delta, $metadata);
                                }
                            }
                        }
                    }
                } elseif ($incoming === 'refund_failed' || $incoming === 'refund_pending') {
                    if ($pending) {
                        $pending->forceFill([
                            'status' => $incoming === 'refund_failed' ? 'failed' : 'pending',
                            'gateway_refund_id' => $gatewayRefundId ?: $pending->gateway_refund_id,
                            'failure_reason' => $incoming === 'refund_failed'
                                ? mb_substr((string) ($result['failure_reason'] ?? 'The gateway reported the refund as failed.'), 0, 500)
                                : $pending->failure_reason,
                            'metadata' => array_merge((array) ($pending->metadata ?? []), ['webhook' => $metadata]),
                        ])->save();
                    }
                }
            }

            $event->forceFill([
                'payment_id' => $locked->id,
                'status' => 'processed',
                'processed_at' => now(),
            ])->save();
        });

        if ($cancelled) {
            $this->sendSubscriptionCancelledEmail($payment->fresh(['user']), $cancelled['project']);
        }
    }

    protected function pendingRefundSum(int $paymentId): int
    {
        return (int) Refund::query()->where('payment_id', $paymentId)->where('status', 'pending')->sum('amount');
    }

    protected function findPaymentForWebhook(PaymentGateway $gateway, array $result): ?Payment
    {
        $reference = $result['reference'] ?? null;
        $orderId = $result['gateway_order_id'] ?? null;
        $paymentId = $result['gateway_payment_id'] ?? null;

        if (is_string($reference) && $reference !== '') {
            $payment = Payment::query()->where('gateway_code', $gateway->code)->where('reference', $reference)->first();
            if ($payment) {
                return $payment;
            }
        }

        if (is_string($orderId) && $orderId !== '') {
            $payment = Payment::query()->where('gateway_code', $gateway->code)->where('gateway_order_id', $orderId)->first();
            if ($payment) {
                return $payment;
            }
        }

        if (is_string($paymentId) && $paymentId !== '') {
            $payment = Payment::query()->where('gateway_code', $gateway->code)->where('gateway_payment_id', $paymentId)->first();
            if ($payment) {
                return $payment;
            }
        }

        return null;
    }

    /**
     * @param  array{plan: ?Plan, project: ?Project, subscription: ?Subscription, invoice: Invoice}  $activated
     */
    protected function sendReceiptEmails(Payment $payment, array $activated): void
    {
        $payment->loadMissing('user');
        $invoice = $activated['invoice'];
        $plan = $activated['plan'];
        $customer = (array) ($payment->customer ?? []);
        $email = $customer['email'] ?? $payment->user?->email;

        if (! $email) {
            return;
        }

        $data = [
            'name' => $customer['name'] ?? $payment->user?->name ?? 'Customer',
            'plan' => $plan?->name ?? $payment->plan_name,
            'amount' => Money::format($payment->amount, $payment->currency),
            'currency' => $payment->currency,
            'date' => ($payment->paid_at ?: now())->format('F j, Y'),
            'invoice_number' => $invoice->number,
            'action_url' => url('/app/usage'),
        ];

        MailTemplates::send('payment-receipt', $email, $data);

        if (! $invoice->email_sent_at) {
            MailTemplates::send('invoice-ready', $email, $data);
            $invoice->forceFill(['email_sent_at' => now()])->save();
        }
    }

    protected function sendSubscriptionCancelledEmail(Payment $payment, ?Project $project): void
    {
        $payment->loadMissing('user');
        $customer = (array) ($payment->customer ?? []);
        $email = $customer['email'] ?? $payment->user?->email;

        if (! $email) {
            return;
        }

        MailTemplates::send('subscription-cancelled', $email, [
            'name' => $customer['name'] ?? $payment->user?->name ?? 'Customer',
            'plan' => $payment->plan_name,
            'project' => $project?->name ?? '',
            'amount' => Money::format($payment->amount, $payment->currency),
            'currency' => $payment->currency,
            'date' => now()->format('F j, Y'),
            'invoice_number' => Invoice::query()->where('payment_id', $payment->id)->value('number') ?? '',
            'action_url' => url('/app/usage'),
        ]);
    }

    protected function recordEvent(
        PaymentGateway $gateway,
        ?Payment $payment,
        ?string $eventType,
        string $status,
        bool $signatureValid,
        array $payload,
        ?string $error
    ): void {
        try {
            PaymentEvent::query()->create([
                'gateway_id' => $gateway->id,
                'payment_id' => $payment?->id,
                'gateway_code' => $gateway->code,
                'event_id' => null,
                'event_type' => $eventType ? mb_substr($eventType, 0, 100) : null,
                'status' => $status,
                'signature_valid' => $signatureValid,
                'payload' => $payload,
                'error' => $error ? mb_substr($error, 0, 2000) : null,
                'processed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected function mergeMetadata(array $existing, array $incoming): array
    {
        $incoming = array_filter($incoming, fn ($value) => $value !== null);

        return array_merge($existing, $incoming);
    }
}
