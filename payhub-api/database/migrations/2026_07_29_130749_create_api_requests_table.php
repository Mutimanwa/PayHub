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
        Schema::create('api_requests', function (Blueprint $table) {

            $table->id();

            $table->foreignId('company_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->foreignId('api_key_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->string('method', 10);

            $table->string('endpoint');

            $table->string('ip_address', 45)->nullable();

            $table->integer('response_code')->nullable();

            $table->integer('duration_ms')->nullable();

            $table->timestamps();

            $table->index(['company_id', 'created_at']);
            $table->index(['response_code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_requests');
    }
};
