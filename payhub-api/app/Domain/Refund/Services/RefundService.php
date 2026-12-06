<?php

declare(strict_types=1);

/**
 * Service de gestion des remboursements (M2 — unités mineures, verrous & débit marchand).
 */

namespace App\Domain\Refund\Services;

use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Repositories\RefundRepository;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RefundService
{
    public function __construct(
        private readonly RefundRepository $refundRepository,
        private readonly WalletService $walletService
    ) {}

    /**
     * Crée une demande de remboursement sous verrou du paiement.
     * Les montants déjà remboursés (SUCCESS) ET en cours (PENDING/PROCESSING) sont déduits
     * du remboursable pour empêcher tout double remboursement concurrent.
     */
    public function createRefund(Payment $payment, array $data): Refund
    {
        return DB::transaction(function () use ($payment, $data): Refund {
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
        }, 5);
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

    public function processRefund(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund): Refund {
            $locked = Refund::withoutTenancy()->whereKey($refund->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->canBeCancelled()) {
                throw new InvalidArgumentException('Ce remboursement ne peut pas être traité.');
            }

            $locked->markAsProcessing();

            $provider = $locked->payment?->provider;
            if (! $provider || ! $provider->supports_refund) {
                $this->failRefund($locked, 'Le fournisseur ne supporte pas les remboursements.');

                return $locked->refresh();
            }

            return $locked->refresh();
        }, 5);
    }

    /**
     * Complète un remboursement client : DÉBITE le portefeuille du marchand
     * (correction M2 : l'ancienne implémentation créditait le marchand lors d'un remboursement !).
     * Idempotent : un remboursement déjà SUCCESS n'est jamais débité une seconde fois.
     */
    public function completeRefund(Refund $refund, ?string $providerRefundId = null): Refund
    {
        return DB::transaction(function () use ($refund, $providerRefundId): Refund {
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

            return $locked->refresh();
        }, 5);
    }

    public function failRefund(Refund $refund, string $reason): Refund
    {
        return DB::transaction(function () use ($refund, $reason): Refund {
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

            return $locked->refresh();
        }, 5);
    }

    public function cancelRefund(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund): Refund {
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
        }, 5);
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
