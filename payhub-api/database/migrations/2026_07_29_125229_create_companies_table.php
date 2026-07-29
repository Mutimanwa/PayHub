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
        Schema::create('companies',function(Blueprint $table){

$table->id();


$table->uuid('uuid')
      ->unique();


$table->string('name',150);


$table->string('email')
      ->unique();


$table->string('phone',50)
      ->nullable();


$table->string('country')
      ->default('BDI');


$table->string('website')
      ->nullable();


$table->string('logo')
      ->nullable();


$table->enum('status',[
    'pending',
    'active',
    'inactive',
    'suspended'
])
->default('pending');


$table->timestamps();


$table->index('status');

});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
