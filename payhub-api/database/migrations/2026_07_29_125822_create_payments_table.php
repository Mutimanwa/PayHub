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
       Schema::create('payments',function(Blueprint $table){

$table->id();


$table->uuid('uuid')
      ->unique();


$table->foreignId('company_id')
      ->constrained();


$table->foreignId('provider_id')
      ->nullable()
      ->constrained();


$table->string('reference')
      ->unique();


$table->string('external_reference')
      ->nullable();


$table->string('provider_transaction_id')
      ->nullable();


$table->decimal('amount',15,2);


$table->decimal('fee',15,2)
      ->default(0);


$table->decimal('net_amount',15,2)
      ->default(0);


$table->string('currency',10)
      ->default('EUR');


$table->enum('environment',[
    'sandbox',
    'production'
])
->default('sandbox');


$table->enum('status',[
    'created',
    'pending',
    'processing',
    'success',
    'failed',
    'cancelled',
    'refunded'
])
->default('created');


$table->string('customer_name')
      ->nullable();


$table->string('customer_email')
      ->nullable();


$table->string('customer_phone')
      ->nullable();


$table->string('idempotency_key')
      ->nullable();


$table->json('metadata')
      ->nullable();


$table->timestamp('paid_at')
      ->nullable();


$table->timestamps();


$table->index([
    'company_id',
    'status'
]);

});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
