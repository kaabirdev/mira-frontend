<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Project;
use App\Models\Refund;
use App\Models\User;
use App\Support\Payments\PaymentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Optional demo content for local evaluation and screenshots.
 *
 * The clean installer database intentionally contains no customers or delivery
 * history. Run this seeder only when you want a populated demo workspace:
 *
 *     php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends DatabaseSeeder
{
    public function run(): void
    {
        mt_srand(20261229);

        $admin = Admin::query()->firstOrCreate(
            ['email' => 'admin@mira.local'],
            [
                'name' => 'Mira Admin',
                'password' => Hash::make('Admin!Mira2026'),
                'role' => 'super',
                'is_active' => true,
            ]
        );

        $user = User::query()->firstOrCreate(
            ['email' => 'demo@mira.local'],
            ['name' => 'Demo Customer', 'password' => 'Demo!Mira2026']
        );
        $user->forceFill([
            'name' => 'Demo Customer',
            'password' => 'Demo!Mira2026',
            'email_verified_at' => $user->email_verified_at ?: now(),
        ])->save();

        $free = Plan::query()->where('is_default', true)->first()
            ?: Plan::query()->orderBy('price')->orderBy('sort')->first();

        $projectSpecs = [
            ['Demo Project', 'demo-project', 'live', 96],
            ['Demo Mobile App', 'demo-mobile-app', 'test', 58],
            ['Demo Marketing Site', 'demo-marketing-site', 'live', 24],
        ];

        $projects = [];
        foreach ($projectSpecs as [$name, $slug, $environment, $createdDaysAgo]) {
            $project = Project::query()->firstOrCreate(
                ['user_id' => $user->id, 'slug' => $slug],
                [
                    'name' => $name,
                    'environment' => $environment,
                    'plan' => $free?->name ?? 'Free',
                    'plan_id' => $free?->id,
                    'daily_limit' => $free?->daily_limit ?? 1000,
                    'timezone' => 'UTC',
                    'is_active' => true,
                    'created_at' => now()->subDays($createdDaysAgo),
                ]
            );

            if (! $project->created_at) {
                $project->created_at = now()->subDays($createdDaysAgo);
                $project->save();
            }

            $projects[] = $project;
        }

        // Reuses the rich demo-content generator shipped with Mira.
        $this->seedDemoData($user, $projects, $admin);

        $this->seedDemoGateways();
        $this->seedDemoBilling($user, $projects, $admin);
    }

    protected function seedDemoGateways(): void
    {
        $secret = trim((string) config('services.stripe.test_secret_key', ''));
        $publishable = trim((string) config('services.stripe.test_publishable_key', ''));
        $webhookSecret = trim((string) config('services.stripe.test_webhook_secret', ''));
        $hasStripeTestKeys = $secret !== '' && $webhookSecret !== '';

        foreach (PaymentGateway::query()->get() as $gateway) {
            $settings = is_array($gateway->settings) ? $gateway->settings : [];
            $credentials = is_array($gateway->credentials) ? $gateway->credentials : [];

            // Remove the legacy simulated-checkout marker from older demo databases.
            unset($settings['demo_checkout']);

            $legacyFake = $this->hasLegacyDemoCredentials($credentials);
            if ($legacyFake) {
                $credentials = [];
            }

            if ($gateway->code === 'stripe' && $hasStripeTestKeys) {
                $gateway->forceFill([
                    'currency' => 'USD',
                    'exchange_rate' => 1,
                    'mode' => 'sandbox',
                    'credentials' => [
                        'secret_key' => $secret,
                        'publishable_key' => $publishable,
                        'webhook_secret' => $webhookSecret,
                    ],
                    'settings' => $settings,
                    'is_enabled' => true,
                ])->save();

                continue;
            }

            // Never seed or keep fake credentials that would fail at the
            // provider's hosted checkout. Real admin-saved credentials are kept.
            $gateway->forceFill([
                'credentials' => $credentials,
                'settings' => $settings,
                'is_enabled' => $legacyFake ? false : (bool) $gateway->is_enabled,
            ])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function hasLegacyDemoCredentials(array $credentials): bool
    {
        foreach ($credentials as $value) {
            if (is_array($value) && $this->hasLegacyDemoCredentials($value)) {
                return true;
            }

            if (is_string($value) && preg_match('/mira[_-]demo/i', $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, Project>  $projects
     */
    protected function seedDemoBilling(User $user, array $projects, Admin $admin): void
    {
        $growth = Plan::query()->where('slug', 'growth')->first();
        $scale = Plan::query()->where('slug', 'scale')->first();
        $stripe = PaymentGateway::query()->where('code', 'stripe')->first();

        if (! $projects || ! $growth || ! $stripe) {
            return;
        }

        $primary = $projects[0];
        $mobile = $projects[1] ?? $primary;
        $customer = [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '+1 555 010 2026',
        ];

        // 1. A completed Growth purchase on the mobile project so paid-plan UI,
        //    invoices and subscription state are populated in the demo.
        if (! Payment::query()->where('idempotency_key', 'demo-seed-mobile-growth')->exists()) {
            $payment = Payment::query()->create([
                'user_id' => $user->id,
                'project_id' => $mobile->id,
                'plan_id' => $growth->id,
                'gateway_id' => $stripe->id,
                'gateway_code' => $stripe->code,
                'amount' => $growth->price,
                'currency' => $growth->currency,
                'base_amount' => $growth->price,
                'base_currency' => $growth->currency,
                'exchange_rate' => 1,
                'plan_name' => $growth->name,
                'billing_cycle' => 'month',
                'status' => 'pending',
                'idempotency_key' => 'demo-seed-mobile-growth',
                'attempts' => 1,
                'customer' => $customer,
                'metadata' => [
                    'plan_slug' => $growth->slug,
                    'project_name' => $mobile->name,
                    'source' => 'demo_seed',
                ],
                'expires_at' => now()->addHours(24),
                'created_at' => now()->subDays(16),
                'updated_at' => now()->subDays(16),
            ]);

            app(PaymentService::class)->applyGatewayResult($payment, [
                'status' => 'paid',
                'gateway_order_id' => 'cs_demo_mobile_growth',
                'gateway_payment_id' => 'pi_demo_mobile_growth',
                'amount' => $growth->price,
                'currency' => $growth->currency,
                'metadata' => ['demo' => true],
                'response' => ['demo' => true, 'gateway' => 'stripe'],
            ], 'return');
        }

        // 2. A fully refunded historical Scale payment on the primary project.
        if (! Payment::query()->where('idempotency_key', 'demo-seed-refunded-scale')->exists()) {
            $refundedAt = now()->subDays(38);
            $payment = Payment::query()->create([
                'user_id' => $user->id,
                'project_id' => $primary->id,
                'plan_id' => $scale?->id,
                'gateway_id' => $stripe->id,
                'gateway_code' => $stripe->code,
                'gateway_order_id' => 'cs_demo_refunded_scale',
                'gateway_payment_id' => 'pi_demo_refunded_scale',
                'amount' => $scale?->price ?? 9900,
                'currency' => $scale?->currency ?? 'USD',
                'base_amount' => $scale?->price ?? 9900,
                'base_currency' => $scale?->currency ?? 'USD',
                'exchange_rate' => 1,
                'plan_name' => $scale?->name ?? 'Scale',
                'billing_cycle' => 'month',
                'status' => 'refunded',
                'refunded_amount' => $scale?->price ?? 9900,
                'idempotency_key' => 'demo-seed-refunded-scale',
                'attempts' => 1,
                'customer' => $customer,
                'metadata' => ['source' => 'demo_seed', 'demo' => true],
                'gateway_response' => ['demo' => true, 'refunded' => true],
                'paid_at' => $refundedAt,
                'expires_at' => $refundedAt->copy()->addMonth(),
                'created_at' => $refundedAt,
                'updated_at' => $refundedAt->copy()->addHours(3),
            ]);

            $invoice = Invoice::query()->create([
                'number' => 'TMP-'.Str::uuid(),
                'user_id' => $user->id,
                'payment_id' => $payment->id,
                'status' => 'paid',
                'subtotal' => $payment->amount,
                'total' => $payment->amount,
                'currency' => $payment->currency,
                'line_items' => [[
                    'description' => ($scale?->name ?? 'Scale').' plan - monthly',
                    'quantity' => 1,
                    'unit_amount' => $payment->amount,
                    'amount' => $payment->amount,
                ]],
                'billing_name' => $customer['name'],
                'billing_email' => $customer['email'],
                'issued_at' => $refundedAt,
                'paid_at' => $refundedAt,
                'created_at' => $refundedAt,
                'updated_at' => $refundedAt,
            ]);
            $prefix = trim((string) mira_setting('billing.invoice_prefix', 'INV')) ?: 'INV';
            $invoice->forceFill([
                'number' => $prefix.'-'.$refundedAt->format('Y').'-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT),
            ])->save();

            Refund::query()->create([
                'payment_id' => $payment->id,
                'admin_id' => $admin->id,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'status' => 'completed',
                'gateway_refund_id' => 're_demo_seed_scale',
                'reason' => 'Demo refund - customer changed plan',
                'idempotency_key' => 'demo-seed-refund-scale',
                'processed_at' => $refundedAt->copy()->addHours(3),
                'metadata' => ['demo' => true],
            ]);
        }

        // 3. A failed checkout attempt so payment history shows failure handling.
        if (! Payment::query()->where('idempotency_key', 'demo-seed-failed-attempt')->exists()) {
            $failedAt = now()->subDays(4);
            $payment = Payment::query()->create([
                'user_id' => $user->id,
                'project_id' => $primary->id,
                'plan_id' => $growth->id,
                'gateway_id' => $stripe->id,
                'gateway_code' => $stripe->code,
                'amount' => $growth->price,
                'currency' => $growth->currency,
                'base_amount' => $growth->price,
                'base_currency' => $growth->currency,
                'exchange_rate' => 1,
                'plan_name' => $growth->name,
                'billing_cycle' => 'month',
                'status' => 'failed',
                'failure_reason' => 'Card declined (sandbox demo).',
                'idempotency_key' => 'demo-seed-failed-attempt',
                'attempts' => 1,
                'customer' => $customer,
                'metadata' => ['source' => 'demo_seed', 'demo' => true],
                'gateway_response' => ['demo' => true, 'error' => 'card_declined'],
                'expires_at' => $failedAt->copy()->addDay(),
                'created_at' => $failedAt,
                'updated_at' => $failedAt,
            ]);

            PaymentEvent::query()->create([
                'gateway_id' => $stripe->id,
                'payment_id' => $payment->id,
                'gateway_code' => $stripe->code,
                'event_type' => 'payment.failed',
                'status' => 'processed',
                'signature_valid' => true,
                'payload' => ['demo' => true, 'reason' => 'card_declined'],
                'error' => 'Card declined (sandbox demo).',
                'processed_at' => $failedAt,
            ]);
        }
    }
}
