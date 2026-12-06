<?php

declare(strict_types=1);

/**
 * Service principal du moteur de paiement (M2 — montants entiers & idempotence forte).
 */

namespace App\Domain\Payment\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Provider\Services\CompanyProviderService;
use App\Domain\Wallet\Services\WalletService;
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
use Illuminate\Support\Facades\DB;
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
        private readonly FeeCalculationService $feeCalculationService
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

        if (! $company->canProcessPayments()) {
            throw ValidationException::withMessages([
                'company_id' => ['L\'entreprise ne peut pas traiter des paiements actuellement.'],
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
            $payment = DB::transaction(
                fn (): Payment => $this->persistNewPayment($company, $data, $idempotencyKey),
                5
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
        $fee = $this->feeCalculationService->calculateFee(
            $gross,
            $company,
            $companyProvider->provider,
            $currency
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

        return $payment;
    }

    private function resolveCompanyProvider(Company $company, string $environment, mixed $providerId)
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
            'environment' => (string) ($data['environment'] ?? ($existing->environment->value ?? PaymentEnvironment::SANDBOX->value)),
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
     * Passe le paiement en traitement (sans appel réseau dans une transaction — M3).
     */
    public function processPayment(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(PaymentStatus::PROCESSING)) {
                throw new InvalidArgumentException('Le paiement ne peut pas être traité actuellement.');
            }

            $locked->transitionTo(PaymentStatus::PROCESSING, 'Traitement en cours');

            return $locked->refresh();
        }, 5);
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
        return DB::transaction(function () use ($payment, $data): Payment {
            $locked = Payment::withoutTenancy()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $incomingTxnId = isset($data['provider_transaction_id']) && $data['provider_transaction_id'] !== ''
                ? (string) $data['provider_transaction_id']
                : null;

            // Tout paiement en refund_pending / refunded est déjà passé par SUCCESS (déjà crédité).
            if (in_array($locked->status, [PaymentStatus::SUCCESS, PaymentStatus::REFUND_PENDING, PaymentStatus::REFUNDED], true)) {
                if (
                    $incomingTxnId !== null
                    && $locked->provider_transaction_id !== null
                    && ! hash_equals((string) $locked->provider_transaction_id, $incomingTxnId)
                ) {
                    throw new ConflictHttpException(sprintf(
                        'Le paiement %s est déjà confirmé avec la transaction PSP « %s » (conflit avec « %s »).',
                        $locked->reference,
                        (string) $locked->provider_transaction_id,
                        $incomingTxnId
                    ));
                }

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

            return $locked->refresh();
        }, 5);
    }

    public function failPayment(Payment $payment, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $reason): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::FAILED || $locked->isFinal() || $locked->status === PaymentStatus::REFUND_PENDING) {
                // Un événement d'échec tardif ne doit jamais écraser un paiement déjà réglé/final.
                return $locked;
            }

            if (! $locked->status->canTransitionTo(PaymentStatus::FAILED)) {
                throw new InvalidArgumentException('Le paiement ne peut pas être marqué comme échoué.');
            }

            $locked->transitionTo(PaymentStatus::FAILED, $reason);

            return $locked->refresh();
        }, 5);
    }

    public function cancelPayment(Payment $payment, ?string $reason = null): Payment
    {
        return DB::transaction(function () use ($payment, $reason): Payment {
            $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === PaymentStatus::CANCELLED) {
                return $locked;
            }

            if (! $locked->canBeCancelled()) {
                throw new InvalidArgumentException('Ce paiement ne peut pas être annulé.');
            }

            $locked->transitionTo(PaymentStatus::CANCELLED, $reason ?? 'Annulé par l\'utilisateur');

            return $locked->refresh();
        }, 5);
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
            $payment = DB::transaction(function () use ($payment): Payment {
                $locked = Payment::withoutTenancy()->whereKey($payment->getKey())->lockForUpdate()->firstOrFail();
                if (! $locked->isFinal() && $locked->expires_at && $locked->expires_at->isPast()) {
                    $locked->transitionTo(PaymentStatus::EXPIRED, 'Délai de paiement expiré');
                }

                return $locked->refresh();
            }, 3);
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
