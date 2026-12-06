<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 50)->unique();
            $table->string('type', 50);
            $table->boolean('is_active')->default(true);
            $table->json('config')->nullable();
            $table->timestamps();
            $table->index('code');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->string('reference', 100)->unique();
            $table->string('external_reference', 100)->nullable();
            $table->string('provider_transaction_id')->nullable();
            $table->bigInteger('amount');
            $table->bigInteger('fee')->default(0);
            $table->bigInteger('net_amount')->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->string('environment', 50)->default('sandbox');
            $table->string('status', 50)->default('created');
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_email', 150)->nullable();
            $table->string('customer_phone', 50)->nullable();
            $table->string('idempotency_key')->nullable();
            $table->char('idempotency_request_hash', 64)->nullable();
            $table->unique(['company_id', 'idempotency_key'], 'payments_company_idempotency_idx');
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('redirect_url')->nullable();
            $table->string('callback_url')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->integer('processing_time_ms')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status', 'created_at']);
            $table->index('reference');
            $table->index('external_reference');
            $table->index('provider_transaction_id');
            $table->index('customer_email');
            $table->index('paid_at');
        });

        Schema::create('payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('name')->nullable();
            $table->integer('quantity')->default(1);
            $table->bigInteger('unit_price')->default(0);
            $table->bigInteger('total_price')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_metadata', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->text('value')->nullable();
            $table->timestamps();
            $table->unique(['payment_id', 'key']);
        });

        Schema::create('payment_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('old_status')->nullable();
            $table->string('new_status');
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('payment_id');
        });

        Schema::create('payment_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('recipient_id');
            $table->bigInteger('amount')->default(0);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->string('status', 50)->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('payment_id');
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 100)->unique();
            $table->bigInteger('amount')->default(0);
            $table->string('currency', 3)->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 50)->default('pending');
            $table->string('provider_refund_id')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['payment_id', 'status']);
        });

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained('providers')->nullOnDelete();
            $table->bigInteger('amount')->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->string('payout_method', 50);
            $table->json('destination_details');
            $table->string('reference', 100)->nullable()->unique();
            $table->string('provider_payout_id')->nullable();
            $table->string('status', 50)->default('pending');
            $table->text('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('fee_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fee_type', 50)->default('transaction');
            $table->string('currency', 3)->default('EUR');
            $table->decimal('percentage', 8, 4)->default(0);
            $table->bigInteger('fixed_amount')->default(0);
            $table->bigInteger('min_amount')->nullable();
            $table->bigInteger('max_amount')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'provider_id', 'fee_type', 'currency'], 'idx_fee_rules_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_rules');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_splits');
        Schema::dropIfExists('payment_status_histories');
        Schema::dropIfExists('payment_metadata');
        Schema::dropIfExists('payment_items');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_methods');
    }
};
