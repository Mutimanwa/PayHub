<?php

declare(strict_types=1);

/**
 * Modèle représentant un portefeuille (wallet).
 * Tous les soldes sont des entiers en unités mineures de la devise du portefeuille.
 *
 * Toute mutation financière passe obligatoirement par WalletService (verrou
 * pessimiste lockForUpdate + transaction comptable en partie double atomique).
 */

namespace App\Domain\Wallet\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\WalletStatus;
use App\Shared\Support\Money;
use App\Shared\Tenancy\BelongsToCompany;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $currency
 * @property int $balance
 * @property int $ledger_balance
 * @property int $frozen_amount
 * @property WalletStatus|null $status
 * @property Carbon|null $last_transaction_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Wallet extends Model
{
    use BelongsToCompany, HasFactory;

    protected $fillable = [
        'company_id',
        'currency',
        'balance',
        'ledger_balance',
        'frozen_amount',
        'last_transaction_at',
        'status',
    ];

    protected $casts = [
        'balance' => 'integer',
        'ledger_balance' => 'integer',
        'frozen_amount' => 'integer',
        'last_transaction_at' => 'datetime',
        'status' => WalletStatus::class,
    ];

    protected $hidden = [
        'ledger_balance',
    ];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<WalletTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? (string) $this->getRawOriginal('status');
    }

    public function isActive(): bool
    {
        return $this->status?->canTransact() ?? false;
    }

    public function hasSufficientBalance(int $amount): bool
    {
        return $this->getAvailableBalance() >= $amount;
    }

    /**
     * Solde disponible en unités mineures (balance - frozen_amount).
     */
    public function getAvailableBalance(): int
    {
        return (int) $this->balance - (int) $this->frozen_amount;
    }

    public function balanceMoney(): Money
    {
        return Money::ofMinor((int) $this->balance, (string) $this->currency);
    }

    public function availableBalanceMoney(): Money
    {
        return Money::ofMinor($this->getAvailableBalance(), (string) $this->currency);
    }

    public function frozenAmountMoney(): Money
    {
        return Money::ofMinor((int) $this->frozen_amount, (string) $this->currency);
    }

    public function scopeActive($query)
    {
        return $query->where('status', WalletStatus::ACTIVE->value);
    }

    public function scopeByCurrency($query, string $currency)
    {
        return $query->where('currency', strtoupper($currency));
    }

    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    protected static function newFactory(): WalletFactory
    {
        return WalletFactory::new();
    }
}
