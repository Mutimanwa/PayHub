<?php

declare(strict_types=1);

/**
 * Modèle représentant un mouvement de portefeuille (montants signés en unités mineures).
 * UNIQUE(source_type, source_id, type) garantit qu'une même source métier ne peut
 * produire qu'un seul mouvement d'un type donné (idempotence bas niveau).
 */

namespace App\Domain\Wallet\Models;

use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Support\Money;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property int $company_id
 * @property int $wallet_id
 * @property int|null $payment_id
 * @property WalletTransactionType|null $type
 * @property string|null $source_type
 * @property string|null $source_id
 * @property string $currency
 * @property int $amount
 * @property int $balance_before
 * @property int $balance_after
 */
class WalletTransaction extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'uuid',
        'company_id',
        'wallet_id',
        'payment_id',
        'type',
        'source_type',
        'source_id',
        'currency',
        'amount',
        'balance_before',
        'balance_after',
        'frozen_before',
        'frozen_after',
        'description',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'type' => WalletTransactionType::class,
        'amount' => 'integer',
        'balance_before' => 'integer',
        'balance_after' => 'integer',
        'frozen_before' => 'integer',
        'frozen_after' => 'integer',
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (WalletTransaction $transaction): void {
            $transaction->uuid ??= (string) Str::uuid();

            if ($transaction->wallet_id !== null) {
                /** @var Wallet|null $wallet */
                $wallet = $transaction->relationLoaded('wallet')
                    ? $transaction->getRelation('wallet')
                    : Wallet::withoutTenancy()->find($transaction->wallet_id);

                if ($wallet !== null) {
                    $transaction->company_id ??= (int) $wallet->company_id;
                    $transaction->currency ??= (string) $wallet->currency;
                }
            }

            // Garantit une clé d'unicité non nulle même hors source métier explicite
            // (en MySQL/SQLite, un UNIQUE avec NULL laisserait passer des doublons).
            if ($transaction->source_type === null || $transaction->source_id === null) {
                if ($transaction->payment_id !== null) {
                    $transaction->source_type = 'payment';
                    $transaction->source_id = (string) $transaction->payment_id;
                } else {
                    $transaction->source_type = 'manual';
                    $transaction->source_id = (string) $transaction->uuid;
                }
            }
        });
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type?->label() ?? (string) $this->getRawOriginal('type');
    }

    public function isCredit(): bool
    {
        return (int) $this->amount > 0;
    }

    public function isDebit(): bool
    {
        return (int) $this->amount < 0;
    }

    public function getAbsoluteAmountAttribute(): int
    {
        return (int) abs((int) $this->amount);
    }

    public function amountMoney(): Money
    {
        return Money::ofMinor((int) $this->amount, (string) $this->currency);
    }

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeCredits($query)
    {
        return $query->where('amount', '>', 0);
    }

    public function scopeDebits($query)
    {
        return $query->where('amount', '<', 0);
    }

    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }
}
