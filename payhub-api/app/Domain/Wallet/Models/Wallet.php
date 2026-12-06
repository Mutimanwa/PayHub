<?php

/**
 * Modèle représentant un portefeuille (wallet)
 * Stocke le solde d'une entreprise dans une devise donnée
 */

namespace App\Domain\Wallet\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\WalletStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use BelongsToCompany, HasFactory;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'currency',
        'balance',
        'ledger_balance',
        'frozen_amount',
        'last_transaction_at',
        'status',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'balance' => 'decimal:4',
        'ledger_balance' => 'decimal:4',
        'frozen_amount' => 'decimal:4',
        'last_transaction_at' => 'datetime',
        'status' => WalletStatus::class,
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'ledger_balance',
    ];

    /**
     * Relation : Le portefeuille appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Le portefeuille a plusieurs transactions
     *
     * @return HasMany<WalletTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si le portefeuille est actif
     */
    public function isActive(): bool
    {
        return $this->status?->canTransact() ?? false;
    }

    /**
     * Vérifie si le portefeuille a un solde suffisant
     */
    public function hasSufficientBalance(float $amount): bool
    {
        return $this->getAvailableBalance() >= $amount;
    }

    /**
     * Calcule le solde disponible (balance - frozen_amount)
     */
    public function getAvailableBalance(): float
    {
        return $this->balance - $this->frozen_amount;
    }

    /**
     * Crédite le portefeuille
     */
    public function credit(float $amount, ?string $description = null): WalletTransaction
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant doit être positif.');
        }

        $balanceBefore = $this->balance;
        $newBalance = $balanceBefore + $amount;

        // Mettre à jour le solde
        $this->balance = $newBalance;
        $this->last_transaction_at = now();
        $this->save();

        // Créer la transaction
        return $this->transactions()->create([
            'type' => 'credit',
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $newBalance,
            'description' => $description,
        ]);
    }

    /**
     * Débite le portefeuille
     */
    public function debit(float $amount, ?string $description = null): WalletTransaction
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant doit être positif.');
        }

        if (! $this->hasSufficientBalance($amount)) {
            throw new \InvalidArgumentException('Solde insuffisant.');
        }

        $balanceBefore = $this->balance;
        $newBalance = $balanceBefore - $amount;

        // Mettre à jour le solde
        $this->balance = $newBalance;
        $this->last_transaction_at = now();
        $this->save();

        // Créer la transaction
        return $this->transactions()->create([
            'type' => 'debit',
            'amount' => -$amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $newBalance,
            'description' => $description,
        ]);
    }

    /**
     * Gèle un montant sur le portefeuille
     */
    public function freeze(float $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant doit être positif.');
        }

        if ($this->getAvailableBalance() < $amount) {
            throw new \InvalidArgumentException('Solde disponible insuffisant pour geler ce montant.');
        }

        $this->frozen_amount += $amount;
        $this->save();
    }

    /**
     * Dégèle un montant sur le portefeuille
     */
    public function unfreeze(float $amount): void
    {
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Le montant doit être positif.');
        }

        if ($this->frozen_amount < $amount) {
            throw new \InvalidArgumentException('Montant gelé insuffisant.');
        }

        $this->frozen_amount -= $amount;
        $this->save();
    }

    /**
     * Scope : Filtrer les portefeuilles actifs
     */
    public function scopeActive($query)
    {
        return $query->where('status', WalletStatus::ACTIVE->value);
    }

    /**
     * Scope : Filtrer par devise
     */
    public function scopeByCurrency($query, string $currency)
    {
        return $query->where('currency', strtoupper($currency));
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Résout la factory associée (modèles hors App\Models).
     */
    protected static function newFactory(): WalletFactory
    {
        return WalletFactory::new();
    }
}
