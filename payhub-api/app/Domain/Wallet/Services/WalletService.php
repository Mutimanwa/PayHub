<?php

/**
 * Service de gestion des portefeuilles
 * Gère les opérations de crédit, débit et solde
 */
namespace App\Domain\Wallet\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Repositories\WalletRepository;
use App\Domain\Wallet\Repositories\WalletTransactionRepository;
use App\Shared\Enums\WalletStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WalletService
{
    public function __construct(
        private readonly WalletRepository $walletRepository,
        private readonly WalletTransactionRepository $transactionRepository
    ) {}

    /**
     * Crée un portefeuille pour une entreprise
     */
    public function createWallet(Company $company, string $currency = 'EUR'): Wallet
    {
        // Vérifier si un portefeuille existe déjà dans cette devise
        $existing = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);
        
        if ($existing) {
            throw ValidationException::withMessages([
                'currency' => ['Un portefeuille existe déjà dans cette devise pour cette entreprise.'],
            ]);
        }

        return $this->walletRepository->create([
            'company_id' => $company->id,
            'currency' => strtoupper($currency),
            'balance' => 0,
            'ledger_balance' => 0,
            'frozen_amount' => 0,
            'status' => WalletStatus::ACTIVE->value,
        ]);
    }

    /**
     * Crédite un portefeuille
     */
    public function creditWallet(
        Company $company,
        float $amount,
        string $currency,
        ?Payment $payment = null,
        string $description = null
    ): Wallet {
        return DB::transaction(function () use ($company, $amount, $currency, $payment, $description) {
            $wallet = $this->getOrCreateWallet($company, $currency);

            if (!$wallet->isActive()) {
                throw new \InvalidArgumentException('Le portefeuille est inactif ou gelé.');
            }

            // Créditer le portefeuille
            $transaction = $wallet->credit($amount, $description);

            // Lier la transaction au paiement si fourni
            if ($payment) {
                $transaction->update(['payment_id' => $payment->id]);
            }

            // Mettre à jour le ledger
            // TODO: Créer une entrée ledger

            return $wallet;
        });
    }

    /**
     * Débite un portefeuille
     */
    public function debitWallet(
        Company $company,
        float $amount,
        string $currency,
        ?Payment $payment = null,
        string $description = null
    ): Wallet {
        return DB::transaction(function () use ($company, $amount, $currency, $payment, $description) {
            $wallet = $this->getOrCreateWallet($company, $currency);

            if (!$wallet->isActive()) {
                throw new \InvalidArgumentException('Le portefeuille est inactif ou gelé.');
            }

            // Débiter le portefeuille
            $transaction = $wallet->debit($amount, $description);

            // Lier la transaction au paiement si fourni
            if ($payment) {
                $transaction->update(['payment_id' => $payment->id]);
            }

            // Mettre à jour le ledger
            // TODO: Créer une entrée ledger

            return $wallet;
        });
    }

    /**
     * Récupère ou crée un portefeuille pour une devise donnée
     */
    public function getOrCreateWallet(Company $company, string $currency): Wallet
    {
        $wallet = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);

        if (!$wallet) {
            $wallet = $this->createWallet($company, $currency);
        }

        return $wallet;
    }

    /**
     * Récupère le solde d'une entreprise dans une devise
     */
    public function getBalance(Company $company, string $currency): array
    {
        $wallet = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);

        if (!$wallet) {
            return [
                'balance' => 0,
                'available_balance' => 0,
                'frozen_amount' => 0,
                'currency' => $currency,
                'exists' => false,
            ];
        }

        return [
            'balance' => $wallet->balance,
            'available_balance' => $wallet->getAvailableBalance(),
            'frozen_amount' => $wallet->frozen_amount,
            'currency' => $wallet->currency,
            'status' => $wallet->status_label,
            'exists' => true,
        ];
    }

    /**
     * Récupère tous les portefeuilles d'une entreprise
     */
    public function getAllBalances(Company $company): array
    {
        $wallets = $this->walletRepository->getByCompanyId($company->id);

        return $wallets->map(function ($wallet) {
            return [
                'currency' => $wallet->currency,
                'balance' => $wallet->balance,
                'available_balance' => $wallet->getAvailableBalance(),
                'frozen_amount' => $wallet->frozen_amount,
                'status' => $wallet->status_label,
            ];
        })->toArray();
    }

    /**
     * Gèle un montant sur le portefeuille
     */
    public function freezeAmount(Company $company, float $amount, string $currency): void
    {
        $wallet = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);

        if (!$wallet) {
            throw new \InvalidArgumentException('Portefeuille non trouvé pour cette devise.');
        }

        $wallet->freeze($amount);
    }

    /**
     * Dégèle un montant sur le portefeuille
     */
    public function unfreezeAmount(Company $company, float $amount, string $currency): void
    {
        $wallet = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);

        if (!$wallet) {
            throw new \InvalidArgumentException('Portefeuille non trouvé pour cette devise.');
        }

        $wallet->unfreeze($amount);
    }

    /**
     * Gèle un portefeuille
     */
    public function freezeWallet(Company $company, string $currency): void
    {
        $wallet = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);

        if (!$wallet) {
            throw new \InvalidArgumentException('Portefeuille non trouvé pour cette devise.');
        }

        $this->walletRepository->freeze($wallet);
    }

    /**
     * Dégèle un portefeuille
     */
    public function unfreezeWallet(Company $company, string $currency): void
    {
        $wallet = $this->walletRepository->findByCompanyAndCurrency($company->id, $currency);

        if (!$wallet) {
            throw new \InvalidArgumentException('Portefeuille non trouvé pour cette devise.');
        }

        $this->walletRepository->unfreeze($wallet);
    }

    /**
     * Récupère les statistiques des portefeuilles
     */
    public function getStats(Company $company): array
    {
        $wallets = $this->walletRepository->getByCompanyId($company->id);

        $totalBalance = $wallets->sum('balance');
        $totalFrozen = $wallets->sum('frozen_amount');

        return [
            'total_balance' => $totalBalance,
            'total_frozen' => $totalFrozen,
            'available_balance' => $totalBalance - $totalFrozen,
            'wallets_count' => $wallets->count(),
            'wallets' => $wallets->map(function ($wallet) {
                return [
                    'currency' => $wallet->currency,
                    'balance' => $wallet->balance,
                    'available' => $wallet->getAvailableBalance(),
                    'status' => $wallet->status_label,
                ];
            }),
        ];
    }
}