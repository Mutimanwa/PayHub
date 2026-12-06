<?php

/**
 * Modèle représentant une écriture comptable (Ledger)
 * Enregistrement comptable de toutes les opérations financières
 */

namespace App\Domain\Ledger\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'wallet_id',
        'type',
        'amount',
        'description',
        'status',
        'reference',
        'metadata',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'decimal:4',
        'metadata' => 'array',
    ];

    /**
     * Relation : L'écriture appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : L'écriture peut être liée à un portefeuille
     *
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * Vérifie si l'écriture est validée
     */
    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    /**
     * Valide l'écriture
     */
    public function post(): void
    {
        $this->update(['status' => 'posted']);
    }

    /**
     * Annule l'écriture
     */
    public function void(): void
    {
        $this->update(['status' => 'voided']);
    }

    /**
     * Scope : Filtrer les écritures postées
     */
    public function scopePosted($query)
    {
        return $query->where('status', 'posted');
    }

    /**
     * Scope : Filtrer par type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }
}
