<?php

/**
 * Resource pour les articles d'un paiement
 */

namespace App\Application\Http\Resources;

use App\Domain\Payment\Models\PaymentItem;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentItem
 */
class PaymentItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'quantity' => $this->quantity,
            'unit_price' => (int) $this->unit_price,
            'total_price' => (int) $this->total_price,
            'currency' => $this->whenLoaded('payment', fn () => $this->payment->currency),
            'unit_price_formatted' => $this->whenLoaded('payment', fn () => Money::ofMinor((int) $this->unit_price, (string) $this->payment->currency)->format()),
            'total_price_formatted' => $this->whenLoaded('payment', fn () => Money::ofMinor((int) $this->total_price, (string) $this->payment->currency)->format()),
        ];
    }
}
