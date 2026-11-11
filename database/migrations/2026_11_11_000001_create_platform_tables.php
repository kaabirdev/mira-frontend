<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('provider_id', 190);
            $table->string('nickname')->nullable();
            $table->string('avatar', 500)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_id']);
            $table->unique(['user_id', 'provider']);
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('name');
            $table->string('category', 40)->default('account');
            $table->string('locale', 10)->default('en');
            $table->string('description')->nullable();
            $table->string('subject');
            $table->longText('body');
            $table->json('variables')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_system')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['category', 'is_enabled']);
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('to_email', 190)->index();
            $table->string('template_key', 80)->nullable()->index();
            $table->string('subject');
            $table->string('status', 20)->default('sent');
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('cron_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 60)->index();
            $table->string('status', 20)->default('success');
            $table->text('output')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('ran_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cron_runs');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('social_accounts');
    }
};
