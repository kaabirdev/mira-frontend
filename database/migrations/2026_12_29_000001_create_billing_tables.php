<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('yearly_price')->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('daily_limit')->default(1000);
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 80);
            $table->boolean('is_enabled')->default(false);
            $table->string('mode', 20)->default('sandbox');
            $table->char('currency', 3)->default('USD');
            $table->decimal('exchange_rate', 16, 8)->default(1);
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 64)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            $table->string('gateway_code', 40)->index();
            $table->string('gateway_order_id', 191)->nullable()->index();
            $table->string('gateway_payment_id', 191)->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedBigInteger('base_amount')->nullable();
            $table->char('base_currency', 3)->nullable();
            $table->decimal('exchange_rate', 16, 8)->nullable();
            $table->string('plan_name', 80)->nullable();
            $table->string('billing_cycle', 20)->default('month');
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->string('failure_reason', 500)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->unsignedInteger('attempts')->default(0);
            $table->json('metadata')->nullable();
            $table->json('gateway_response')->nullable();
            $table->json('customer')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_name', 80)->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->string('billing_cycle', 20)->default('month');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('cancel_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('status', 20)->default('pending')->index();
            $table->string('gateway_refund_id', 191)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->string('failure_reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('number', 60)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('paid');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->char('currency', 3)->default('USD');
            $table->json('line_items')->nullable();
            $table->string('billing_name')->nullable();
            $table->string('billing_email')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'issued_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gateway_id')->nullable()->constrained('payment_gateways')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway_code', 40)->index();
            $table->string('event_id', 191)->nullable();
            $table->string('event_type', 100)->nullable();
            $table->string('status', 20)->default('processed');
            $table->boolean('signature_valid')->default(false);
            $table->json('payload')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway_code', 'event_id']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedBigInteger('plan_id')->nullable()->index();
            $table->timestamp('plan_expires_at')->nullable();
            $table->string('subscription_status', 20)->nullable();
        });

        $now = now();

        DB::table('plans')->insertOrIgnore([
            [
                'slug' => 'free', 'name' => 'Free', 'description' => 'Free forever',
                'price' => 0, 'yearly_price' => 0, 'currency' => 'USD', 'daily_limit' => 1000,
                'features' => json_encode(['1 project on this plan', 'Web Push, FCM and APNs', 'Delivery logs - 7 days', 'Community support']),
                'is_active' => true, 'is_default' => true, 'sort' => 0, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'slug' => 'growth', 'name' => 'Growth', 'description' => 'More daily units and longer log retention',
                'price' => 1900, 'yearly_price' => 19000, 'currency' => 'USD', 'daily_limit' => 50000,
                'features' => json_encode(['10 projects', '50,000 units / day per project', '30-day delivery logs', 'Webhooks & analytics', 'Email support']),
                'is_active' => true, 'is_default' => false, 'sort' => 1, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'slug' => 'scale', 'name' => 'Scale', 'description' => 'High-volume delivery with priority workers',
                'price' => 9900, 'yearly_price' => 99000, 'currency' => 'USD', 'daily_limit' => 500000,
                'features' => json_encode(['Unlimited projects', '500,000 units / day per project', '90-day delivery logs', 'Priority queue workers', 'Priority support']),
                'is_active' => true, 'is_default' => false, 'sort' => 2, 'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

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
            DB::table('payment_gateways')->insertOrIgnore(array_merge([
                'is_enabled' => false,
                'mode' => 'sandbox',
                'exchange_rate' => 1,
                'credentials' => null,
                'settings' => json_encode([]),
                'created_at' => $now,
                'updated_at' => $now,
            ], $gateway));
        }

        $settings = [
            ['billing.currency', 'USD', 'billing', 'text', 'Base currency', 'Default currency for new plans and displayed prices. Each plan also stores its own currency.', 0],
            ['billing.invoice_prefix', 'INV', 'billing', 'text', 'Invoice prefix', 'Prefix used for generated invoice numbers.', 1],
            ['billing.notes', 'Gateways run in sandbox mode until you switch them to live. Configure each gateway under Billing -> Payment gateways, paste its webhook URL in the provider dashboard, and enable it when your credentials are verified.', 'billing', 'textarea', 'Billing notes', 'Shown to administrators on the billing pages.', 2],
        ];

        foreach ($settings as [$key, $value, $group, $type, $label, $description, $sort]) {
            DB::table('settings')->insertOrIgnore([
                'key' => $key,
                'value' => $value,
                'group' => $group,
                'type' => $type,
                'label' => $label,
                'description' => $description,
                'is_public' => false,
                'sort' => 900 + $sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['plan_id', 'plan_expires_at', 'subscription_status']);
        });

        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_gateways');
        Schema::dropIfExists('plans');
    }
};
