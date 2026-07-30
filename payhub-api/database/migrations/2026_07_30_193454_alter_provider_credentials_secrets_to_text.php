<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{

    public function up(): void
    {
        Schema::table('provider_credentials', function (Blueprint $table) {

            $table->text('client_secret')
                ->nullable()
                ->change();

            $table->text('api_key')
                ->nullable()
                ->change();

            $table->text('api_secret')
                ->nullable()
                ->change();

            $table->text('webhook_secret')
                ->nullable()
                ->change();

        });
    }


    public function down(): void
    {
        Schema::table('provider_credentials', function (Blueprint $table) {

            $table->string('client_secret')
                ->nullable()
                ->change();

            $table->string('api_key')
                ->nullable()
                ->change();

            $table->string('api_secret')
                ->nullable()
                ->change();

            $table->string('webhook_secret')
                ->nullable()
                ->change();

        });
    }
};