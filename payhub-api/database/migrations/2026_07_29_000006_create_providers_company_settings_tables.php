<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->enum('type', ['mobile_money', 'card', 'bank']);
            $table->boolean('supports_refund')->default(false);
            $table->boolean('supports_webhook')->default(true);
            $table->boolean('supports_recurring')->default(false);
            $table->json('config_schema')->nullable();
            $table->string('logo_url')->nullable();
            $table->string('docs_url')->nullable();
            $table->string('support_email', 150)->nullable();
            $table->integer('priority')->default(0);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->index('slug');
            $table->index('status');
        });

        Schema::create('provider_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100)->nullable();
            $table->string('code', 100)->nullable();
            $table->timestamps();
            $table->unique(['provider_id', 'code']);
        });

        Schema::create('company_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->json('credentials')->nullable();
            $table->enum('mode', ['sandbox', 'production'])->default('sandbox');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->integer('priority')->default(0);
            $table->boolean('is_default')->default(false);
            $table->integer('fallback_priority')->nullable();
            $table->timestamp('last_health_check')->nullable();
            $table->enum('health_status', ['healthy', 'degraded', 'unhealthy'])->default('healthy');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'provider_id']);
            $table->index('status');
        });

        Schema::create('provider_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_provider_id')->constrained('company_providers')->cascadeOnDelete();
            $table->string('client_id')->nullable();
            $table->string('client_secret')->nullable();
            $table->string('api_key')->nullable();
            $table->string('api_secret')->nullable();
            $table->string('webhook_secret')->nullable();
            $table->string('merchant_id')->nullable();
            $table->json('additional_config')->nullable();
            $table->timestamps();
        });

        Schema::create('provider_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->string('old_status')->nullable();
            $table->string('new_status');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('timezone', 50)->default('UTC');
            $table->string('currency', 10)->default('EUR');
            $table->string('language', 10)->default('fr');
            $table->string('webhook_url')->nullable();
            $table->string('callback_url')->nullable();
            $table->foreignId('default_provider_id')->nullable()->constrained('providers')->nullOnDelete();
            $table->string('theme', 50)->default('light');
            $table->boolean('notifications_enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
        Schema::dropIfExists('provider_status_histories');
        Schema::dropIfExists('provider_credentials');
        Schema::dropIfExists('company_providers');
        Schema::dropIfExists('provider_methods');
        Schema::dropIfExists('providers');
    }
};
