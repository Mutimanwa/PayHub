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
Schema::create('api_keys',function(Blueprint $table){

$table->id();


$table->foreignId('company_id')
      ->constrained()
      ->cascadeOnDelete();


$table->string('name');


$table->string('public_key')
      ->unique();


$table->string('secret_hash');


$table->string('secret_last_four',10)
      ->nullable();


$table->enum('environment',[
    'sandbox',
    'production'
])
->default('sandbox');


$table->enum('status',[
    'active',
    'revoked'
])
->default('active');


$table->timestamp('last_used_at')
      ->nullable();


$table->timestamp('expires_at')
      ->nullable();


$table->timestamps();


$table->index([
    'public_key',
    'environment',
    'status'
]);

});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
