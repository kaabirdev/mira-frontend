<?php

namespace Tests\Concerns;

use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Project;
use App\Models\User;
use App\Support\Payments\Money;
use Illuminate\Support\Str;

trait InteractsWithBilling
{
    protected function makeUser(string $email = 'customer@example.com', string $name = 'Test Customer'): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password123',
        ]);
    }

    protected function makeProject(User $user, string $name = 'Test Project'): Project
    {
        return Project::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'environment' => 'live',
            'plan' => 'Free',
            'daily_limit' => 1000,
        ]);
    }

    protected function growthPlan(): Plan
    {
        return Plan::query()->where('slug', 'growth')->firstOrFail();
    }

    protected function freePlan(): Plan
    {
        return Plan::query()->where('slug', 'free')->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function defaultCredentials(string $code): array
    {
        return match ($code) {
            'stripe' => ['secret_key' => 'sk_test_mira', 'publishable_key' => 'pk_test_mira', 'webhook_secret' => 'whsec_mira'],
            'paypal' => ['client_id' => 'paypal-client', 'client_secret' => 'paypal-secret', 'webhook_id' => 'WH-MIRA'],
            'razorpay' => ['key_id' => 'rzp_test_mira', 'key_secret' => 'rzp_secret_mira', 'webhook_secret' => 'rzp_webhook_mira'],
            'paystack' => ['secret_key' => 'sk_test_paystack', 'public_key' => 'pk_test_paystack'],
            'sslcommerz' => ['store_id' => 'mira_store', 'store_password' => 'mira_store_pass'],
            'bkash' => ['app_key' => 'bkash_key', 'app_secret' => 'bkash_secret', 'username' => 'bkash_user', 'password' => 'bkash_password'],
            'nagad' => ['merchant_id' => 'NAGADMERCHANT', 'merchant_number' => '01700000000', 'public_key' => 'public', 'private_key' => 'private'],
        };
    }

    protected function enableGateway(string $code, ?array $credentials = null, array $overrides = []): PaymentGateway
    {
        $gateway = PaymentGateway::query()->where('code', $code)->firstOrFail();

        $gateway->update(array_merge([
            'credentials' => $credentials ?? $this->defaultCredentials($code),
            'is_enabled' => true,
            'mode' => 'sandbox',
            'exchange_rate' => 1,
        ], $overrides));

        return $gateway->fresh();
    }

    protected function makePendingPayment(
        PaymentGateway $gateway,
        User $user,
        Project $project,
        Plan $plan,
        string $cycle = 'month',
        array $overrides = []
    ): Payment {
        $baseAmount = $plan->priceFor($cycle);
        $amount = Money::convert($baseAmount, $plan->currency, $gateway->currency, $gateway->exchange_rate);

        return Payment::query()->create(array_merge([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'plan_id' => $plan->id,
            'gateway_id' => $gateway->id,
            'gateway_code' => $gateway->code,
            'amount' => $amount,
            'currency' => $gateway->currency,
            'base_amount' => $baseAmount,
            'base_currency' => $plan->currency,
            'exchange_rate' => $gateway->exchange_rate,
            'plan_name' => $plan->name,
            'billing_cycle' => $cycle,
            'status' => 'pending',
            'attempts' => 1,
            'customer' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => '',
            ],
            'metadata' => ['plan_slug' => $plan->slug],
            'expires_at' => now()->addHours(24),
        ], $overrides));
    }
}
