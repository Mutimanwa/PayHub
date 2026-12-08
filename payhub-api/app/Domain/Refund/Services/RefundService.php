<?php

declare(strict_types=1);

/**
 * Service de gestion des remboursements (M2 — unités mineures, verrous & débit marchand).
 */

namespace App\Domain\Refund\Services;

use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Services\ProviderManager;
use App\Domain\Refund\Events\RefundFailed;
use App\Domain\Refund\Events\RefundSucceeded;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Repositories\RefundRepository;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Database\Transactions;
use App\Shared\DTO\RefundResult;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Exceptions\InsufficientFundsException;
use App\Shared\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RefundService
{
    public function __construct(
        private readonly RefundRepository $refundRepository,
        private readonly WalletService $walletService,
        private readonly ProviderManager $providerManager,
        private readonly PaymentEngineService $paymentEngineService,
    ) {}

    /**
     * Crée une demande de remboursement sous verrou du paiement.
     * Les montants déjà remboursés (SUCCESS) ET en cours (PENDING/PROCESSING) sont déduits
     * du remboursable pour empêcher tout double remboursement concurrent.
     */
    public function createRefund(Payment $payment, array $data): Refund
    {
        return Transactions::run(function () use ($payment, $data): Refund {
            $lockedPayment = Payment::withoutTenancy()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPayment->canBeRefunded()) {
                throw ValidationException::withMessages([
                    'payment_id' => ['Ce paiement ne peut pas être remboursé dans son état actuel.'],
                ]);
            }

            $amountMinor = $this->extractMinor($data['amount'] ?? null);
            $refundableAmount = $this->getRefundableAmount($lockedPayment, includeInFlight: true);

            if ($amountMinor > $refundableAmount) {
                throw ValidationException::withMessages([
                    'amount' => ['Le montant demandé dépasse le montant remboursable ('.$refundableAmount.' en unités mineures).'],
                ]);
            }

            /** @var Refund $refund */
            $refund = $this->refundRepository->create([
                'uuid' => (string) Str::uuid(),
                'payment_id' => $lockedPayment->id,
                'reference' => $this->generateReference(),
                'amount' => $amountMinor,
                'currency' => (string) $lockedPayment->currency,
                'reason' => $data['reason'] ?? null,
                'status' => RefundStatus::PENDING->value,
            ]);

            $lockedPayment->transitionTo(
                PaymentStatus::REFUND_PENDING,
                'Remboursement en cours #'.$refund->reference
            );

            return $refund;
        });
    }

    /**
     * Montant encore remboursable en unités mineures (agrégat SQL, jamais de float).
     */
    public function getRefundableAmount(Payment $payment, bool $includeInFlight = false): int
    {
        $statuses = $includeInFlight
            ? [RefundStatus::SUCCESS->value, RefundStatus::PENDING->value, RefundStatus::PROCESSING->value]
            : [RefundStatus::SUCCESS->value];

        $alreadyRefunded = (int) Refund::withoutTenancy()
            ->where('payment_id', (int) $payment->id)
            ->whereIn('status', $statuses)
            ->sum('amount');

        return Money::ofMinor((int) $payment->amount, (string) $payment->currency)
            ->subtract(Money::ofMinor($alreadyRefunded, (string) $payment->currency))
            ->max(Money::zero((string) $payment->currency))
            ->minorAmount();
    }

    private function generateReference(): string
    {
        return 'ref_'.Str::upper(Str::random(8)).'_'.time();
    }

    /**
     * Exécute un remboursement auprès du PSP (M3).
     *
     * Ordre strict :
     *  1. verrou court `PENDING → PROCESSING` (+ vérification `provider.supports_refund`) ;
     *  2. pré-contrôle du solde disponible marchand AVANT tout appel réseau : si insuffisant,
     *     retour en `PENDING` + `InsufficientFundsException` (422) — aucun appel PSP, aucune dette ;
     *  3. appel `driver->refund()` HORS transaction SQL ;
     *  4. `succeeded` → `completeRefund` (débit wallet + contrepassation ledger atomiques + `RefundSucceeded`),
     *     `failed` → `failRefund` (`RefundFailed`),
     *     `pending` / erreur indéterminée → reste `PROCESSING` jusqu'au webhook ou à la réconciliation.
     */
    public function processRefund(Refund $refund): Refund
    {
        $this->providerManager->assertOutsideTransaction();

        $prepared = Transactions::run(function () use ($refund): Refund {
            $locked = Refund::withoutTenancy()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === RefundStatus::SUCCESS) {
                return $locked;
            }

            if ($locked->status === RefundStatus::PROCESSING && $locked->provider_refund_id !== null) {
                return $locked; // Déjà transmis au PSP : ne jamais renvoyer un doublon non idempotent.
            }

            if ($locked->status !== RefundStatus::PENDING) {
                throw new InvalidArgumentException('Ce remboursement ne peut pas être traité depuis son statut actuel.');
            }

            $locked->markAsProcessing();

            return $locked->refresh();
        });

        if ($prepared->status === RefundStatus::SUCCESS
            || ($prepared->status === RefundStatus::PROCESSING && $prepared->provider_refund_id !== null)) {
            return $prepared;
        }

        /** @var Payment $payment */
        $payment = Payment::withoutTenancy()->with('provider')->findOrFail((int) $prepared->payment_id);
        $provider = $payment->provider;

        if ($provider === null || ! $provider->supports_refund) {
            return $this->failRefund($prepared, 'Le fournisseur ne supporte pas les remboursements.');
        }

        if ($payment->provider_transaction_id === null) {
            return $this->failRefund($prepared, 'Aucune transaction fournisseur associée à ce paiement : remboursement PSP impossible.');
        }

        // Pré-contrôle du solde disponible AVANT d'ordonner le remboursement au PSP.
        $this->assertSufficientAvailableBalance($payment, (int) $prepared->amount, $prepared);

        [$gateway, $config] = $this->providerManager->gatewayAndConfigForPayment($payment);

        try {
            $result = $gateway->refund($payment, $prepared, $config);
        } catch (PaymentProviderException $e) {
            if ($e->isIndeterminate()) {
                // Issue inconnue (timeout / 5xx) : on conserve PROCESSING pour réconciliation,
                // sans débiter le marchand ni relancer aveuglément un second remboursement.
                return $prepared->refresh();
            }

            return $this->failRefund($prepared, $e->getMessage());
        }

        if ($result->amount > 0 && $result->amount !== (int) $prepared->amount) {
            return $this->failRefund($prepared, sprintf(
                'Montant remboursé par le PSP (%d) incohérent avec la demande (%d).',
                $result->amount,
                (int) $prepared->amount,
            ));
        }

        $paymentProviderData = $result->providerData['payment_provider_data'] ?? [];
        if (is_array($paymentProviderData) && $paymentProviderData !== []) {
            $payment = $this->paymentEngineService->recordRefundProviderData($payment, $paymentProviderData);
        }

        return match ($result->status) {
            RefundResult::STATUS_SUCCEEDED => $this->completeRefund($prepared, $result->providerRefundId),
            RefundResult::STATUS_FAILED => $this->failRefund(
                $prepared,
                $result->failureReason ?? 'Remboursement refusé par le fournisseur de paiement.'
            ),
            default => $this->keepProcessing($prepared, $result->providerRefundId),
        };
    }

    /**
     * Vérifie le solde disponible sous verrou court du wallet ; en cas d'insuffisance,
     * remet le remboursement `PROCESSING → PENDING` puis lève `InsufficientFundsException` (422).
     */
    private function assertSufficientAvailableBalance(Payment $payment, int $amountMinor, Refund $refund): void
    {
        $available = Transactions::run(function () use ($payment, $amountMinor, $refund): int {
            /** @var Wallet|null $wallet */
            $wallet = Wallet::withoutTenancy()
                ->where('company_id', (int) $payment->company_id)
                ->where('currency', (string) $payment->currency)
                ->lockForUpdate()
                ->first();

            $availableMinor = $wallet !== null ? max(0, (int) $wallet->balance - (int) $wallet->frozen_amount) : 0;

            if ($availableMinor < $amountMinor) {
                Refund::withoutTenancy()
                    ->whereKey((int) $refund->id)
                    ->where('status', RefundStatus::PROCESSING->value)
                    ->whereNull('provider_refund_id')
                    ->update(['status' => RefundStatus::PENDING->value, 'updated_at' => now()]);
            }

            return $availableMinor;
        });

        if ($available < $amountMinor) {
            throw new InsufficientFundsException($available, $amountMinor, (string) $payment->currency);
        }
    }

    private function keepProcessing(Refund $refund, ?string $providerRefundId): Refund
    {
        return Transactions::run(function () use ($refund, $providerRefundId): Refund {
            $locked = Refund::withoutTenancy()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === RefundStatus::PROCESSING && $providerRefundId !== null && $providerRefundId !== '') {
                $locked->provider_refund_id = $providerRefundId;
                $locked->save();
            }

            return $locked->refresh();
        });
    }

    /**
     * Complète un remboursement client : DÉBITE le portefeuille du marchand
     * (correction M2 : l'ancienne implémentation créditait le marchand lors d'un remboursement !).
     * Idempotent : un remboursement déjà SUCCESS n'est jamais débité une seconde fois.
     */
    public function completeRefund(Refund $refund, ?string $providerRefundId = null): Refund
    {
        return Transactions::run(function () use ($refund, $providerRefundId): Refund {
            $locked = Refund::withoutTenancy()
                ->whereKey($refund->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === RefundStatus::SUCCESS) {
                return $locked;
            }

            if ($locked->status->isFinal()) {
                throw new InvalidArgumentException('Ce remboursement est déjà terminé et ne peut pas être complété.');
            }

            $payment = Payment::withoutTenancy()
                ->whereKey((int) $locked->payment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $company = $payment->company;

            $this->walletService->debitWallet(
                $company,
                (int) $locked->amount,
                (string) $payment->currency,
                $payment,
                'Remboursement #'.$locked->reference,
                'refund',
                (string) $locked->id,
                WalletTransactionType::REFUND,
                LedgerService::pspClearingCode($payment->provider_id !== null ? (int) $payment->provider_id : null),
            );

            $locked->currency ??= (string) $payment->currency;
            $locked->save();
            $locked->markAsSuccess($providerRefundId);

            $remaining = $this->getRefundableAmount($payment);
            $hasOtherInFlight = $this->hasOtherRefundsInFlight($payment, (int) $locked->id);

            if (! $hasOtherInFlight) {
                $payment->transitionTo(
                    PaymentStatus::REFUNDED,
                    $remaining <= 0 ? 'Paiement totalement remboursé' : 'Paiement partiellement remboursé'
                );
            }

            RefundSucceeded::dispatch((int) $locked->id, (int) $payment->id, (int) $payment->company_id);

            return $locked->refresh();
        });
    }

    public function failRefund(Refund $refund, string $reason): Refund
    {
        return Transactions::run(function () use ($refund, $reason): Refund {
            $locked = Refund::withoutTenancy()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status->isFinal()) {
                return $locked;
            }

            $locked->markAsFailed($reason);

            $payment = Payment::withoutTenancy()->whereKey((int) $locked->payment_id)->lockForUpdate()->firstOrFail();
            if ($payment->status === PaymentStatus::REFUND_PENDING) {
                if (! $this->hasOtherRefundsInFlight($payment, (int) $locked->id)) {
                    $payment->transitionTo(
                        $this->settledPaymentStatus($payment),
                        'Remboursement échoué: '.$reason
                    );
                }
            }

            RefundFailed::dispatch((int) $locked->id, (int) $payment->id, (int) $payment->company_id, $reason);

            return $locked->refresh();
        });
    }

    public function cancelRefund(Refund $refund): Refund
    {
        return Transactions::run(function () use ($refund): Refund {
            $locked = Refund::withoutTenancy()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status->isFinal()) {
                return $locked;
            }

            $locked->cancel();

            $payment = Payment::withoutTenancy()->whereKey((int) $locked->payment_id)->lockForUpdate()->firstOrFail();
            if ($payment->status === PaymentStatus::REFUND_PENDING && ! $this->hasOtherRefundsInFlight($payment, (int) $locked->id)) {
                $payment->transitionTo($this->settledPaymentStatus($payment), 'Remboursement annulé');
            }

            return $locked->refresh();
        });
    }

    public function getRefundsForPayment(int $paymentId): array
    {
        return $this->refundRepository->getByPaymentId($paymentId)->toArray();
    }

    public function getRefundsForCompany(int $companyId, int $perPage = 15)
    {
        return $this->refundRepository->getByCompanyId($companyId, $perPage);
    }

    public function getStatsForCompany(int $companyId): array
    {
        return $this->refundRepository->getStatsForCompany($companyId);
    }

    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        return $this->refundRepository->getMonthlyStats($companyId, $months);
    }

    private function hasOtherRefundsInFlight(Payment $payment, int $exceptRefundId): bool
    {
        return Refund::withoutTenancy()
            ->where('payment_id', (int) $payment->id)
            ->whereKeyNot($exceptRefundId)
            ->whereIn('status', [RefundStatus::PENDING->value, RefundStatus::PROCESSING->value])
            ->exists();
    }

    private function settledPaymentStatus(Payment $payment): PaymentStatus
    {
        $hasSuccessfulRefund = Refund::withoutTenancy()
            ->where('payment_id', (int) $payment->id)
            ->where('status', RefundStatus::SUCCESS->value)
            ->exists();

        return $hasSuccessfulRefund ? PaymentStatus::REFUNDED : PaymentStatus::SUCCESS;
    }

    private function extractMinor(mixed $raw): int
    {
        if (is_int($raw)) {
            $value = $raw;
        } elseif (is_string($raw) && preg_match('/^\d+$/', $raw) === 1) {
            $value = Money::checkedIntFromString($raw);
        } else {
            throw ValidationException::withMessages([
                'amount' => ['Le montant du remboursement doit être un entier en unités mineures.'],
            ]);
        }

        if ($value < 1) {
            throw ValidationException::withMessages([
                'amount' => ['Le montant du remboursement doit être supérieur ou égal à 1 (en unités mineures).'],
            ]);
        }

        return $value;
    }
}
