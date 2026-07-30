<?php

/**
 * Service de gestion des remboursements
 * Gère la création, le traitement et le suivi des remboursements
 */
namespace App\Domain\Refund\Services;

use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Repositories\RefundRepository;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RefundService
{
    public function __construct(
        private readonly RefundRepository $refundRepository,
        private readonly PaymentRepository $paymentRepository,
        private readonly WalletService $walletService
    ) {}

    /**
     * Crée un nouveau remboursement
     */
    public function createRefund(Payment $payment, array $data): Refund
    {
        return DB::transaction(function () use ($payment, $data) {
            // Vérifier que le paiement peut être remboursé
            if (!$payment->canBeRefunded()) {
                throw ValidationException::withMessages([
                    'payment_id' => ['Ce paiement ne peut pas être remboursé.'],
                ]);
            }

            // Vérifier que le montant ne dépasse pas le montant du paiement
            $refundableAmount = $this->getRefundableAmount($payment);

            if ($data['amount'] > $refundableAmount) {
                throw ValidationException::withMessages([
                    'amount' => ['Le montant demandé dépasse le montant remboursable.'],
                ]);
            }

            // Créer le remboursement
            $refundData = [
                'uuid' => (string) Str::uuid(),
                'payment_id' => $payment->id,
                'reference' => $this->generateReference(),
                'amount' => $data['amount'],
                'reason' => $data['reason'] ?? null,
                'status' => RefundStatus::PENDING->value,
            ];

            $refund = $this->refundRepository->create($refundData);

            // Mettre à jour le statut du paiement
            $payment->transitionTo(
                PaymentStatus::REFUND_PENDING,
                'Remboursement en cours #' . $refund->reference
            );

            // TODO: Déclencher l'événement RefundCreated

            return $refund;
        });
    }

    /**
     * Calcule le montant remboursable d'un paiement
     */
    public function getRefundableAmount(Payment $payment): float
    {
        // Montant total déjà remboursé
        $refundedAmount = $this->refundRepository->getByPaymentId($payment->id)
            ->where('status', RefundStatus::SUCCESS->value)
            ->sum('amount');

        return $payment->amount - $refundedAmount;
    }

    /**
     * Génère une référence unique pour le remboursement
     */
    private function generateReference(): string
    {
        return 'ref_' . Str::upper(Str::random(8)) . '_' . time();
    }

    /**
     * Traite un remboursement (appel au fournisseur)
     */
    public function processRefund(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund) {
            if (!$refund->status->canBeCancelled()) {
                throw new \InvalidArgumentException('Ce remboursement ne peut pas être traité.');
            }

            // Marquer comme en traitement
            $refund->markAsProcessing();

            // Vérifier que le fournisseur supporte les remboursements
            $provider = $refund->payment->provider;

            if (!$provider || !$provider->supports_refund) {
                $this->failRefund($refund, 'Le fournisseur ne supporte pas les remboursements.');
                return $refund;
            }

            // TODO: Appeler le fournisseur pour le remboursement
            // $result = $this->providerManager->processRefund($refund);

            // TODO: Traiter le résultat
            // if ($result['success']) {
            //     $this->completeRefund($refund, $result['provider_refund_id']);
            // } else {
            //     $this->failRefund($refund, $result['error']);
            // }

            return $refund;
        });
    }

    /**
     * Complète un remboursement
     */
    public function completeRefund(Refund $refund, string $providerRefundId = null): Refund
    {
        return DB::transaction(function () use ($refund, $providerRefundId) {
            if ($refund->status->isFinal()) {
                throw new \InvalidArgumentException('Ce remboursement est déjà terminé.');
            }

            // Marquer comme réussi
            $refund->markAsSuccess($providerRefundId);

            // Créditer le wallet de l'entreprise
            $wallet = $this->walletService->getOrCreateWallet(
                $refund->payment->company,
                $refund->payment->currency
            );

            // Créditer le montant remboursé
            $this->walletService->creditWallet(
                $refund->payment->company,
                $refund->amount,
                $refund->payment->currency,
                $refund->payment,
                'Remboursement #' . $refund->reference
            );

            // Mettre à jour le statut du paiement
            $payment = $refund->payment;

            // Vérifier si le paiement est totalement remboursé
            if ($this->getRefundableAmount($payment) <= 0) {
                $payment->transitionTo(
                    PaymentStatus::REFUNDED,
                    'Paiement totalement remboursé'
                );
            } else {
                $payment->transitionTo(
                    PaymentStatus::REFUNDED,
                    'Paiement partiellement remboursé'
                );
            }

            // TODO: Déclencher l'événement RefundSucceeded

            return $refund;
        });
    }

    /**
     * Échoue un remboursement
     */
    public function failRefund(Refund $refund, string $reason): Refund
    {
        return DB::transaction(function () use ($refund, $reason) {
            if ($refund->status->isFinal()) {
                throw new \InvalidArgumentException('Ce remboursement est déjà terminé.');
            }

            // Marquer comme échoué
            $refund->markAsFailed($reason);

            // Mettre à jour le statut du paiement
            $payment = $refund->payment;
            $payment->transitionTo(
                PaymentStatus::SUCCESS,
                'Remboursement échoué: ' . $reason
            );

            // TODO: Déclencher l'événement RefundFailed

            return $refund;
        });
    }

    /**
     * Annule un remboursement
     */
    public function cancelRefund(Refund $refund): Refund
    {
        return DB::transaction(function () use ($refund) {
            if (!$refund->canBeCancelled()) {
                throw new \InvalidArgumentException('Ce remboursement ne peut pas être annulé.');
            }

            // Annuler le remboursement
            $refund->cancel();

            // Mettre à jour le statut du paiement
            $payment = $refund->payment;
            $payment->transitionTo(
                PaymentStatus::SUCCESS,
                'Remboursement annulé'
            );

            // TODO: Déclencher l'événement RefundCancelled

            return $refund;
        });
    }

    /**
     * Récupère les remboursements d'un paiement
     */
    public function getRefundsForPayment(int $paymentId): array
    {
        return $this->refundRepository->getByPaymentId($paymentId)->toArray();
    }

    /**
     * Récupère les remboursements d'une entreprise
     */
    public function getRefundsForCompany(int $companyId, int $perPage = 15)
    {
        return $this->refundRepository->getByCompanyId($companyId, $perPage);
    }

    /**
     * Récupère les statistiques de remboursement d'une entreprise
     */
    public function getStatsForCompany(int $companyId): array
    {
        return $this->refundRepository->getStatsForCompany($companyId);
    }

    /**
     * Récupère les statistiques mensuelles
     */
    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        return $this->refundRepository->getMonthlyStats($companyId, $months);
    }
}