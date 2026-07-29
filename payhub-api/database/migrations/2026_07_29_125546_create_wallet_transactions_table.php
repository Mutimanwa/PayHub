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
        Schema::create('wallet_transactions',function(Blueprint $table){

$table->id();


$table->foreignId('wallet_id')
      ->constrained();


$table->foreignId('payment_id')
      ->nullable();


$table->enum('type',[
    'credit',
    'debit',
    'fee',
    'refund',
    'payout'
]);


$table->decimal('amount',18,4);


$table->decimal('balance_before',18,4)
      ->nullable();


$table->decimal('balance_after',18,4)
      ->nullable();


$table->text('description')
      ->nullable();


$table->timestamps();

});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
