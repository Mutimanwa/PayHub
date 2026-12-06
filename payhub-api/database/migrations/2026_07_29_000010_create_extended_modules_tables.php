<?php

use App\Shared\Database\SchemaCheckConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Domaine Customer
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->text('address')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('status', 30)->default('active');
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'email']);
            $table->index(['company_id', 'phone']);
            $table->index(['company_id', 'status']);
        });

        // Domaine Checkout
        Schema::create('checkout_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token', 128)->unique();
            $table->bigInteger('amount');
            $table->string('currency', 3)->default('EUR');
            $table->string('status', 30)->default('created');
            $table->timestamp('expires_at')->nullable();
            $table->string('success_url')->nullable();
            $table->string('cancel_url')->nullable();
            $table->string('customer_email', 150)->nullable();
            $table->string('customer_name', 150)->nullable();
            $table->string('customer_phone', 50)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'status']);
            $table->index('expires_at');
        });

        // Domaine PaymentIntent
        Schema::create('payment_intents', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_intent_id')->nullable();
            $table->bigInteger('amount');
            $table->string('currency', 3)->default('EUR');
            $table->string('status', 40)->default('created');
            $table->string('client_secret')->nullable()->unique();
            $table->json('payment_method_types')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
        });

        // Domaine Ledger — plan de comptes & écritures en partie double (M2)
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 120);
            $table->string('name', 150);
            $table->string('type', 30);
            $table->string('normal_balance', 6);
            $table->string('currency', 3);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'code', 'currency'], 'uk_ledger_account');
        });

        SchemaCheckConstraints::createTableWithChecks('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->char('transaction_uuid', 36);
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignId('wallet_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('debit_minor')->default(0);
            $table->bigInteger('credit_minor')->default(0);
            $table->string('currency', 3);
            $table->string('type', 30)->default('settlement');
            $table->text('description')->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('status', 20)->default('posted');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['transaction_uuid', 'account_id'], 'uk_ledger_tx_account');
            $table->index(['transaction_uuid', 'currency'], 'idx_ledger_tx_currency');
            $table->index(['account_id', 'currency', 'status'], 'idx_ledger_account_balance');
            $table->index(['company_id', 'status']);
            $table->index('reference');
            $table->index(['wallet_id', 'created_at']);
        }, [
            'chk_ledger_debit_non_negative' => 'debit_minor >= 0',
            'chk_ledger_credit_non_negative' => 'credit_minor >= 0',
            'chk_ledger_single_sided' => '(debit_minor > 0 AND credit_minor = 0) OR (credit_minor > 0 AND debit_minor = 0)',
        ]);

        // Domaine Developer
        Schema::create('developer_apps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('callback_url')->nullable();
            $table->string('webhook_url')->nullable();
            $table->string('status', 30)->default('active');
            $table->string('api_version', 10)->default('v1');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'status']);
        });

        // Domaine Fraud (journal d'évaluation)
        Schema::create('fraud_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('risk_score', 5, 2)->default(0);
            $table->string('status', 30);
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });

        // Domaine Subscription
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_id', 100);
            $table->string('plan_id', 100);
            $table->string('plan_name', 150);
            $table->bigInteger('amount');
            $table->string('currency', 3)->default('EUR');
            $table->string('interval', 20);
            $table->unsignedInteger('interval_count')->default(1);
            $table->string('status', 30)->default('pending');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'customer_id']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_number', 100)->unique();
            $table->bigInteger('amount');
            $table->string('currency', 3)->default('EUR');
            $table->string('status', 30)->default('draft');
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->timestamp('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['subscription_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('fraud_checks');
        Schema::dropIfExists('developer_apps');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('payment_intents');
        Schema::dropIfExists('checkout_sessions');
        Schema::dropIfExists('customers');
    }
};
