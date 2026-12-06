<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->text('secret');
            $table->string('environment', 50)->default('sandbox');
            $table->json('events')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->json('payload');
            $table->string('status', 50)->default('pending');
            $table->integer('attempts')->default(0);
            $table->integer('max_attempts')->default(5);
            $table->timestamps();
            $table->timestamp('processed_at')->nullable();
            $table->index(['company_id', 'status']);
        });

        Schema::create('merchant_webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('webhook_event_id')->nullable()->constrained('webhook_events')->cascadeOnDelete();
            $table->foreignId('endpoint_id')->nullable()->constrained('merchant_webhook_endpoints')->cascadeOnDelete();
            $table->string('event', 100)->nullable();
            $table->json('payload')->nullable();
            $table->integer('response_code')->nullable();
            $table->longText('response_body')->nullable();
            $table->text('error_message')->nullable();
            $table->integer('attempts')->default(1);
            $table->timestamp('next_retry_at')->nullable();
            $table->string('status', 50)->default('pending');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_retry_at']);
        });

        Schema::create('provider_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_event_id', 191)->nullable();
            $table->string('event', 100)->nullable();
            $table->json('payload');
            $table->string('status', 50)->default('received');
            $table->timestamp('signature_verified_at')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index('provider_id');
            $table->index(['company_id', 'created_at']);
            // Anti-rejeu / idempotence : un événement fournisseur n'est traité qu'une seule fois.
            $table->unique(['provider_id', 'external_event_id'], 'uk_provider_webhook_event');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 50);
            $table->string('channel', 50);
            $table->string('recipient', 255);
            $table->string('subject', 255)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 50)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('error_message')->nullable();
            $table->integer('attempts')->default(0);
            $table->integer('max_attempts')->default(3);
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('type', 50);
            $table->string('channel', 50);
            $table->string('subject', 255)->nullable();
            $table->text('body');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });

        Schema::create('api_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->string('method', 10)->nullable();
            $table->string('endpoint', 255)->nullable();
            $table->string('ip_address', 50)->nullable();
            $table->integer('response_code')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
            $table->index('response_code');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 100)->nullable();
            $table->string('resource_type', 100)->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('company_id');
            $table->index('user_id');
            $table->index('action');
        });

        Schema::create('provider_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->integer('http_code')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['provider_id', 'created_at']);
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('api_requests');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('provider_webhooks');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('merchant_webhook_deliveries');
        Schema::dropIfExists('merchant_webhook_endpoints');
    }
};
