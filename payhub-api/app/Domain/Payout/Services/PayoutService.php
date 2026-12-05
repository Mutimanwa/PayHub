<?php

/**
 * Service de gestion des retraits
 * Gère la création, le traitement et le suivi des retraits
 */

namespace App\Domain\Payout\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payout\Models\Payout;
use App\Domain\Payout\Repositories\PayoutRepository;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\PayoutStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PayoutService
{
    public function __construct(
        private readonly PayoutRepository $payoutRepository,
        private readonly WalletService $walletService
    ) {}

    /**
     * Crée un nouveau retrait
     */
    public function createPayout(Company $company, array $data): Payout
    {
        return DB::transaction(function () use ($company, $data) {
            // Valider le solde disponible
            $wallet = $this->walletService->getOrCreateWallet($company, $data['currency'] ?? 'EUR');

            if (! $wallet->hasSufficientBalance($data['amount'])) {
                throw ValidationException::withMessages([
                    'amount' => ['Solde insuffisant pour effectuer ce retrait.'],
                ]);
            }

            // Créer le retrait
            $payoutData = [
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? $company->default_currency ?? 'EUR',
                'payout_method' => $data['payout_method'],
                'destination_details' => $data['destination_details'],
                'status' => PayoutStatus::PENDING->value,
                'reference' => $this->generateReference(),
                'provider_payout_id' => $data['provider_payout_id'] ?? null,
            ];

            $payout = $this->payoutRepository->create($payoutData);

            // Geler le montant sur le wallet
            $wallet->freeze($data['amount']);

            // Créer la transaction de wallet
            $wallet->transactions()->create([
                'payment_id' => null,
                'type' => 'payout',
                'amount' => -$data['amount'],
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance - $data['amount'],
                'description' => 'Retrait #'.$payout->reference,
            ]);

            // TODO: Déclencher l'événement PayoutCreated

            return $payout;
        });
    }

    /**
     * Génère une référence unique pour le retrait
     */
    private function generateReference(): string
    {
        return 'payout_'.Str::upper(Str::random(8)).'_'.time();
    }

    /**
     * Traite un retrait (appel au fournisseur)
     */
    public function processPayout(Payout $payout): Payout
    {
        return DB::transaction(function () use ($payout) {
            if (! $payout->status->canBeCancelled()) {
                throw new \InvalidArgumentException('Ce retrait ne peut pas être traité.');
            }

            // Marquer comme en traitement
            $payout->markAsProcessing();

            // TODO: Appeler le fournisseur de paiement pour le retrait
            // $result = $this->providerManager->processPayout($payout);

            // TODO: Traiter le résultat
            // if ($result['success']) {
            //     $this->completePayout($payout, $result['provider_payout_id']);
            // } else {
            //     $this->failPayout($payout, $result['error']);
            // }

            return $payout;
        });
    }

    /**
     * Complète un retrait
     */
    public function completePayout(Payout $payout, ?string $providerPayoutId = null): Payout
    {
        return DB::transaction(function () use ($payout, $providerPayoutId) {
            if ($payout->status->isFinal()) {
                throw new \InvalidArgumentException('Ce retrait est déjà terminé.');
            }

            // Marquer comme terminé
            $payout->markAsCompleted($providerPayoutId);

            // Débiter définitivement le wallet
            $wallet = $this->walletService->getOrCreateWallet(
                $payout->company,
                $payout->currency
            );

            // Dégeler et débiter
            $wallet->unfreeze((float) $payout->amount);
            $wallet->debit(
                (float) $payout->amount,
                'Retrait terminé #'.$payout->reference
            );

            // TODO: Déclencher l'événement PayoutCompleted

            return $payout;
        });
    }

    /**
     * Échoue un retrait
     */
    public function failPayout(Payout $payout, string $reason): Payout
    {
        return DB::transaction(function () use ($payout, $reason) {
            if ($payout->status->isFinal()) {
                throw new \InvalidArgumentException('Ce retrait est déjà terminé.');
            }

            // Marquer comme échoué
            $payout->markAsFailed($reason);

            // Dégeler le montant sur le wallet
            $wallet = $this->walletService->getOrCreateWallet(
                $payout->company,
                $payout->currency
            );
            $wallet->unfreeze((float) $payout->amount);

            // Créer une transaction de dégel
            $wallet->transactions()->create([
                'payment_id' => null,
                'type' => 'adjustment',
                'amount' => $payout->amount,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance + $payout->amount,
                'description' => 'Dégel suite à échec de retrait #'.$payout->reference,
            ]);

            // TODO: Déclencher l'événement PayoutFailed

            return $payout;
        });
    }

    /**
     * Annule un retrait
     */
    public function cancelPayout(Payout $payout): Payout
    {
        return DB::transaction(function () use ($payout) {
            if (! $payout->canBeCancelled()) {
                throw new \InvalidArgumentException('Ce retrait ne peut pas être annulé.');
            }

            // Annuler le retrait
            $payout->cancel();

            // Dégeler le montant sur le wallet
            $wallet = $this->walletService->getOrCreateWallet(
                $payout->company,
                $payout->currency
            );
            $wallet->unfreeze((float) $payout->amount);

            // Créer une transaction d'ajustement
            $wallet->transactions()->create([
                'payment_id' => null,
                'type' => 'adjustment',
                'amount' => $payout->amount,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance + $payout->amount,
                'description' => 'Annulation de retrait #'.$payout->reference,
            ]);

            // TODO: Déclencher l'événement PayoutCancelled

            return $payout;
        });
    }

    /**
     * Récupère les retraits d'une entreprise
     */
    public function getPayoutsForCompany(int $companyId, int $perPage = 15)
    {
        return $this->payoutRepository->getByCompanyId($companyId, $perPage);
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function getStatsForCompany(int $companyId): array
    {
        return $this->payoutRepository->getStatsForCompany($companyId);
    }

    /**
     * Récupère les statistiques mensuelles
     */
    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        return $this->payoutRepository->getMonthlyStats($companyId, $months);
    }
}
