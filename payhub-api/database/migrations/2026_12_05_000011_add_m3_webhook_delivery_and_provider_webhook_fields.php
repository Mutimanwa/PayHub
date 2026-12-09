<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M3 — Webhooks sortants identifiés par UUID stable (`X-PayHub-Delivery`),
 * reprise observable des webhooks PSP entrants et index d'exploitation des appels PSP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_webhook_deliveries', function (Blueprint $table): void {
            if (! Schema::hasColumn('merchant_webhook_deliveries', 'uuid')) {
                $table->char('uuid', 36)->nullable()->after('id');
                $table->unique('uuid', 'uk_merchant_webhook_deliveries_uuid');
                $table->index(['company_id', 'created_at'], 'idx_merchant_deliveries_company_created');
            }
        });

        // Backfill des éventuelles livraisons historiques.
        DB::table('merchant_webhook_deliveries')
            ->whereNull('uuid')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('merchant_webhook_deliveries')
                        ->where('id', $row->id)
                        ->update(['uuid' => (string) Str::uuid()]);
                }
            });

        Schema::table('provider_webhooks', function (Blueprint $table): void {
            if (! Schema::hasColumn('provider_webhooks', 'attempts')) {
                $table->unsignedInteger('attempts')->default(0)->after('status');
                $table->text('error_message')->nullable()->after('processed_at');
                $table->index(['status', 'received_at'], 'idx_provider_webhooks_status_received');
            }
        });

        Schema::table('provider_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('provider_logs', 'operation')) {
                $table->string('operation', 50)->nullable()->after('payment_id');
                $table->index(['provider_id', 'operation'], 'idx_provider_logs_provider_operation');
            }
        });
    }

    public function down(): void
    {
        Schema::table('provider_logs', function (Blueprint $table): void {
            if (Schema::hasColumn('provider_logs', 'operation')) {
                $table->dropIndex('idx_provider_logs_provider_operation');
                $table->dropColumn('operation');
            }
        });

        Schema::table('provider_webhooks', function (Blueprint $table): void {
            if (Schema::hasColumn('provider_webhooks', 'attempts')) {
                $table->dropIndex('idx_provider_webhooks_status_received');
                $table->dropColumn(['attempts', 'error_message']);
            }
        });

        Schema::table('merchant_webhook_deliveries', function (Blueprint $table): void {
            if (Schema::hasColumn('merchant_webhook_deliveries', 'uuid')) {
                $table->dropUnique('uk_merchant_webhook_deliveries_uuid');
                $table->dropIndex('idx_merchant_deliveries_company_created');
                $table->dropColumn('uuid');
            }
        });
    }
};
