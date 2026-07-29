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
        Schema::create('providers',function(Blueprint $table){

$table->id();


$table->string('name');


$table->string('slug')
      ->unique();


$table->enum('type',[
    'mobile_money',
    'card',
    'bank'
]);


$table->boolean('supports_refund')
      ->default(false);


$table->boolean('supports_webhook')
      ->default(true);


$table->enum('status',[
    'active',
    'inactive'
])
->default('active');


$table->timestamps();

});

    /**
     *  Provider methods
     */
    Schema::create('provider_methods',function(Blueprint $table){

$table->id();


$table->foreignId('provider_id')
      ->constrained()
      ->cascadeOnDelete();


$table->string('name');


$table->string('code');


$table->timestamps();

});
    }



    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('providers');
    }
};
