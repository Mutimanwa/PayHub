<?php

use App\Shared\Database\SchemaCheckConstraints;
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

        SchemaCheckConstraints::createTableWithChecks('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3)->default('EUR');
            $table->bigInteger('balance')->default(0);
            $table->bigInteger('ledger_balance')->default(0);
            $table->bigInteger('frozen_amount')->default(0);
            $table->timestamp('last_transaction_at')->nullable();
            $table->string('status', 50)->default('active');
            $table->timestamps();
            $table->unique(['company_id', 'currency']);
        }, [
            'chk_wallets_balance_non_negative' => 'balance >= 0',
            'chk_wallets_ledger_non_negative' => 'ledger_balance >= 0',
            'chk_wallets_frozen_non_negative' => 'frozen_amount >= 0',
            'chk_wallets_frozen_lte_balance' => 'frozen_amount <= balance',
        ]);

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('type', 50);
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('currency', 3);
            $table->bigInteger('amount');
            $table->bigInteger('balance_before')->default(0);
            $table->bigInteger('balance_after')->default(0);
            $table->bigInteger('frozen_before')->nullable();
            $table->bigInteger('frozen_after')->nullable();
            $table->text('description')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['source_type', 'source_id', 'type'], 'uk_wallet_tx_source');
            $table->index(['wallet_id', 'created_at']);
            $table->index(['company_id', 'created_at']);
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
