<?php

declare(strict_types=1);

namespace App\Infrastructure\PaymentProviders\Lumicash;

use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Refund\Models\Refund;
use App\Infrastructure\PaymentProviders\AbstractGateway;
use App\Shared\DTO\InitiationResult;
use App\Shared\DTO\ProviderStatusResult;
use App\Shared\DTO\RefundResult;
use App\Shared\DTO\WebhookEventData;
use Illuminate\Http\Request;

/**
 * Emplacement du connecteur Lumicash (Lumitel Burundi).
 *
 * L'intégration réelle exige les credentials sandbox/production et la documentation
 * callback signée fournie par Lumitel. Refus explicite tant que non provisionné.
 */
class LumicashGateway extends AbstractGateway
{
    public function slug(): string
    {
        return 'lumicash';
    }

    public function initiate(Payment $payment, CompanyProvider $config): InitiationResult
    {
        $this->assertOutsideTransaction();

        throw new PaymentProviderException(
            'Lumicash nécessite des identifiants partenaires Lumitel (sandbox/production) avant activation.',
            $this->slug(),
            503,
        );
    }

    public function parseAndVerifyWebhook(Request $request): WebhookEventData
    {
        throw new PaymentProviderException(
            'Vérification webhook Lumicash indisponible sans spécifications de signature partenaire.',
            $this->slug(),
            503,
        );
    }

    public function fetchStatus(Payment $payment, CompanyProvider $config): ProviderStatusResult
    {
        $this->assertOutsideTransaction();

        throw new PaymentProviderException('Réconciliation Lumicash non disponible sans accès partenaire.', $this->slug(), 503, true);
    }

    public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult
    {
        $this->assertOutsideTransaction();

        throw new PaymentProviderException('Remboursement Lumicash non disponible sans accès partenaire.', $this->slug(), 503);
    }

    public function healthCheck(CompanyProvider $config): bool
    {
        return false;
    }
}
