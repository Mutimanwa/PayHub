<?php

declare(strict_types=1);

/**
 * Service de gestion des portefeuilles (M2 — concurrence & partie double).
 *
 * Chaque opération :
 *  1. verrouille la ligne du wallet via SELECT ... FOR UPDATE (lockForUpdate) ;
 *  2. vérifie l'idempotence UNIQUE(source_type, source_id, type) avant mutation ;
 *  3. met à jour le solde + insère wallet_transactions + poste l'écriture en partie double
 *     dans la MÊME DB::transaction (rollback intégral si le ledger est déséquilibré) ;
 *  4. synchronise wallets.ledger_balance depuis l'agrégat SQL du grand livre.
 */

namespace App\Domain\Wallet\Services;

use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Domain\Wallet\Repositories\WalletRepository;
use App\Shared\Database\Transactions;
use App\Shared\Enums\WalletStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Exceptions\InsufficientFundsException;
use App\Shared\Exceptions\MoneyOverflowException;
use App\Shared\Exceptions\UnbalancedLedgerException;
use App\Shared\Support\Currency;
use App\Shared\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WalletService
{
    public function __construct(
        private readonly WalletRepository $walletRepository,
        private readonly LedgerService $ledgerService
    ) {}

    /**
     * Crée explicitement un portefeuille (échoue en 422 si la devise existe déjà).
     */
    public function createWallet(Company $company, string $currency = 'EUR'): Wallet
    {
        $currency = Currency::normalize($currency);

        $existing = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, $currency);
        if ($existing !== null) {
            throw ValidationException::withMessages([
                'currency' => ['Un portefeuille existe déjà dans cette devise pour cette entreprise.'],
            ]);
        }

        try {
            return $this->walletRepository->create([
                'company_id' => $company->id,
                'currency' => $currency,
                'balance' => 0,
                'ledger_balance' => 0,
                'frozen_amount' => 0,
                'status' => WalletStatus::ACTIVE->value,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'currency' => ['Un portefeuille existe déjà dans cette devise pour cette entreprise.'],
            ]);
        }
    }

    /**
     * Crédite le portefeuille sous verrou pessimiste + écriture comptable atomique.
     * Pour un règlement de paiement ($payment fourni), passe par LedgerService::recordPaymentSettlement.
     */
    public function creditWallet(
        Company $company,
        int|Money $amount,
        string $currency,
        ?Payment $payment = null,
        ?string $description = null,
        ?string $sourceType = null,
        string|int|null $sourceId = null,
        WalletTransactionType|string $type = WalletTransactionType::CREDIT,
    ): Wallet {
        $currency = Currency::normalize($currency);
        $amountMinor = $this->resolvePositiveMinor($amount, $currency);
        $typeValue = $this->typeValue($type);
        $sourceType ??= $payment !== null ? 'payment' : 'manual';
        $sourceId = (string) ($sourceId ?? ($payment !== null ? $payment->id : (string) Str::uuid()));

        return Transactions::run(function () use (
            $company, $currency, $amountMinor, $payment, $description, $sourceType, $sourceId, $typeValue
        ): Wallet {
            $wallet = $this->getOrCreateWalletForUpdate($company, $currency);

            if ($this->findExistingMovement($wallet, $sourceType, $sourceId, $typeValue, $amountMinor) !== null) {
                return $wallet;
            }

            $this->assertActive($wallet);

            if ($payment !== null && $sourceType === 'payment' && $typeValue === WalletTransactionType::CREDIT->value) {
                if ((int) $payment->net_amount !== $amountMinor) {
                    throw new InvalidArgumentException('Le montant crédité doit correspondre au net_amount du paiement.');
                }
            }

            $affected = Wallet::withoutTenancy()
                ->whereKey($wallet->id)
                ->where('status', WalletStatus::ACTIVE->value)
                ->where('balance', '<=', PHP_INT_MAX - $amountMinor)
                ->increment('balance', $amountMinor, ['last_transaction_at' => now()]);

            if ($affected !== 1) {
                $wallet->refresh();
                $this->assertActive($wallet);
                throw new MoneyOverflowException('Dépassement de capacité du solde du portefeuille.');
            }

            $wallet->refresh();
            $balanceAfter = (int) $wallet->balance;
            $balanceBefore = $balanceAfter - $amountMinor;

            $this->recordMovement($wallet, [
                'payment_id' => $payment?->id,
                'type' => $typeValue,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'amount' => $amountMinor,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'frozen_before' => (int) $wallet->frozen_amount,
                'frozen_after' => (int) $wallet->frozen_amount,
                'description' => $description,
            ]);

            if ($payment !== null && $sourceType === 'payment' && $typeValue === WalletTransactionType::CREDIT->value) {
                $this->ledgerService->recordPaymentSettlement($payment, $wallet);
            } else {
                $this->ledgerService->postTransaction((int) $wallet->company_id, $currency, [
                    ['account' => LedgerService::PLATFORM_SUSPENSE, 'debit' => $amountMinor],
                    ['account' => LedgerService::merchantAvailableCode((int) $wallet->id), 'credit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
                ], $this->ledgerOptions($wallet, $sourceType, $sourceId, $typeValue, $description));
            }

            return $this->syncLedgerBalance($wallet);
        });
    }

    /**
     * Débite le portefeuille sous verrou pessimiste (jamais de solde négatif ni d'entame des fonds gelés).
     *
     * @param  string|null  $counterpartAccount  Compte crédité en contrepartie (défaut : platform_suspense ;
     *                                           psp_clearing:{provider_id} pour un remboursement client).
     */
    public function debitWallet(
        Company $company,
        int|Money $amount,
        string $currency,
        ?Payment $payment = null,
        ?string $description = null,
        ?string $sourceType = null,
        string|int|null $sourceId = null,
        WalletTransactionType|string $type = WalletTransactionType::DEBIT,
        ?string $counterpartAccount = null,
    ): Wallet {
        $currency = Currency::normalize($currency);
        $amountMinor = $this->resolvePositiveMinor($amount, $currency);
        $typeValue = $this->typeValue($type);
        $sourceType ??= $payment !== null ? 'payment' : 'manual';
        $sourceId = (string) ($sourceId ?? ($payment !== null ? $payment->id : (string) Str::uuid()));

        return Transactions::run(function () use (
            $company, $currency, $amountMinor, $payment, $description, $sourceType, $sourceId, $typeValue, $counterpartAccount
        ): Wallet {
            $wallet = $this->getOrCreateWalletForUpdate($company, $currency);

            if ($this->findExistingMovement($wallet, $sourceType, $sourceId, $typeValue, -$amountMinor) !== null) {
                return $wallet;
            }

            $this->assertActive($wallet);
            $available = $wallet->getAvailableBalance();

            if ($available < $amountMinor) {
                throw new InsufficientFundsException($available, $amountMinor, $currency);
            }

            // Garde atomique SQL : empêche tout lost-update / solde négatif même sans FOR UPDATE (SQLite).
            $affected = Wallet::withoutTenancy()
                ->whereKey($wallet->id)
                ->where('status', WalletStatus::ACTIVE->value)
                ->where('balance', '>=', $amountMinor)
                ->whereRaw('(balance - frozen_amount) >= ?', [$amountMinor])
                ->decrement('balance', $amountMinor, ['last_transaction_at' => now()]);

            if ($affected !== 1) {
                $wallet->refresh();
                $this->assertActive($wallet);
                throw new InsufficientFundsException($wallet->getAvailableBalance(), $amountMinor, $currency);
            }

            $wallet->refresh();
            $balanceAfter = (int) $wallet->balance;
            $balanceBefore = $balanceAfter + $amountMinor;

            $this->recordMovement($wallet, [
                'payment_id' => $payment?->id,
                'type' => $typeValue,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'amount' => -$amountMinor,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'frozen_before' => (int) $wallet->frozen_amount,
                'frozen_after' => (int) $wallet->frozen_amount,
                'description' => $description,
            ]);

            $this->ledgerService->postTransaction((int) $wallet->company_id, $currency, [
                ['account' => LedgerService::merchantAvailableCode((int) $wallet->id), 'debit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
                ['account' => $counterpartAccount ?? LedgerService::PLATFORM_SUSPENSE, 'credit' => $amountMinor],
            ], $this->ledgerOptions($wallet, $sourceType, $sourceId, $typeValue, $description));

            return $this->syncLedgerBalance($wallet);
        });
    }

    /**
     * Gèle des fonds disponibles (frozen_amount += montant, balance inchangé, frozen_amount <= balance).
     */
    public function freezeAmount(
        Company $company,
        int|Money $amount,
        string $currency,
        ?string $sourceType = null,
        string|int|null $sourceId = null,
        ?string $description = null,
    ): Wallet {
        $currency = Currency::normalize($currency);
        $amountMinor = $this->resolvePositiveMinor($amount, $currency);
        $sourceType ??= 'manual';
        $sourceId = (string) ($sourceId ?? (string) Str::uuid());

        return Transactions::run(function () use ($company, $currency, $amountMinor, $sourceType, $sourceId, $description): Wallet {
            $wallet = $this->getOrCreateWalletForUpdate($company, $currency);

            if ($this->findExistingMovement($wallet, $sourceType, $sourceId, WalletTransactionType::FREEZE->value, 0) !== null) {
                return $wallet;
            }

            $this->assertActive($wallet);
            $available = $wallet->getAvailableBalance();

            if ($available < $amountMinor) {
                throw new InsufficientFundsException($available, $amountMinor, $currency, 'Solde disponible insuffisant pour geler ce montant.');
            }

            $affected = Wallet::withoutTenancy()
                ->whereKey($wallet->id)
                ->where('status', WalletStatus::ACTIVE->value)
                ->whereRaw('(balance - frozen_amount) >= ?', [$amountMinor])
                ->increment('frozen_amount', $amountMinor, ['last_transaction_at' => now()]);

            if ($affected !== 1) {
                $wallet->refresh();
                $this->assertActive($wallet);
                throw new InsufficientFundsException($wallet->getAvailableBalance(), $amountMinor, $currency, 'Solde disponible insuffisant pour geler ce montant.');
            }

            $wallet->refresh();
            $frozenAfter = (int) $wallet->frozen_amount;
            $frozenBefore = $frozenAfter - $amountMinor;

            $this->recordMovement($wallet, [
                'type' => WalletTransactionType::FREEZE->value,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'amount' => 0,
                'balance_before' => (int) $wallet->balance,
                'balance_after' => (int) $wallet->balance,
                'frozen_before' => $frozenBefore,
                'frozen_after' => $frozenAfter,
                'description' => $description ?? 'Gel de fonds',
                'metadata' => ['frozen_delta' => $amountMinor],
            ]);

            $this->ledgerService->postTransaction((int) $wallet->company_id, $currency, [
                ['account' => LedgerService::merchantAvailableCode((int) $wallet->id), 'debit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
                ['account' => LedgerService::merchantFrozenCode((int) $wallet->id), 'credit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
            ], $this->ledgerOptions($wallet, $sourceType, $sourceId, WalletTransactionType::FREEZE->value, $description));

            return $this->syncLedgerBalance($wallet);
        });
    }

    /**
     * Dégèle des fonds gelés sans modifier le solde total (annulation / échec de retrait).
     */
    public function unfreezeAmount(
        Company $company,
        int|Money $amount,
        string $currency,
        ?string $sourceType = null,
        string|int|null $sourceId = null,
        ?string $description = null,
    ): Wallet {
        $currency = Currency::normalize($currency);
        $amountMinor = $this->resolvePositiveMinor($amount, $currency);
        $sourceType ??= 'manual';
        $sourceId = (string) ($sourceId ?? (string) Str::uuid());

        return Transactions::run(function () use ($company, $currency, $amountMinor, $sourceType, $sourceId, $description): Wallet {
            $wallet = $this->getOrCreateWalletForUpdate($company, $currency);

            if ($this->findExistingMovement($wallet, $sourceType, $sourceId, WalletTransactionType::UNFREEZE->value, 0) !== null) {
                return $wallet;
            }

            $frozenBefore = (int) $wallet->frozen_amount;
            if ($frozenBefore < $amountMinor) {
                throw new InvalidArgumentException('Montant gelé insuffisant pour dégeler ce montant.');
            }

            $affected = Wallet::withoutTenancy()
                ->whereKey($wallet->id)
                ->where('frozen_amount', '>=', $amountMinor)
                ->decrement('frozen_amount', $amountMinor, ['last_transaction_at' => now()]);

            if ($affected !== 1) {
                $wallet->refresh();
                throw new InvalidArgumentException('Montant gelé insuffisant pour dégeler ce montant.');
            }

            $wallet->refresh();
            $frozenAfter = (int) $wallet->frozen_amount;

            $this->recordMovement($wallet, [
                'type' => WalletTransactionType::UNFREEZE->value,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'amount' => 0,
                'balance_before' => (int) $wallet->balance,
                'balance_after' => (int) $wallet->balance,
                'frozen_before' => $frozenBefore,
                'frozen_after' => $frozenAfter,
                'description' => $description ?? 'Dégel de fonds',
                'metadata' => ['frozen_delta' => -$amountMinor],
            ]);

            $this->ledgerService->postTransaction((int) $wallet->company_id, $currency, [
                ['account' => LedgerService::merchantFrozenCode((int) $wallet->id), 'debit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
                ['account' => LedgerService::merchantAvailableCode((int) $wallet->id), 'credit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
            ], $this->ledgerOptions($wallet, $sourceType, $sourceId, WalletTransactionType::UNFREEZE->value, $description));

            return $this->syncLedgerBalance($wallet);
        });
    }

    /**
     * Encaisse définitivement des fonds préalablement gelés (retrait exécuté) :
     * balance -= montant ET frozen_amount -= montant sous un unique verrou (zéro double débit).
     */
    public function captureFrozenAmount(
        Company $company,
        int|Money $amount,
        string $currency,
        string $sourceType,
        string|int $sourceId,
        ?string $description = null,
        WalletTransactionType|string $type = WalletTransactionType::PAYOUT,
        string $counterpartAccount = LedgerService::PAYOUT_SETTLEMENT,
    ): Wallet {
        $currency = Currency::normalize($currency);
        $amountMinor = $this->resolvePositiveMinor($amount, $currency);
        $typeValue = $this->typeValue($type);
        $sourceId = (string) $sourceId;

        return Transactions::run(function () use (
            $company, $currency, $amountMinor, $sourceType, $sourceId, $description, $typeValue, $counterpartAccount
        ): Wallet {
            $wallet = $this->getOrCreateWalletForUpdate($company, $currency);

            if ($this->findExistingMovement($wallet, $sourceType, $sourceId, $typeValue, -$amountMinor) !== null) {
                return $wallet;
            }

            $frozenBefore = (int) $wallet->frozen_amount;
            $balanceBefore = (int) $wallet->balance;

            if ($frozenBefore < $amountMinor) {
                throw new InvalidArgumentException('Fonds gelés insuffisants pour encaisser ce retrait.');
            }

            if ($balanceBefore < $amountMinor) {
                throw new InsufficientFundsException($balanceBefore, $amountMinor, $currency);
            }

            $affected = Wallet::withoutTenancy()
                ->whereKey($wallet->id)
                ->where('frozen_amount', '>=', $amountMinor)
                ->where('balance', '>=', $amountMinor)
                ->update([
                    'balance' => DB::raw('balance - '.$amountMinor),
                    'frozen_amount' => DB::raw('frozen_amount - '.$amountMinor),
                    'last_transaction_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($affected !== 1) {
                $wallet->refresh();
                if ((int) $wallet->frozen_amount < $amountMinor) {
                    throw new InvalidArgumentException('Fonds gelés insuffisants pour encaisser ce retrait.');
                }
                throw new InsufficientFundsException((int) $wallet->balance, $amountMinor, $currency);
            }

            $wallet->refresh();
            $balanceAfter = (int) $wallet->balance;
            $frozenAfter = (int) $wallet->frozen_amount;

            $this->recordMovement($wallet, [
                'type' => $typeValue,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'amount' => -$amountMinor,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'frozen_before' => $frozenBefore,
                'frozen_after' => $frozenAfter,
                'description' => $description ?? 'Encaissement de fonds gelés',
            ]);

            $this->ledgerService->postTransaction((int) $wallet->company_id, $currency, [
                ['account' => LedgerService::merchantFrozenCode((int) $wallet->id), 'debit' => $amountMinor, 'wallet_id' => (int) $wallet->id],
                ['account' => $counterpartAccount, 'credit' => $amountMinor],
            ], $this->ledgerOptions($wallet, $sourceType, $sourceId, $typeValue, $description));

            return $this->syncLedgerBalance($wallet);
        });
    }

    public function getOrCreateWallet(Company $company, string $currency): Wallet
    {
        $currency = Currency::normalize($currency);
        $wallet = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, $currency);

        if ($wallet !== null) {
            return $wallet;
        }

        return Transactions::run(fn (): Wallet => $this->getOrCreateWalletForUpdate($company, $currency));
    }

    /**
     * Récupère le wallet VERROUILLÉ (SELECT ... FOR UPDATE), en le créant si nécessaire.
     * Doit être appelé à l'intérieur d'une DB::transaction.
     *
     * La création est enveloppée dans un savepoint : si une transaction concurrente vient
     * de créer le même (company_id, currency), UNIQUE lève UniqueConstraintViolationException,
     * le savepoint est annulé proprement et la ligne gagnante est relue avec lockForUpdate().
     */
    public function getOrCreateWalletForUpdate(Company $company, string $currency): Wallet
    {
        $currency = Currency::normalize($currency);
        $companyId = (int) $company->id;

        $wallet = $this->walletRepository->lockByCompanyAndCurrency($companyId, $currency);
        if ($wallet !== null) {
            return $wallet;
        }

        try {
            return Transactions::run(fn (): Wallet => $this->walletRepository->create([
                'company_id' => $companyId,
                'currency' => $currency,
                'balance' => 0,
                'ledger_balance' => 0,
                'frozen_amount' => 0,
                'status' => WalletStatus::ACTIVE->value,
            ]));
        } catch (UniqueConstraintViolationException) {
            $wallet = $this->walletRepository->lockByCompanyAndCurrency($companyId, $currency);

            if ($wallet === null) {
                // La transaction concurrente a finalement annulé : nouvelle tentative par le retry externe.
                throw ValidationException::withMessages([
                    'currency' => ['Création concurrente du portefeuille interrompue, veuillez réessayer.'],
                ]);
            }

            return $wallet;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getBalance(Company $company, string $currency): array
    {
        $currency = Currency::normalize($currency);
        $wallet = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, $currency);

        if ($wallet === null) {
            return [
                'balance' => 0,
                'available_balance' => 0,
                'frozen_amount' => 0,
                'balance_formatted' => Money::zero($currency)->format(),
                'available_balance_formatted' => Money::zero($currency)->format(),
                'frozen_amount_formatted' => Money::zero($currency)->format(),
                'currency' => $currency,
                'exists' => false,
            ];
        }

        return [
            'balance' => (int) $wallet->balance,
            'available_balance' => $wallet->getAvailableBalance(),
            'frozen_amount' => (int) $wallet->frozen_amount,
            'balance_formatted' => $wallet->balanceMoney()->format(),
            'available_balance_formatted' => $wallet->availableBalanceMoney()->format(),
            'frozen_amount_formatted' => $wallet->frozenAmountMoney()->format(),
            'currency' => (string) $wallet->currency,
            'status' => $wallet->status_label,
            'exists' => true,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllBalances(Company $company): array
    {
        return $this->walletRepository->getByCompanyId((int) $company->id)
            ->map(fn (Wallet $wallet): array => [
                'currency' => (string) $wallet->currency,
                'balance' => (int) $wallet->balance,
                'available_balance' => $wallet->getAvailableBalance(),
                'frozen_amount' => (int) $wallet->frozen_amount,
                'balance_formatted' => $wallet->balanceMoney()->format(),
                'available_balance_formatted' => $wallet->availableBalanceMoney()->format(),
                'status' => $wallet->status_label,
            ])
            ->values()
            ->all();
    }

    public function freezeWallet(Company $company, string $currency): void
    {
        Transactions::run(function () use ($company, $currency): void {
            $wallet = $this->walletRepository->lockByCompanyAndCurrency((int) $company->id, Currency::normalize($currency));
            if ($wallet === null) {
                throw new InvalidArgumentException('Portefeuille non trouvé pour cette devise.');
            }

            $this->walletRepository->freeze($wallet);
        }, 3);
    }

    public function unfreezeWallet(Company $company, string $currency): void
    {
        Transactions::run(function () use ($company, $currency): void {
            $wallet = $this->walletRepository->lockByCompanyAndCurrency((int) $company->id, Currency::normalize($currency));
            if ($wallet === null) {
                throw new InvalidArgumentException('Portefeuille non trouvé pour cette devise.');
            }

            $this->walletRepository->unfreeze($wallet);
        }, 3);
    }

    /**
     * Statistiques par devise (aucune somme inter-devises).
     *
     * @return array<string, mixed>
     */
    public function getStats(Company $company): array
    {
        $wallets = $this->walletRepository->getByCompanyId((int) $company->id);
        $byCurrency = [];

        foreach ($wallets as $wallet) {
            $cur = (string) $wallet->currency;
            $byCurrency[$cur] ??= ['total_balance' => 0, 'total_frozen' => 0, 'available_balance' => 0];
            $byCurrency[$cur]['total_balance'] += (int) $wallet->balance;
            $byCurrency[$cur]['total_frozen'] += (int) $wallet->frozen_amount;
            $byCurrency[$cur]['available_balance'] += $wallet->getAvailableBalance();
        }

        $single = count($byCurrency) === 1 ? reset($byCurrency) : ['total_balance' => 0, 'total_frozen' => 0, 'available_balance' => 0];

        return [
            'total_balance' => $single['total_balance'],
            'total_frozen' => $single['total_frozen'],
            'available_balance' => $single['available_balance'],
            'by_currency' => $byCurrency,
            'wallets_count' => $wallets->count(),
            'wallets' => $wallets->map(fn (Wallet $w): array => [
                'currency' => (string) $w->currency,
                'balance' => (int) $w->balance,
                'available' => $w->getAvailableBalance(),
                'status' => $w->status_label,
            ]),
        ];
    }

    private function resolvePositiveMinor(int|Money $amount, string $currency): int
    {
        if ($amount instanceof Money) {
            $amount->assertCurrency($currency);
            $minor = $amount->minorAmount();
        } else {
            $minor = $amount;
        }

        if ($minor <= 0) {
            throw new InvalidArgumentException('Le montant doit être strictement positif (en unités mineures).');
        }

        return $minor;
    }

    private function typeValue(WalletTransactionType|string $type): string
    {
        return $type instanceof WalletTransactionType ? $type->value : $type;
    }

    private function assertActive(Wallet $wallet): void
    {
        if (! $wallet->isActive()) {
            throw new InvalidArgumentException('Le portefeuille est inactif ou gelé.');
        }
    }

    /**
     * Vérifie si le mouvement idempotent existe déjà. Si oui avec un montant différent → conflit explicite.
     */
    private function findExistingMovement(
        Wallet $wallet,
        string $sourceType,
        string $sourceId,
        string $type,
        int $expectedSignedAmount
    ): ?WalletTransaction {
        $existing = WalletTransaction::withoutTenancy()
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('type', $type)
            ->first();

        if ($existing === null) {
            return null;
        }

        if ((int) $existing->wallet_id !== (int) $wallet->id || (int) $existing->amount !== $expectedSignedAmount) {
            throw new InvalidArgumentException(sprintf(
                'Conflit d\'idempotence wallet : (%s, %s, %s) existe déjà avec un autre portefeuille ou montant.',
                $sourceType,
                $sourceId,
                $type
            ));
        }

        return $existing;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordMovement(Wallet $wallet, array $attributes): WalletTransaction
    {
        return WalletTransaction::withoutTenancy()->create($attributes + [
            'uuid' => (string) Str::uuid(),
            'company_id' => (int) $wallet->company_id,
            'wallet_id' => (int) $wallet->id,
            'currency' => (string) $wallet->currency,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{transaction_uuid: string, type: string, description: string|null, source_type: string, source_id: string}
     */
    private function ledgerOptions(
        Wallet $wallet,
        string $sourceType,
        string $sourceId,
        string $typeValue,
        ?string $description
    ): array {
        return [
            'transaction_uuid' => LedgerService::deterministicUuid($sourceType.':'.$sourceId.':'.$typeValue),
            'type' => 'wallet_'.$typeValue,
            'description' => $description,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ];
    }

    private function syncLedgerBalance(Wallet $wallet): Wallet
    {
        $ledgerBalance = $this->ledgerService->getMerchantAvailableMinor($wallet);
        if ($ledgerBalance < 0) {
            throw new UnbalancedLedgerException(
                'Le solde comptable disponible du marchand ne peut pas devenir négatif.'
            );
        }

        Wallet::withoutTenancy()
            ->whereKey($wallet->id)
            ->update(['ledger_balance' => $ledgerBalance, 'updated_at' => now()]);

        return $wallet->refresh();
    }
}
