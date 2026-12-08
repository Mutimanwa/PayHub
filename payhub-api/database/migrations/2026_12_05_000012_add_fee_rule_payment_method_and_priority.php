<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M3 — Unification des règles de frais : filtrage par méthode de paiement
 * (`payment_method` = code PaymentMethod ou type ex. card / mobile_money, NULL = toutes)
 * et priorité explicite (`priority DESC`, puis `id DESC` à spécificité égale).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fee_rules', function (Blueprint $table): void {
            if (! Schema::hasColumn('fee_rules', 'payment_method')) {
                $table->string('payment_method', 50)->nullable()->after('currency');
                $table->integer('priority')->default(0)->after('max_amount');
                $table->index(['fee_type', 'currency', 'payment_method', 'is_active'], 'idx_fee_rules_method_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('fee_rules', function (Blueprint $table): void {
            if (Schema::hasColumn('fee_rules', 'payment_method')) {
                $table->dropIndex('idx_fee_rules_method_active');
                $table->dropColumn(['payment_method', 'priority']);
            }
        });
    }
};
