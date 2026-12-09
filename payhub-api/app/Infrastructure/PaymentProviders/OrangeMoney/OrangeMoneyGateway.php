<?php

declare(strict_types=1);

namespace App\Infrastructure\PaymentProviders\OrangeMoney;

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
 * Emplacement du connecteur Orange Money Web Payment (API partenaire).
 *
 * L'accès sandbox/production Orange Money exige un contrat marchand (`merchant_key`,
 * credentials OAuth2 et spécifications de signature callback propres au pays).
 * Tant que ces accès ne sont pas fournis, toute tentative est refusée explicitement
 * (503) — jamais de faux succès.
 */
class OrangeMoneyGateway extends AbstractGateway
{
    private const NOT_PROVISIONED = 'Orange Money nécessite des identifiants partenaires sandbox/production (contrat marchand) avant activation.';

    public function slug(): string
    {
        return 'orange-money';
    }

    public function initiate(Payment $payment, CompanyProvider $config): InitiationResult
    {
        $this->assertOutsideTransaction();

        throw new PaymentProviderException(self::NOT_PROVISIONED, $this->slug(), 503);
    }

    public function parseAndVerifyWebhook(Request $request): WebhookEventData
    {
        throw new PaymentProviderException(self::NOT_PROVISIONED, $this->slug(), 503);
    }

    public function fetchStatus(Payment $payment, CompanyProvider $config): ProviderStatusResult
    {
        $this->assertOutsideTransaction();

        throw new PaymentProviderException(self::NOT_PROVISIONED, $this->slug(), 503, true);
    }

    public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult
    {
        $this->assertOutsideTransaction();

        throw new PaymentProviderException(self::NOT_PROVISIONED, $this->slug(), 503);
    }

    public function healthCheck(CompanyProvider $config): bool
    {
        return false;
    }
}
