<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_cache', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('report_type', 50);
            $table->date('period_start');
            $table->date('period_end');
            $table->json('data');
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->unique(['company_id', 'report_type', 'period_start', 'period_end'], 'uk_report_cache');
        });

        Schema::create('daily_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('currency', 3)->default('EUR');
            $table->integer('total_payments')->default(0);
            $table->bigInteger('total_amount')->default(0);
            $table->bigInteger('total_fees')->default(0);
            $table->integer('total_refunds')->default(0);
            $table->bigInteger('refund_amount')->default(0);
            $table->decimal('success_rate', 5, 2)->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'date', 'currency'], 'uk_daily_summary');
        });

        Schema::create('fraud_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('condition_type', 50);
            $table->text('condition_value');
            $table->string('action', 50);
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('company_id');
        });

        Schema::create('fraud_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_id')->constrained('fraud_rules')->cascadeOnDelete();
            $table->decimal('score', 5, 2)->nullable();
            $table->string('status', 50)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_alerts');
        Schema::dropIfExists('fraud_rules');
        Schema::dropIfExists('daily_summaries');
        Schema::dropIfExists('report_cache');
    }
};
