<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('public_key', 255)->unique();
            $table->string('secret_hash', 255);
            $table->string('secret_last_four', 10)->nullable();
            $table->string('environment', 50)->default('sandbox');
            $table->string('status', 50)->default('active');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_rotated_at')->nullable();
            $table->unsignedBigInteger('rotated_from_id')->nullable();
            $table->json('ip_whitelist')->nullable();
            $table->json('permissions')->nullable();
            $table->integer('rate_limit')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('rotated_from_id')->references('id')->on('api_keys')->onDelete('set null');
            $table->index(['public_key', 'environment', 'status']);
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 10)->default('EUR');
            $table->decimal('balance', 18, 4)->default(0);
            $table->decimal('ledger_balance', 18, 4)->default(0);
            $table->decimal('frozen_amount', 18, 4)->default(0);
            $table->timestamp('last_transaction_at')->nullable();
            $table->string('status', 50)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'currency']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('type', 50);
            $table->decimal('amount', 18, 4);
            $table->decimal('balance_before', 18, 4)->nullable();
            $table->decimal('balance_after', 18, 4)->nullable();
            $table->text('description')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['wallet_id', 'created_at']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('api_keys');
    }
};
