<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Refund\Models\Refund;
use App\Shared\DTO\InitiationResult;
use App\Shared\DTO\ProviderStatusResult;
use App\Shared\DTO\RefundResult;
use App\Shared\DTO\WebhookEventData;
use Illuminate\Http\Request;

/**
 * Stratégie d'intégration d'un fournisseur de paiement (PSP).
 *
 * Règles transverses :
 *  - Aucun appel réseau ne doit être exécuté tant qu'une transaction SQL est ouverte ;
 *  - Timeouts imposés : connectTimeout(5) et timeout(config('payhub.providers.timeout', 15)) ;
 *  - Les secrets ne doivent jamais apparaître dans les journaux (`provider_logs`, exceptions).
 */
interface PaymentGatewayInterface
{
    public function slug(): string;

    /**
     * @throws PaymentProviderException
     */
    public function initiate(Payment $payment, CompanyProvider $config): InitiationResult;

    /**
     * @throws InvalidWebhookSignatureException
     */
    public function parseAndVerifyWebhook(Request $request): WebhookEventData;

    /**
     * @throws PaymentProviderException
     */
    public function fetchStatus(Payment $payment, CompanyProvider $config): ProviderStatusResult;

    /**
     * @throws PaymentProviderException
     */
    public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult;

    public function healthCheck(CompanyProvider $config): bool;
}
