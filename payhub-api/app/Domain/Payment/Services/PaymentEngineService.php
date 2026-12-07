<?php

declare(strict_types=1);

/**
 * Service principal du moteur de paiement (M2 — montants entiers & idempotence forte).
 */

namespace App\Domain\Payment\Services;

use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Events\PaymentCreated;
use App\Domain\Payment\Events\PaymentExpired;
use App\Domain\Payment\Events\PaymentFailed;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Domain\Payment\Exceptions\PaymentAmountMismatchException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentMethod;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Services\CompanyProviderService;
use App\Domain\Provider\Services\ProviderManager;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Database\Transactions;
use App\Shared\DTO\InitiationResult;
use App\Shared\DTO\ProviderStatusResult;
use App\Shared\Enums\FeeType;
use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Exceptions\IdempotencyConflictException;
use App\Shared\Exceptions\UnbalancedLedgerException;
use App\Shared\Support\Currency;
use App\Shared\Support\IdempotencyHasher;
use App\Shared\Support\Money;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class PaymentEngineService
{
    public function __construct(
        private readonly PaymentRepository $paymentRepository,
        private readonly CompanyProviderService $companyProviderService,
        private readonly WalletService $walletService,
        private readonly FeeCalculationService $feeCalculationService,
        private readonly ProviderManager $providerManager,
    ) {}

    /**
     * API historique : retourne le paiement (créé ou existant si même empreinte d'idempotence).
     */
    public function createPayment(array $data): Payment
    {
        return $this->createPaymentResult($data)['payment'];
    }

    /**
     * Crée un paiement ou rejoue le paiement existant pour (company_id, idempotency_key).
     *
     * Stratégie anti-deadlock InnoDB :
     *  - la pré-lecture de la clé d'idempotence est faite HORS transaction (pas de gap-lock
     *    FOR UPDATE sur une clé absente qui provoquerait un deadlock entre 2 inserts concurrents) ;
     *  - UNIQUE(company_id, idempotency_key) sérialise les INSERT concurrents ;
     *  - le perdant reçoit UniqueConstraintViolationException APRÈS le commit du gagnant,
     *    annule proprement sa transaction, relit le gagnant hors transaction et compare le hash.
     *
     * @return array{payment: Payment, replayed: bool}
     */
    public function createPaymentResult(array $data): array
    {
        $company = Company::withoutTenancy()->findOrFail((int) $data['company_id']);
        $requestedEnvironment = (string) ($data['environment'] ?? PaymentEnvironment::SANDBOX->value);

        // M3 DoD : un marchand fraîchement onboardé (PENDING, KYC en cours) peut tester en
        // SANDBOX immédiatement ; la PRODUCTION exige une entreprise ACTIVE. Suspendu/inactif = bloqué partout.
        if ($company->isBlocking()
            || (! $company->canProcessPayments() && $requestedEnvironment === PaymentEnvironment::PRODUCTION->value)) {
            throw ValidationException::withMessages([
                'company_id' => [$company->isBlocking()
                    ? 'L\'entreprise ne peut pas traiter des paiements actuellement.'
                    : 'Entreprise en attente de validation : seuls les paiements sandbox sont autorisés avant activation.'],
            ]);
        }

        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        // 1. Pré-lecture hors transaction : chemin nominal d'un rejeu HTTP.
        if ($idempotencyKey !== null) {
            $existing = $this->findByCompanyAndIdempotencyKey((int) $company->id, $idempotencyKey);
            if ($existing !== null) {
                $this->assertSameIdempotentPayload($existing, $this->canonicalPayload($data, $company, $existing));

                return ['payment' => $existing, 'replayed' => true];
            }
        }

        try {
            $payment = Transactions::run(
                fn (): Payment => $this->persistNewPayment($company, $data, $idempotencyKey),
            );

            return ['payment' => $payment, 'replayed' => false];
        } catch (UniqueConstraintViolationException $e) {
            if ($idempotencyKey === null) {
                throw $e;
            }

            // 2. Course perdue : relire le paiement committé par la requête gagnante.
            $existing = $this->findByCompanyAndIdempotencyKey((int) $company->id, $idempotencyKey);
            if ($existing === null) {
                // La violation ne concernait pas la clé d'idempotence (ex. collision de référence).
                throw $e;
            }

            $this->assertSameIdempotentPayload($existing, $this->canonicalPayload($data, $company, $existing));

            return ['payment' => $existing, 'replayed' => true];
        }
    }

    private function persistNewPayment(Company $company, array $data, ?string $idempotencyKey): Payment
    {
        $amountMinor = $this->extractMinorAmount($data['amount'] ?? null);
        $currency = Currency::normalize((string) ($data['currency'] ?? $company->default_currency ?? 'EUR'));
        $environment = (string) ($data['environment'] ?? PaymentEnvironment::SANDBOX->value);
        $apiKey = app(TenantContext::class)->apiKey();

        if ($apiKey && $environment !== $apiKey->environment) {
            throw ValidationException::withMessages([
                'environment' => ['L\'environnement du paiement doit correspondre à celui de la clé API.'],
            ]);
        }

        $companyProvider = $this->resolveCompanyProvider($company, $environment, $data['provider_id'] ?? null);
        $data['provider_id'] = $companyProvider->provider_id;
        $data['currency'] = $currency;
        $data['environment'] = $environment;
        $data['amount'] = $amountMinor;

        $gross = Money::ofMinor($amountMinor, $currency);
        $paymentMethodCode = $this->resolvePaymentMethodCode($data);
        $fee = $this->feeCalculationService->calculateTransactionFee(
            $gross,
            $company,
            $companyProvider->provider,
            FeeType::TRANSACTION->value,
            $currency,
            $paymentMethodCode,
        );
        $feeMoney = Money::ofMinor($fee['total'], $currency);
        $netMoney = $gross->subtract($feeMoney);

        $requestHash = $idempotencyKey !== null
            ? IdempotencyHasher::hash($this->canonicalPayload($data, $company))
            : null;

        /** @var Payment $payment */
        $payment = $this->paymentRepository->create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'provider_id' => $data['provider_id'],
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'reference' => $this->generateReference(),
            'external_reference' => $data['external_reference'] ?? null,
            'amount' => $gross->minorAmount(),
            'fee' => $feeMoney->minorAmount(),
            'net_amount' => $netMoney->minorAmount(),
            'currency' => $currency,
            'environment' => $environment,
            'status' => PaymentStatus::CREATED->value,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => $data['customer_email'] ?? null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'idempotency_key' => $idempotencyKey,
            'idempotency_request_hash' => $requestHash,
            'metadata' => $data['metadata'] ?? null,
            'expires_at' => $data['expires_at'] ?? now()->addMinutes(30),
            'redirect_url' => $data['redirect_url'] ?? null,
            'callback_url' => $data['callback_url'] ?? null,
            'user_agent' => request()?->userAgent(),
            'ip_address' => request()?->ip(),
        ]);

        if (isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                $payment->items()->create([
                    'name' => $item['name'] ?? null,
                    'quantity' => (int) ($item['quantity'] ?? 1),
                    'unit_price' => $this->extractMinorAmount($item['unit_price'] ?? 0, allowZero: true),
                ]);
            }
        }

        if (isset($data['metadata']) && is_array($data['metadata'])) {
            foreach ($data['metadata'] as $key => $value) {
                $payment->metadataItems()->create([
                    'key' => (string) $key,
                    'value' => is_array($value) ? json_encode($value) : (string) $value,
                ]);
            }
        }

        $payment->statusHistories()->create([
            'old_status' => null,
            'new_status' => PaymentStatus::CREATED->value,
            'reason' => 'Paiement créé',
        ]);

        PaymentCreated::dispatch($payment->id, $company->id);

        return $payment;
    }

    private function resolveCompanyProvider(Company $company, string $environment, mixed $providerId): CompanyProvider
    {
        if ($providerId !== null) {
            $companyProvider = $this->companyProviderService->getCompanyProvider($company, (int) $providerId);
            if (! $companyProvider || ! $companyProvider->isActive()) {
                throw ValidationException::withMessages([
                    'provider_id' => ['Ce fournisseur n\'est pas disponible pour cette entreprise.'],
                ]);
            }

            if ($companyProvider->mode !== $environment) {
                throw ValidationException::withMessages([
                    'provider_id' => ["Ce fournisseur est configuré en mode « {$companyProvider->mode} » et ne peut pas traiter un paiement « {$environment} »."],
                ]);
            }

            return $companyProvider;
        }

        $companyProvider = $this->companyProviderService->getPreferredProvider($company, $environment);
        if (! $companyProvider) {
            throw ValidationException::withMessages([
                'provider' => ["Aucun fournisseur actif configuré en mode « {$environment} » pour cette entreprise."],
            ]);
        }

        return $companyProvider;
    }

    /**
     * Charge utile métier normalisée utilisée pour l'empreinte SHA-256.
     * En cas de rejeu sur un paiement existant, la devise / l'environnement / le PSP par défaut
     * absents de la nouvelle requête sont résolus depuis le paiement initial.
     *
     * @return array<string, mixed>
     */
    private function canonicalPayload(array $data, Company $company, ?Payment $existing = null): array
    {
        $amount = isset($data['amount']) && (is_int($data['amount']) || (is_string($data['amount']) && preg_match('/^\d+$/', $data['amount']) === 1))
            ? (int) $data['amount']
            : $data['amount'] ?? null;

        $items = null;
        if (isset($data['items']) && is_array($data['items'])) {
            $items = array_map(fn ($item): array => is_array($item) ? [
                'name' => $item['name'] ?? null,
                'quantity' => isset($item['quantity']) ? (int) $item['quantity'] : 1,
                'unit_price' => isset($item['unit_price']) && (is_int($item['unit_price']) || (is_string($item['unit_price']) && preg_match('/^\d+$/', $item['unit_price']) === 1))
                    ? (int) $item['unit_price']
                    : ($item['unit_price'] ?? null),
            ] : $item, $data['items']);
        }

        return [
            'amount' => $amount,
            'currency' => Currency::normalize((string) ($data['currency'] ?? $existing->currency ?? $company->default_currency ?? 'EUR')),
            'environment' => (string) ($data['environment'] ?? ($existing?->environment->value ?? PaymentEnvironment::SANDBOX->value)),
            'provider_id' => isset($data['provider_id']) ? (int) $data['provider_id'] : ($existing->provider_id ?? null),
            'payment_method_id' => isset($data['payment_method_id']) ? (int) $data['payment_method_id'] : null,
            'external_reference' => $data['external_reference'] ?? null,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => isset($data['customer_email']) && $data['customer_email'] !== ''
                ? strtolower(trim((string) $data['customer_email']))
                : null,
            'customer_phone' => $data['customer_phone'] ?? null,
            'redirect_url' => $data['redirect_url'] ?? null,
            'callback_url' => $data['callback_url'] ?? null,
            'items' => $items,
            'metadata' => $data['metadata'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $incomingCanonical
     */
    private function assertSameIdempotentPayload(Payment $existing, array $incomingCanonical): void
    {
        // Harmonise les valeurs résolues côté serveur (PSP par défaut) avec l'enregistrement initial.
        if (! isset($incomingCanonical['provider_id'])) {
            $incomingCanonical['provider_id'] = $existing->provider_id !== null ? (int) $existing->provider_id : null;
        }

        $incomingHash = IdempotencyHasher::hash($incomingCanonical);
        $storedHash = $existing->idempotency_request_hash;

        if ($storedHash === null || ! hash_equals((string) $storedHash, $incomingHash)) {
            throw new IdempotencyConflictException;
        }
    }

    private function findByCompanyAndIdempotencyKey(int $companyId, string $key): ?Payment
    {
        return Payment::withoutTenancy()
            ->where('company_id', $companyId)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function extractMinorAmount(mixed $raw, bool $allowZero = false): int
    {
        if (is_int($raw)) {
            $value = $raw;
        } elseif (is_string($raw) && preg_match('/^-?\d+$/', $raw) === 1) {
            $value = Money::checkedIntFromString($raw);
        } else {
            throw ValidationException::withMessages([
                'amount' => ['Le montant doit être un entier en unités mineures (flottants interdits).'],
            ]);
        }

        $min = $allowZero ? 0 : 1;
        if ($value < $min) {
            throw ValidationException::withMessages([
                'amount' => [sprintf('Le montant doit être supérieur ou égal à %d (en unités mineures).', $min)],
            ]);
        }

        return $value;
    }

    private function generateReference(): string
    {
        return 'pay_'.Str::upper(Str::random(8)).'_'.time();
    }

    /**
     * Initie le paiement auprès du driver PSP (M3) SANS jamais ouvrir de transaction SQL
     * pendant l'appel réseau.
     *
     * 1. Transition courte `created → pending` sous verrou (et refus si déjà expiré) ;
     * 2. Appel `driver->initiate()` hors transaction ;
     * 3. Persistance du `provider_transaction_id`, de l'action client (URL/USSD) et du statut.
     *
     * Idempotent côté PSP : un paiement déjà initié (`provider_transaction_id` non nul)
     * ou déjà final n'est jamais ré-initié une seconde fois.
     * Sur timeout indéterminé : passe en `processing` (réconciliation/webhook tranchera),
     * JAMAIS en `failed` (le PSP peut avoir accepté la transaction).
     */
    public function processPayment(Payment $payment): Payment
    {
        $this->providerManager->assertOutsideTransaction();

        $current = Payment::withoutTenancy()->findOrFail($payment->getKey());

        if ($current->isFinal() || $current->status === PaymentStatus::REFUND_PENDING) {
            return $current;
        }

        if ($current->provider_transaction_id !== null) {
            return $current;
        }

        if ($current->status === PaymentStatus::CREATED) {
            $current = Transactions::run(function () use ($current): Payment {
                $locked = Payment::withoutTenancy()->whereKey($current->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->provider_transaction_id !== null || $locked->status !== PaymentStatus::CREATED) {
                    return $locked;
                }

                if ($locked->expires_at && $locked->expires_at->isPast()) {
                    $locked->transitionTo(PaymentStatus::EXPIRED, 'Paiement expiré avant initiation');
                    PaymentExpired::dispatch($locked->id, $locked->company_id);

                    return $locked->refresh();
                }

                $locked->transitionTo(PaymentStatus::PENDING, 'Initiation auprès du fournisseur');

                return $locked->refresh();
            });
        }

        if ($current->provider_transaction_id !== null || $current->isFinal()) {
            return $current;
        }

        if (! in_array($current->status, [PaymentStatus::PENDING, PaymentStatus::PROCESSING, PaymentStatus::VALIDATING], true)) {
            throw new InvalidArgumentException('Le paiement ne peut pas être traité depuis son statut actuel.');
        }

        [$gateway, $config] = $this->providerManager->gatewayAndConfigForPayment($current);

        try {
            $result = $gateway->initiate($current, $config);
        } catch (PaymentProviderException $e) {
            if ($e->isIndeterminate()) {
                return $this->markAsProcessing($current, 'Réponse PSP incertaine (timeout/réseau) : en attente de réconciliation');
            }

            $this->failPayment($current, $e->getMessage());

            throw $e;
        }

        return $this->applyInitiationResult($current, $result);
    }

    /**
     * Applique le résultat d'initiation retourné par le PSP (hors appel réseau).
     */
    private function applyInitiationResult(Payment $payment, InitiationResult $result): Payment
    {
        $updated = Transactions::run(function () use ($payment, $result): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isFinal()) {
                return $locked;
            }

            $this->mergeProviderState(
                $locked,
                $result->providerData,
                $result->action(),
            );

            if ($result->status !== InitiationResult::STATUS_FAILED && $result->providerTransactionId !== '') {
                $locked->provider_transaction_id = $result->providerTransactionId;
            }

            if ($result->status === InitiationResult::STATUS_PROCESSING && $locked->status->canTransitionTo(PaymentStatus::PROCESSING)) {
                $locked->save();
                $locked->transitionTo(PaymentStatus::PROCESSING, 'Pris en charge par le fournisseur');
            } else {
                $locked->save();
            }

            return $locked->refresh();
        });

        return match ($result->status) {
            InitiationResult::STATUS_SUCCEEDED => $this->confirmPayment($updated, [
                'provider_transaction_id' => $result->providerTransactionId,
                'reason' => 'Confirmation synchrone du fournisseur',
            ]),
            InitiationResult::STATUS_FAILED => $this->failPayment(
                $updated,
                $result->failureReason ?? 'Initiation refusée par le fournisseur'
            ),
            default => $updated,
        };
    }

    /**
     * Applique un état consulté via `driver->fetchStatus()` (réconciliation planifiée).
     */
    public function applyProviderStatus(Payment $payment, ProviderStatusResult $status): Payment
    {
        $updated = Transactions::run(function () use ($payment, $status): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($status->providerData !== [] && ! $locked->isFinal()) {
                $this->mergeProviderState($locked, $status->providerData, null);
                $locked->save();
            }

            return $locked;
        });

        return match ($status->status) {
            'succeeded' => $this->confirmPayment($updated, array_filter([
                'provider_transaction_id' => $status->providerTransactionId,
                'amount' => $status->amount,
                'currency' => $status->currency,
                'reason' => 'Confirmé par réconciliation PSP (fetchStatus)',
            ], static fn (mixed $v): bool => $v !== null)),
            'failed' => $this->failPayment($updated, $status->failureReason ?? 'Échec confirmé par réconciliation PSP'),
            'expired' => $this->expirePayment($updated, 'Session expirée côté fournisseur'),
            'cancelled' => $updated->canBeCancelled()
                ? $this->cancelPayment($updated, $status->failureReason ?? 'Annulé côté fournisseur')
                : $this->failPayment($updated, $status->failureReason ?? 'Annulé côté fournisseur'),
            'processing' => $this->markAsProcessing($updated, 'En cours de traitement côté fournisseur'),
            default => $updated,
        };
    }

    public function reconcilePayment(Payment $payment): Payment
    {
        $this->providerManager->assertOutsideTransaction();

        $current = Payment::withoutTenancy()->findOrFail($payment->getKey());
        if ($current->isFinal()) {
            return $current;
        }

        [$gateway, $config] = $this->providerManager->gatewayAndConfigForPayment($current);

        // Sans identifiant distant (ex. timeout à l'initiation), seul le simulateur `fake`
        // peut déduire l'issue depuis ses options de simulation locales.
        if ($current->provider_transaction_id === null && $gateway->slug() !== 'fake') {
            return $current;
        }

        $status = $gateway->fetchStatus($current, $config);

        return $this->applyProviderStatus($current, $status);
    }

    /**
     * Enregistre des métadonnées techniques PSP issues d'un remboursement (ex. `fake_amount_refunded`).
     *
     * @param  array<string, mixed>  $providerData
     */
    public function recordRefundProviderData(Payment $payment, array $providerData): Payment
    {
        if ($providerData === []) {
            return $payment;
        }

        return Transactions::run(function () use ($payment, $providerData): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
            $this->mergeProviderState($locked, $providerData, null);
            $locked->save();

            return $locked->refresh();
        });
    }

    private function resolvePaymentMethodCode(array $data): ?string
    {
        if (isset($data['payment_method']) && is_string($data['payment_method']) && trim($data['payment_method']) !== '') {
            return strtolower(trim($data['payment_method']));
        }

        if (empty($data['payment_method_id']) || ! is_numeric($data['payment_method_id'])) {
            return null;
        }

        /** @var PaymentMethod|null $method */
        $method = PaymentMethod::withoutTenancy()->find((int) $data['payment_method_id']);
        if ($method === null) {
            return null;
        }

        return strtolower((string) ($method->type->value ?? $method->code ?? '')) ?: null;
    }

    private function markAsProcessing(Payment $payment, string $reason): Payment
    {
        return Transactions::run(function () use ($payment, $reason): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status->canTransitionTo(PaymentStatus::PROCESSING)) {
                $locked->transitionTo(PaymentStatus::PROCESSING, $reason);
            }

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $providerData
     * @param  array<string, mixed>|null  $action
     */
    private function mergeProviderState(Payment $payment, array $providerData, ?array $action): void
    {
        $metadata = is_array($payment->metadata) ? $payment->metadata : [];

        if ($providerData !== []) {
            $existingProviderData = is_array($metadata['_provider'] ?? null) ? $metadata['_provider'] : [];
            $metadata['_provider'] = array_merge($existingProviderData, $providerData);
        }

        if ($action !== null) {
            // `client_secret` (Stripe PaymentIntent) est destiné au client final via `payment_action`,
            // mais retiré de `metadata` publique par PaymentResource.
            $metadata['_gateway_action'] = $action;
        }

        $payment->metadata = $metadata;
    }

    /**
     * Confirme un paiement de manière idempotente (verrou SELECT ... FOR UPDATE).
     *
     * - Déjà SUCCESS avec le même provider_transaction_id (ou sans nouvel identifiant) :
     *   retourne le paiement SANS re-créditer le wallet ni le ledger.
     * - Déjà SUCCESS avec un provider_transaction_id différent : 409 Conflict (double capture PSP).
     * - Sinon : transition SUCCESS + crédit wallet + écriture partie double dans UNE transaction.
     */
    public function confirmPayment(Payment $payment, array $data = []): Payment
    {
        return Transactions::run(function () use ($payment, $data): Payment {
            $locked = Payment::withoutTenancy()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Anti sous-paiement / erreur de devise : un PSP qui confirme un montant différent
            // ne doit JAMAIS entraîner le crédit intégral du net attendu.
            if (isset($data['amount']) && (int) $data['amount'] !== (int) $locked->amount) {
                throw new PaymentAmountMismatchException(sprintf(
                    'Montant confirmé par le PSP (%d) différent du montant attendu (%d) pour %s.',
                    (int) $data['amount'],
                    (int) $locked->amount,
                    (string) $locked->reference
                ));
            }

            if (isset($data['currency']) && Currency::normalize((string) $data['currency']) !== Currency::normalize((string) $locked->currency)) {
                throw new PaymentAmountMismatchException(sprintf(
                    'Devise confirmée par le PSP (%s) différente de celle du paiement (%s).',
                    (string) $data['currency'],
                    (string) $locked->currency
                ));
            }

            $incomingTxnId = isset($data['provider_transaction_id']) && $data['provider_transaction_id'] !== ''
                ? (string) $data['provider_transaction_id']
                : null;

            // Alias PSP attestés (ex. Stripe Checkout Session `cs_…` ↔ PaymentIntent `pi_…`).
            $providerState = is_array($locked->metadata['_provider'] ?? null) ? $locked->metadata['_provider'] : [];
            $knownAliases = array_values(array_filter([
                $providerState['payment_intent_id'] ?? null,
                $providerState['checkout_session_id'] ?? null,
                ...(array) ($data['related_transaction_ids'] ?? []),
            ], 'is_string'));
            $isKnownAlias = $incomingTxnId !== null && in_array($incomingTxnId, $knownAliases, true);

            if (
                $incomingTxnId !== null
                && $locked->provider_transaction_id !== null
                && ! hash_equals((string) $locked->provider_transaction_id, $incomingTxnId)
                && ! $isKnownAlias
            ) {
                throw new ConflictHttpException(sprintf(
                    'Le paiement %s est rattaché à la transaction PSP « %s » (conflit avec « %s »).',
                    $locked->reference,
                    (string) $locked->provider_transaction_id,
                    $incomingTxnId
                ));
            }

            if ($isKnownAlias && $incomingTxnId !== null) {
                // Conserver l'identifiant de règlement canonique (`pi_…`) tout en gardant `cs_…` en alias.
                if ($locked->provider_transaction_id !== null && ! isset($providerState['checkout_session_id']) && str_starts_with((string) $locked->provider_transaction_id, 'cs_')) {
                    $metadata = (array) $locked->metadata;
                    $providerState['checkout_session_id'] = $locked->provider_transaction_id;
                    $metadata['_provider'] = $providerState;
                    $locked->metadata = $metadata;
                }
                $locked->provider_transaction_id = $incomingTxnId;
                $locked->save();
            }

            // Tout paiement en refund_pending / refunded est déjà passé par SUCCESS (déjà crédité).
            if (in_array($locked->status, [PaymentStatus::SUCCESS, PaymentStatus::REFUND_PENDING, PaymentStatus::REFUNDED], true)) {
                if ($incomingTxnId !== null && $locked->provider_transaction_id === null) {
                    $locked->provider_transaction_id = $incomingTxnId;
                    $locked->save();
                }

                return $locked;
            }

            if (! $locked->status->canTransitionTo(PaymentStatus::SUCCESS)) {
                throw new InvalidArgumentException('Le paiement ne peut pas être confirmé depuis son statut actuel.');
            }

            if (bccomp((string) $locked->amount, bcadd((string) $locked->net_amount, (string) $locked->fee, 0), 0) !== 0) {
                throw new UnbalancedLedgerException(sprintf(
                    'Paiement %s incohérent : amount (%d) != net_amount (%d) + fee (%d).',
                    $locked->reference,
                    (int) $locked->amount,
                    (int) $locked->net_amount,
                    (int) $locked->fee
                ));
            }

            if ($incomingTxnId !== null) {
                $locked->provider_transaction_id = $incomingTxnId;
            }

            if (isset($data['processing_time_ms'])) {
                $locked->processing_time_ms = (int) $data['processing_time_ms'];
            }

            $locked->save();
            $locked->transitionTo(PaymentStatus::SUCCESS, (string) ($data['reason'] ?? 'Paiement confirmé par le fournisseur'));

            /** @var Company $company */
            $company = Company::withoutTenancy()->findOrFail((int) $locked->company_id);

            $this->walletService->creditWallet(
                $company,
                (int) $locked->net_amount,
                (string) $locked->currency,
                $locked,
                'Paiement #'.$locked->reference,
                'payment',
                (string) $locked->id,
                WalletTransactionType::CREDIT,
            );

            PaymentSucceeded::dispatch($locked->id, $company->id);

            return $locked->refresh();
        });
    }

    public function failPayment(Payment $payment, string $reason): Payment
    {
        return Transactions::run(function () use ($payment, $reason): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::FAILED || $locked->isFinal() || $locked->status === PaymentStatus::REFUND_PENDING) {
                // Un événement d'échec tardif ne doit jamais écraser un paiement déjà réglé/final.
                return $locked;
            }

            if (! $locked->status->canTransitionTo(PaymentStatus::FAILED)) {
                throw new InvalidArgumentException('Le paiement ne peut pas être marqué comme échoué.');
            }

            $locked->transitionTo(PaymentStatus::FAILED, $reason);
            PaymentFailed::dispatch($locked->id, $locked->company_id, $reason);

            return $locked->refresh();
        });
    }

    public function expirePayment(Payment $payment, string $reason = 'Délai de paiement expiré'): Payment
    {
        return Transactions::run(function () use ($payment, $reason): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::EXPIRED || $locked->isFinal()) {
                return $locked;
            }

            if (! $locked->status->canTransitionTo(PaymentStatus::EXPIRED)) {
                return $locked;
            }

            $locked->transitionTo(PaymentStatus::EXPIRED, $reason);
            PaymentExpired::dispatch($locked->id, $locked->company_id, $reason);

            return $locked->refresh();
        });
    }

    public function cancelPayment(Payment $payment, ?string $reason = null): Payment
    {
        return Transactions::run(function () use ($payment, $reason): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::CANCELLED) {
                return $locked;
            }

            if (! $locked->canBeCancelled()) {
                throw new InvalidArgumentException('Ce paiement ne peut pas être annulé.');
            }

            $locked->transitionTo(PaymentStatus::CANCELLED, $reason ?? 'Annulé par l\'utilisateur');

            return $locked->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function getPaymentStatus(Payment $payment): array
    {
        if ($payment->isFinal()) {
            return [
                'status' => $payment->status->value,
                'label' => $payment->status_label,
                'is_final' => true,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ];
        }

        if ($payment->expires_at && $payment->expires_at->isPast()) {
            $payment = $this->expirePayment($payment, 'Délai de paiement expiré');
        }

        return [
            'status' => $payment->status->value,
            'label' => $payment->status_label,
            'is_final' => $payment->isFinal(),
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];
    }

    public function getStatsForCompany(int $companyId): array
    {
        return $this->paymentRepository->getStatsForCompany($companyId);
    }

    public function getPayment(int $id): ?Payment
    {
        return $this->paymentRepository->findById($id);
    }

    public function searchPayments(?int $companyId, array $filters, int $perPage = 15)
    {
        $query = Payment::withoutTenancy()
            ->when($companyId !== null, fn ($q) => $q->forCompany($companyId))
            ->with(['provider', 'paymentMethod']);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        foreach (['reference', 'external_reference', 'customer_email', 'customer_name'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, 'LIKE', '%'.$filters[$field].'%');
            }
        }

        if (isset($filters['amount_min'])) {
            $query->where('amount', '>=', (int) $filters['amount_min']);
        }

        if (isset($filters['amount_max'])) {
            $query->where('amount', '<=', (int) $filters['amount_max']);
        }

        if (isset($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['provider_id'])) {
            $query->where('provider_id', $filters['provider_id']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }
}
