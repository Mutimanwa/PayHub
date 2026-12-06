<?php

declare(strict_types=1);

/**
 * Service de gestion des retraits (M2 — gel, capture atomique, dégel sans faux solde).
 */

namespace App\Domain\Payout\Services;

use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payout\Models\Payout;
use App\Domain\Payout\Repositories\PayoutRepository;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\PayoutStatus;
use App\Shared\Enums\WalletTransactionType;
use App\Shared\Exceptions\InsufficientFundsException;
use App\Shared\Support\Currency;
use App\Shared\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class PayoutService
{
    public function __construct(
        private readonly PayoutRepository $payoutRepository,
        private readonly WalletService $walletService,
        private readonly LedgerService $ledgerService
    ) {}

    /**
     * Crée un retrait et gèle les fonds correspondants sous verrou du portefeuille.
     * Le solde total (balance) n'est PAS débité à ce stade : seul frozen_amount augmente.
     */
    public function createPayout(Company $company, array $data): Payout
    {
        return DB::transaction(function () use ($company, $data): Payout {
            $currency = Currency::normalize((string) ($data['currency'] ?? $company->default_currency ?? 'EUR'));
            $amountMinor = $this->extractMinor($data['amount'] ?? null);
            $reference = $this->generateReference();

            $providerId = isset($data['provider_id'])
                ? (int) $data['provider_id']
                : CompanyProvider::where('company_id', (int) $company->id)
                    ->where('status', 'active')
                    ->orderByDesc('is_default')
                    ->orderBy('priority')
                    ->value('provider_id');

            /** @var Payout $payout */
            $payout = $this->payoutRepository->create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'provider_id' => $providerId !== null ? (int) $providerId : null,
                'amount' => $amountMinor,
                'currency' => $currency,
                'payout_method' => $data['payout_method'],
                'destination_details' => $data['destination_details'],
                'status' => PayoutStatus::PENDING->value,
                'reference' => $reference,
                'provider_payout_id' => $data['provider_payout_id'] ?? null,
            ]);

            try {
                $this->walletService->freezeAmount(
                    $company,
                    $amountMinor,
                    $currency,
                    'payout',
                    (string) $payout->id,
                    'Gel pour retrait #'.$reference,
                );
            } catch (InsufficientFundsException $e) {
                throw ValidationException::withMessages([
                    'amount' => ['Solde insuffisant pour effectuer ce retrait.'],
                ]);
            }

            return $payout;
        }, 5);
    }

    private function generateReference(): string
    {
        return 'payout_'.Str::upper(Str::random(8)).'_'.time();
    }

    public function processPayout(Payout $payout): Payout
    {
        return DB::transaction(function () use ($payout): Payout {
            $locked = Payout::withoutTenancy()->whereKey($payout->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->canBeCancelled()) {
                throw new InvalidArgumentException('Ce retrait ne peut pas être traité.');
            }

            $locked->markAsProcessing();
            $this->postDisbursement($locked);

            return $locked->refresh();
        }, 5);
    }

    /**
     * Complète un retrait : capture atomique des fonds gelés (balance -= amount ET frozen_amount -= amount).
     * Corrige l'ancien double débit / refus lié à unfreeze() suivi de debit() sur le solde disponible.
     */
    public function completePayout(Payout $payout, ?string $providerPayoutId = null): Payout
    {
        return DB::transaction(function () use ($payout, $providerPayoutId): Payout {
            $locked = Payout::withoutTenancy()
                ->whereKey($payout->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PayoutStatus::COMPLETED) {
                return $locked;
            }

            if ($locked->status->isFinal()) {
                throw new InvalidArgumentException('Ce retrait est déjà terminé.');
            }

            $company = Company::withoutTenancy()->findOrFail((int) $locked->company_id);

            // Garantit la sortie de trésorerie PSP même si completePayout est appelé sans processPayout préalable.
            $this->postDisbursement($locked);

            $this->walletService->captureFrozenAmount(
                $company,
                (int) $locked->amount,
                (string) $locked->currency,
                'payout',
                (string) $locked->id,
                'Retrait exécuté #'.$locked->reference,
                WalletTransactionType::PAYOUT,
            );

            $locked->markAsCompleted($providerPayoutId);

            return $locked->refresh();
        }, 5);
    }

    /**
     * Échec d'un retrait : dégel des fonds, solde total inchangé (balance_before === balance_after).
     */
    public function failPayout(Payout $payout, string $reason): Payout
    {
        return DB::transaction(function () use ($payout, $reason): Payout {
            $locked = Payout::withoutTenancy()
                ->whereKey($payout->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PayoutStatus::FAILED) {
                return $locked;
            }

            if ($locked->status->isFinal()) {
                throw new InvalidArgumentException('Ce retrait est déjà terminé.');
            }

            $company = Company::withoutTenancy()->findOrFail((int) $locked->company_id);

            $this->reverseDisbursementIfPosted($locked);

            $this->walletService->unfreezeAmount(
                $company,
                (int) $locked->amount,
                (string) $locked->currency,
                'payout',
                (string) $locked->id,
                'Dégel suite à échec de retrait #'.$locked->reference,
            );

            $locked->markAsFailed($reason);

            return $locked->refresh();
        }, 5);
    }

    /**
     * Annulation d'un retrait : dégel des fonds, solde total inchangé.
     */
    public function cancelPayout(Payout $payout): Payout
    {
        return DB::transaction(function () use ($payout): Payout {
            $locked = Payout::withoutTenancy()
                ->whereKey($payout->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PayoutStatus::CANCELLED) {
                return $locked;
            }

            if ($locked->status->isFinal()) {
                throw new InvalidArgumentException('Ce retrait est déjà terminé et ne peut pas être annulé.');
            }

            $company = Company::withoutTenancy()->findOrFail((int) $locked->company_id);

            $this->reverseDisbursementIfPosted($locked);
            $locked->cancel();

            $this->walletService->unfreezeAmount(
                $company,
                (int) $locked->amount,
                (string) $locked->currency,
                'payout',
                (string) $locked->id,
                'Dégel suite à annulation de retrait #'.$locked->reference,
            );

            return $locked->refresh();
        }, 5);
    }

    /**
     * Sortie de trésorerie PSP vers le compte de transit des retraits :
     * Débit payout_settlement (actif) / Crédit psp_clearing:{provider_id} (actif).
     */
    private function postDisbursement(Payout $payout): void
    {
        $clearingCode = LedgerService::pspClearingCode($payout->provider_id !== null ? (int) $payout->provider_id : null);
        $clearingBalance = $this->ledgerService->getAccountBalanceMinor((int) $payout->company_id, $clearingCode, (string) $payout->currency);

        $disbursementUuid = LedgerService::deterministicUuid('payout:'.$payout->id.':disbursement');
        $alreadyPosted = LedgerEntry::withoutTenancy()->where('transaction_uuid', $disbursementUuid)->exists();

        if (! $alreadyPosted && $clearingBalance < (int) $payout->amount) {
            throw new InsufficientFundsException(
                $clearingBalance,
                (int) $payout->amount,
                (string) $payout->currency,
                'Trésorerie PSP insuffisante pour décaisser ce retrait.'
            );
        }

        $this->ledgerService->postTransaction((int) $payout->company_id, (string) $payout->currency, [
            ['account' => LedgerService::PAYOUT_SETTLEMENT, 'debit' => (int) $payout->amount],
            ['account' => $clearingCode, 'credit' => (int) $payout->amount],
        ], [
            'transaction_uuid' => $disbursementUuid,
            'type' => 'payout_disbursement',
            'description' => 'Décaissement PSP retrait #'.$payout->reference,
            'reference' => $payout->reference,
            'source_type' => 'payout',
            'source_id' => (string) $payout->id,
        ]);
    }

    /**
     * Retour des fonds du transit vers la trésorerie PSP lorsqu'un décaissement avait été posté.
     */
    private function reverseDisbursementIfPosted(Payout $payout): void
    {
        $disbursementUuid = LedgerService::deterministicUuid('payout:'.$payout->id.':disbursement');
        if (! LedgerEntry::withoutTenancy()->where('transaction_uuid', $disbursementUuid)->exists()) {
            return;
        }

        $clearingCode = LedgerService::pspClearingCode($payout->provider_id !== null ? (int) $payout->provider_id : null);

        $this->ledgerService->postTransaction((int) $payout->company_id, (string) $payout->currency, [
            ['account' => $clearingCode, 'debit' => (int) $payout->amount],
            ['account' => LedgerService::PAYOUT_SETTLEMENT, 'credit' => (int) $payout->amount],
        ], [
            'transaction_uuid' => LedgerService::deterministicUuid('payout:'.$payout->id.':disbursement_reversal'),
            'type' => 'payout_disbursement_reversal',
            'description' => 'Retour de fonds retrait non abouti #'.$payout->reference,
            'reference' => $payout->reference,
            'source_type' => 'payout',
            'source_id' => (string) $payout->id,
        ]);
    }

    public function getPayoutsForCompany(int $companyId, int $perPage = 15)
    {
        return $this->payoutRepository->getByCompanyId($companyId, $perPage);
    }

    public function getStatsForCompany(int $companyId): array
    {
        return $this->payoutRepository->getStatsForCompany($companyId);
    }

    public function getMonthlyStats(int $companyId, int $months = 12): array
    {
        return $this->payoutRepository->getMonthlyStats($companyId, $months);
    }

    private function extractMinor(mixed $raw): int
    {
        if (is_int($raw)) {
            $value = $raw;
        } elseif (is_string($raw) && preg_match('/^\d+$/', $raw) === 1) {
            $value = Money::checkedIntFromString($raw);
        } else {
            throw ValidationException::withMessages([
                'amount' => ['Le montant du retrait doit être un entier en unités mineures.'],
            ]);
        }

        if ($value < 1) {
            throw ValidationException::withMessages([
                'amount' => ['Le montant du retrait doit être supérieur ou égal à 1 (en unités mineures).'],
            ]);
        }

        return $value;
    }
}
