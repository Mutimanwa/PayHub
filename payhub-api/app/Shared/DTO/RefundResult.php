<?php

declare(strict_types=1);

namespace App\Shared\DTO;

use InvalidArgumentException;

/**
 * Résultat normalisé d'une demande de remboursement auprès d'un PSP.
 */
final readonly class RefundResult
{
    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_PENDING = 'pending';

    public const STATUS_FAILED = 'failed';

    /**
     * @param  array<string, mixed>  $providerData
     */
    public function __construct(
        public string $providerRefundId,
        public string $status,
        public int $amount,
        public ?string $currency = null,
        public ?string $failureReason = null,
        public array $providerData = [],
    ) {
        if (! in_array($this->status, [self::STATUS_SUCCEEDED, self::STATUS_PENDING, self::STATUS_FAILED], true)) {
            throw new InvalidArgumentException("Statut de remboursement PSP invalide : {$this->status}");
        }
    }
}
