<?php

declare(strict_types=1);

namespace App\Shared\DTO;

use InvalidArgumentException;

/**
 * État d'un paiement consulté auprès du PSP (réconciliation / polling).
 */
final readonly class ProviderStatusResult
{
    /**
     * @param  array<string, mixed>  $providerData
     */
    public function __construct(
        public string $status,
        public ?string $providerTransactionId = null,
        public ?int $amount = null,
        public ?int $amountRefunded = null,
        public ?string $currency = null,
        public ?string $failureReason = null,
        public array $providerData = [],
    ) {
        if (! in_array($this->status, ['pending', 'processing', 'succeeded', 'failed', 'expired', 'cancelled'], true)) {
            throw new InvalidArgumentException("Statut PSP invalide : {$this->status}");
        }
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['succeeded', 'failed', 'expired', 'cancelled'], true);
    }
}
