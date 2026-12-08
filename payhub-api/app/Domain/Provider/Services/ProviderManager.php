<?php

declare(strict_types=1);

namespace App\Domain\Provider\Services;

use App\Core\Contracts\PaymentGatewayInterface;
use App\Core\Exceptions\UnsupportedGatewayException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Shared\Database\Transactions;
use Illuminate\Validation\ValidationException;

/**
 * Factory / registre des drivers PSP (M3).
 *
 * Résout le driver depuis `Provider::slug` (ou `Provider::config_schema['driver']`)
 * et récupère la configuration marchand (`CompanyProvider` + `ProviderCredential` déchiffrés).
 */
class ProviderManager
{
    /** @var array<string, PaymentGatewayInterface> */
    private array $resolved = [];

    /**
     * @param  array<class-string<PaymentGatewayInterface>>  $drivers
     */
    public function __construct(
        private readonly array $drivers = [],
    ) {}

    /**
     * Enregistre ou remplace dynamiquement un driver (tests, extensions partenaires).
     */
    public function register(string $slug, PaymentGatewayInterface $driver): void
    {
        $this->resolved[$slug] = $driver;
    }

    public function hasDriver(Provider|string $provider): bool
    {
        try {
            $this->forProvider($provider);

            return true;
        } catch (UnsupportedGatewayException) {
            return false;
        }
    }

    public function forProvider(Provider|string $provider): PaymentGatewayInterface
    {
        if (is_string($provider)) {
            return $this->resolveBySlug($provider, null);
        }

        $slug = (string) $provider->slug;
        $custom = $provider->config_schema['driver'] ?? null;

        return $this->resolveBySlug($slug, is_string($custom) ? $custom : null);
    }

    public function forPayment(Payment $payment): PaymentGatewayInterface
    {
        if ($payment->provider_id === null) {
            throw ValidationException::withMessages([
                'provider_id' => ['Ce paiement n\'est rattaché à aucun fournisseur.'],
            ]);
        }

        $provider = $payment->relationLoaded('provider') && $payment->provider instanceof Provider
            ? $payment->provider
            : Provider::findOrFail((int) $payment->provider_id);

        return $this->forProvider($provider);
    }

    /**
     * Résout la configuration active du marchand pour le PSP du paiement.
     */
    public function configForPayment(Payment $payment): CompanyProvider
    {
        if ($payment->provider_id === null) {
            throw ValidationException::withMessages([
                'provider_id' => ['Ce paiement n\'est rattaché à aucun fournisseur.'],
            ]);
        }

        /** @var CompanyProvider|null $config */
        $config = CompanyProvider::withoutTenancy()
            ->with('provider')
            ->where('company_id', (int) $payment->company_id)
            ->where('provider_id', (int) $payment->provider_id)
            ->orderByRaw('CASE WHEN mode = ? THEN 0 ELSE 1 END', [$payment->environment->value])
            ->first();

        if ($config === null || ! $config->isActive()) {
            throw ValidationException::withMessages([
                'provider_id' => ['La configuration du fournisseur est inactive ou introuvable pour cette entreprise.'],
            ]);
        }

        return $config;
    }

    /**
     * @return array{0: PaymentGatewayInterface, 1: CompanyProvider}
     */
    public function gatewayAndConfigForPayment(Payment $payment): array
    {
        $config = $this->configForPayment($payment);

        return [$this->forProvider($config->provider), $config];
    }

    /**
     * @return array{0: PaymentGatewayInterface, 1: CompanyProvider}
     */
    public function gatewayAndConfigForCompanyProvider(Company $company, Provider $provider, ?string $mode = null): array
    {
        $config = CompanyProvider::withoutTenancy()
            ->with('provider')
            ->where('company_id', (int) $company->id)
            ->where('provider_id', (int) $provider->id)
            ->when($mode !== null, fn ($query) => $query->where('mode', $mode))
            ->first();

        if ($config === null || ! $config->isActive()) {
            throw ValidationException::withMessages([
                'provider_id' => ['Ce fournisseur n\'est pas configuré/active pour cette entreprise.'],
            ]);
        }

        return [$this->forProvider($provider), $config];
    }

    /**
     * Garantit qu'aucune transaction SQL n'est ouverte avant d'appeler un driver externe.
     */
    public function assertOutsideTransaction(): void
    {
        Transactions::assertNoneOpen('Résolution/appel PSP');
    }

    private function resolveBySlug(string $slug, ?string $customClass): PaymentGatewayInterface
    {
        $cacheKey = $customClass !== null ? $customClass.'@'.$slug : $slug;

        if (isset($this->resolved[$cacheKey])) {
            return $this->resolved[$cacheKey];
        }

        $class = $customClass
            ?? $this->drivers[$slug]
            ?? config("payhub.providers.drivers.{$slug}");

        if (! is_string($class) || ! is_subclass_of($class, PaymentGatewayInterface::class)) {
            throw new UnsupportedGatewayException(sprintf(
                'Aucun driver de paiement implémenté pour le fournisseur « %s ».',
                $slug
            ));
        }

        /** @var PaymentGatewayInterface $gateway */
        $gateway = app($class);

        return $this->resolved[$cacheKey] = $gateway;
    }
}
