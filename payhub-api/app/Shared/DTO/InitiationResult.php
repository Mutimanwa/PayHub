<?php

declare(strict_types=1);

namespace App\Shared\DTO;

use InvalidArgumentException;

/**
 * Résultat normalisé de l'initiation d'un paiement auprès d'un PSP.
 */
final readonly class InitiationResult
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    /**
     * @param  array<string, mixed>  $providerData  Données techniques PSP à conserver hors exposition publique.
     */
    public function __construct(
        public string $providerTransactionId,
        public string $status = self::STATUS_PENDING,
        public ?string $paymentUrl = null,
        public ?string $ussdCode = null,
        public ?string $clientSecret = null,
        public ?string $instructions = null,
        public ?string $failureReason = null,
        public array $providerData = [],
    ) {
        if (! in_array($this->status, self::allowedStatuses(), true)) {
            throw new InvalidArgumentException("Statut d'initiation PSP invalide : {$this->status}");
        }
    }

    /**
     * @return list<string>
     */
    public static function allowedStatuses(): array
    {
        return [self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_SUCCEEDED, self::STATUS_FAILED];
    }

    /**
     * Action à exposer au client API (redirection hébergée, code USSD ou client_secret).
     *
     * @return array{type: string, payment_url: string|null, ussd_code: string|null, client_secret: string|null, instructions: string|null}|null
     */
    public function action(): ?array
    {
        if ($this->paymentUrl === null && $this->ussdCode === null && $this->clientSecret === null && $this->instructions === null) {
            return null;
        }

        $type = match (true) {
            $this->paymentUrl !== null => 'redirect',
            $this->ussdCode !== null => 'ussd',
            $this->clientSecret !== null => 'client_secret',
            default => 'instructions',
        };

        return [
            'type' => $type,
            'payment_url' => $this->paymentUrl,
            'ussd_code' => $this->ussdCode,
            'client_secret' => $this->clientSecret,
            'instructions' => $this->instructions,
        ];
    }
}
