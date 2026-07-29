<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
       Schema::create('merchant_webhook_deliveries', function (Blueprint $table) {

            $table->id();

            $table->foreignId('company_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('payment_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('event');

            $table->json('payload');

            $table->integer('response_code')->nullable();

            $table->longText('response_body')->nullable();

            $table->unsignedInteger('attempts')->default(1);

            $table->enum('status', [
                'pending',
                'delivered',
                'failed'
            ])->default('pending');

            $table->timestamp('next_retry_at')->nullable();

            $table->timestamp('delivered_at')->nullable();

            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('merchant_webhook_deliveries');
    }
};
