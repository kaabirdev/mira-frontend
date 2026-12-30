<?php

namespace Database\Seeders;

use App\Models\PaymentGateway;
use App\Models\Plan;
use App\Models\Setting;
use App\Support\Settings;
use Illuminate\Database\Seeder;

class BillingSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'slug' => 'free', 'name' => 'Free', 'description' => 'Free forever',
                'price' => 0, 'yearly_price' => 0, 'currency' => 'USD', 'daily_limit' => 1000,
                'features' => ['1 project on this plan', 'Web Push, FCM and APNs', 'Delivery logs - 7 days', 'Community support'],
                'is_active' => true, 'is_default' => true, 'show_on_landing' => true, 'show_on_pricing' => true, 'sort' => 0,
            ],
            [
                'slug' => 'growth', 'name' => 'Growth', 'description' => 'More daily units and longer log retention',
                'price' => 1900, 'yearly_price' => 19000, 'currency' => 'USD', 'daily_limit' => 50000,
                'features' => ['10 projects', '50,000 units / day per project', '30-day delivery logs', 'Webhooks & analytics', 'Email support'],
                'is_active' => true, 'is_default' => false, 'show_on_landing' => true, 'show_on_pricing' => true, 'sort' => 1,
            ],
            [
                'slug' => 'scale', 'name' => 'Scale', 'description' => 'High-volume delivery with priority workers',
                'price' => 9900, 'yearly_price' => 99000, 'currency' => 'USD', 'daily_limit' => 500000,
                'features' => ['Unlimited projects', '500,000 units / day per project', '90-day delivery logs', 'Priority queue workers', 'Priority support'],
                'is_active' => true, 'is_default' => false, 'show_on_landing' => true, 'show_on_pricing' => true, 'sort' => 2,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::query()->firstOrCreate(['slug' => $plan['slug']], $plan);
        }

        $gateways = [
            ['code' => 'stripe', 'name' => 'Stripe', 'currency' => 'USD', 'sort' => 0],
            ['code' => 'paypal', 'name' => 'PayPal', 'currency' => 'USD', 'sort' => 1],
            ['code' => 'razorpay', 'name' => 'Razorpay', 'currency' => 'INR', 'sort' => 2],
            ['code' => 'paystack', 'name' => 'Paystack', 'currency' => 'NGN', 'sort' => 3],
            ['code' => 'sslcommerz', 'name' => 'SSLCommerz', 'currency' => 'BDT', 'sort' => 4],
            ['code' => 'bkash', 'name' => 'bKash', 'currency' => 'BDT', 'sort' => 5],
            ['code' => 'nagad', 'name' => 'Nagad', 'currency' => 'BDT', 'sort' => 6],
        ];

        foreach ($gateways as $gateway) {
            PaymentGateway::query()->firstOrCreate(['code' => $gateway['code']], array_merge([
                'is_enabled' => false,
                'mode' => 'sandbox',
                'exchange_rate' => 1,
                'credentials' => [],
                'settings' => [],
            ], $gateway));
        }

        $settings = [
            ['billing.currency', 'USD', 'billing', 'text', 'Base currency', 'Default currency for new plans and displayed prices. Each plan also stores its own currency.'],
            ['billing.invoice_prefix', 'INV', 'billing', 'text', 'Invoice prefix', 'Prefix used for generated invoice numbers.'],
            ['billing.notes', 'Gateways run in sandbox mode until you switch them to live. Configure each gateway under Billing -> Payment gateways, paste its webhook URL in the provider dashboard, and enable it when your credentials are verified.', 'billing', 'textarea', 'Billing notes', 'Shown to administrators on the billing pages.'],
        ];

        $sort = (int) Setting::query()->max('sort') + 1;
        foreach ($settings as [$key, $value, $group, $type, $label, $description]) {
            Setting::query()->firstOrCreate(['key' => $key], [
                'value' => $value,
                'group' => $group,
                'type' => $type,
                'label' => $label,
                'description' => $description,
                'is_public' => false,
                'sort' => $sort++,
            ]);
        }

        Settings::flush();
    }
}
