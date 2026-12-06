<?php

/**
 * Modèle représentant un article d'un paiement
 * Permet de détailler les produits/services achetés
 */

namespace App\Domain\Payment\Models;

use App\Shared\Support\Money;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentItem extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'payment_id',
        'name',
        'quantity',
        'unit_price',
        'total_price',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'integer',
        'total_price' => 'integer',
    ];

    /**
     * Relation : L'article appartient à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Calcule automatiquement le prix total avant sauvegarde
     */
    protected static function booted()
    {
        static::saving(function (PaymentItem $item): void {
            $quantity = (int) ($item->quantity ?? 1);
            $unitPrice = (int) ($item->unit_price ?? 0);
            $item->total_price = Money::minorProduct($unitPrice, $quantity);
        });
    }

    public function tenancyRelationPath(): ?string
    {
        return 'payment';
    }
}
