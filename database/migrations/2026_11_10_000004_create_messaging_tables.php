<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 80);
            $table->string('platform', 20);
            $table->string('device')->nullable();
            $table->string('provider', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('country', 120)->nullable();
            $table->string('locale', 20)->default('en');
            $table->text('endpoint')->nullable();
            $table->string('status', 24)->default('active');
            $table->json('tags')->nullable();
            $table->string('source', 60)->nullable();
            $table->unsignedInteger('notifications_count')->default(0);
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'external_id']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('uuid', 40)->unique();
            $table->string('title');
            $table->text('body');
            $table->string('url', 2048)->nullable();
            $table->string('icon', 2048)->nullable();
            $table->string('image', 2048)->nullable();
            $table->string('status', 24)->default('pending');
            $table->string('target_type', 24)->default('all');
            $table->string('target_value')->nullable();
            $table->string('audience')->nullable();
            $table->json('platforms')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('accepted')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('pending')->default(0);
            $table->string('idempotency_key')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'idempotency_key']);
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscriber_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 20);
            $table->string('provider', 40)->nullable();
            $table->string('status', 24)->default('pending');
            $table->string('provider_message_id')->nullable();
            $table->string('error_code', 80)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();

            $table->index(['notification_id', 'status']);
            $table->index(['subscriber_id', 'status']);
        });

        Schema::create('usage_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('units')->default(0);
            $table->unsignedInteger('accepted')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('notifications_count')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_daily');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('subscribers');
    }
};
