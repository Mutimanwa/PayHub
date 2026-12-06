<?php

declare(strict_types=1);

/**
 * Service de comptabilité en partie double (M2).
 *
 * Invariants :
 * - chaque opération (transaction_uuid) ne porte que sur UNE devise ;
 * - SUM(debit_minor) === SUM(credit_minor) par (transaction_uuid, currency), vérifié
 *   en bcmath avant insertion ET par agrégat SQL avant commit (sinon rollback complet) ;
 * - chaque transaction_uuid métier déterministe (UUIDv5) est idempotent en base via
 *   UNIQUE(transaction_uuid, account_id) ;
 * - les soldes sont calculés par agrégats SQL (jamais de chargement integral en mémoire).
 */

namespace App\Domain\Ledger\Services;

use App\Domain\Ledger\Models\LedgerAccount;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Database\Transactions;
use App\Shared\Exceptions\UnbalancedLedgerException;
use App\Shared\Support\Currency;
use App\Shared\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;

class LedgerService
{
    public const MERCHANT_AVAILABLE = 'merchant_available';

    public const MERCHANT_FROZEN = 'merchant_frozen';

    public const GATEWAY_FEES_REVENUE = 'gateway_fees_revenue';

    public const PSP_CLEARING = 'psp_clearing';

    public const PSP_RECEIVABLE = 'psp_receivable';

    public const PAYOUT_SETTLEMENT = 'payout_settlement';

    public const PLATFORM_SUSPENSE = 'platform_suspense';

    public static function merchantAvailableCode(int $walletId): string
    {
        return self::MERCHANT_AVAILABLE.':'.$walletId;
    }

    public static function merchantFrozenCode(int $walletId): string
    {
        return self::MERCHANT_FROZEN.':'.$walletId;
    }

    public static function pspClearingCode(?int $providerId): string
    {
        return self::PSP_CLEARING.':'.($providerId ?? 0);
    }

    public static function pspReceivableCode(?int $providerId): string
    {
        return self::PSP_RECEIVABLE.':'.($providerId ?? 0);
    }

    /**
     * Définition comptable d'un code de compte.
     *
     * @return array{name: string, type: string, normal_balance: string}
     */
    public static function accountDefinition(string $code): array
    {
        if (str_starts_with($code, self::MERCHANT_AVAILABLE.':')) {
            return [
                'name' => 'Disponible marchand — wallet #'.substr($code, strlen(self::MERCHANT_AVAILABLE) + 1),
                'type' => LedgerAccount::TYPE_LIABILITY,
                'normal_balance' => LedgerAccount::CREDIT,
            ];
        }

        if (str_starts_with($code, self::MERCHANT_FROZEN.':')) {
            return [
                'name' => 'Fonds gelés marchand — wallet #'.substr($code, strlen(self::MERCHANT_FROZEN) + 1),
                'type' => LedgerAccount::TYPE_LIABILITY,
                'normal_balance' => LedgerAccount::CREDIT,
            ];
        }

        if (str_starts_with($code, self::PSP_CLEARING.':')) {
            return [
                'name' => 'Compensation PSP #'.substr($code, strlen(self::PSP_CLEARING) + 1),
                'type' => LedgerAccount::TYPE_ASSET,
                'normal_balance' => LedgerAccount::DEBIT,
            ];
        }

        if (str_starts_with($code, self::PSP_RECEIVABLE.':')) {
            return [
                'name' => 'Créance PSP #'.substr($code, strlen(self::PSP_RECEIVABLE) + 1),
                'type' => LedgerAccount::TYPE_ASSET,
                'normal_balance' => LedgerAccount::DEBIT,
            ];
        }

        return match ($code) {
            self::GATEWAY_FEES_REVENUE => [
                'name' => 'Produits de frais de passerelle',
                'type' => LedgerAccount::TYPE_REVENUE,
                'normal_balance' => LedgerAccount::CREDIT,
            ],
            self::PAYOUT_SETTLEMENT => [
                'name' => 'Règlements sortants (retraits)',
                'type' => LedgerAccount::TYPE_ASSET,
                'normal_balance' => LedgerAccount::DEBIT,
            ],
            self::PLATFORM_SUSPENSE => [
                'name' => 'Compte d\'attente plateforme (ajustements)',
                'type' => LedgerAccount::TYPE_EQUITY,
                'normal_balance' => LedgerAccount::CREDIT,
            ],
            default => throw new InvalidArgumentException(sprintf('Code de compte comptable inconnu : « %s ».', $code)),
        };
    }

    /**
     * Récupère ou crée un compte comptable, protégé contre les créations concurrentes.
     */
    public function resolveAccount(int $companyId, string $code, string $currency): LedgerAccount
    {
        $currency = Currency::normalize($currency);

        $account = LedgerAccount::withoutTenancy()
            ->where('company_id', $companyId)
            ->where('code', $code)
            ->where('currency', $currency)
            ->first();

        if ($account !== null) {
            return $account;
        }

        $definition = self::accountDefinition($code);

        try {
            return LedgerAccount::withoutTenancy()->create([
                'company_id' => $companyId,
                'code' => $code,
                'name' => $definition['name'],
                'type' => $definition['type'],
                'normal_balance' => $definition['normal_balance'],
                'currency' => $currency,
            ]);
        } catch (UniqueConstraintViolationException) {
            return LedgerAccount::withoutTenancy()
                ->where('company_id', $companyId)
                ->where('code', $code)
                ->where('currency', $currency)
                ->firstOrFail();
        }
    }

    /**
     * Comptabilise une opération en partie double de manière atomique et idempotente.
     *
     * @param  list<array{account: string, debit?: int, credit?: int, wallet_id?: int|null}>  $postings
     * @param  array{transaction_uuid?: string, type?: string, description?: string|null, reference?: string|null, source_type?: string|null, source_id?: string|int|null, metadata?: array<string, mixed>|null}  $options
     * @return array{transaction_uuid: string, entries: Collection<int, LedgerEntry>, replayed: bool}
     */
    public function postTransaction(int $companyId, string $currency, array $postings, array $options = []): array
    {
        $currency = Currency::normalize($currency);
        $transactionUuid = $options['transaction_uuid'] ?? (string) Str::uuid();

        if (! Uuid::isValid($transactionUuid)) {
            throw new InvalidArgumentException('transaction_uuid doit être un UUID valide.');
        }

        // Auto-atomique : en appel direct comme en appel imbriqué (savepoint) depuis WalletService,
        // aucun compte ni aucune ligne ne survivent à un échec du contrôle d'équilibre.
        return Transactions::run(function () use ($companyId, $currency, $postings, $options, $transactionUuid): array {
            // 1. Pré-lecture idempotente AVANT toute résolution/création de compte.
            $existing = LedgerEntry::withoutTenancy()
                ->where('transaction_uuid', $transactionUuid)
                ->orderBy('id')
                ->get();

            if ($existing->isNotEmpty()) {
                $this->assertTransactionBalanced($transactionUuid, $currency);

                return [
                    'transaction_uuid' => $transactionUuid,
                    'entries' => $existing,
                    'replayed' => true,
                ];
            }

            // 2. Résolution des comptes et compensation débit/crédit sur un même compte.
            /** @var array<int, array{account_id: int, wallet_id: int|null, net: string}> $byAccount */
            $byAccount = [];
            $accountCache = [];

            foreach ($postings as $posting) {
                $debit = (int) ($posting['debit'] ?? 0);
                $credit = (int) ($posting['credit'] ?? 0);

                if ($debit < 0 || $credit < 0) {
                    throw new InvalidArgumentException('Les montants débit/crédit doivent être positifs ou nuls.');
                }

                if ($debit === 0 && $credit === 0) {
                    continue;
                }

                $code = (string) $posting['account'];
                $account = $accountCache[$code] ??= $this->resolveAccount($companyId, $code, $currency);
                $accountId = (int) $account->id;
                $net = bcsub((string) $debit, (string) $credit, 0);

                if (! isset($byAccount[$accountId])) {
                    $byAccount[$accountId] = [
                        'account_id' => $accountId,
                        'wallet_id' => isset($posting['wallet_id']) ? (int) $posting['wallet_id'] : null,
                        'net' => '0',
                    ];
                }

                $byAccount[$accountId]['net'] = bcadd($byAccount[$accountId]['net'], $net, 0);
            }

            // 3. Vérification bcmath de l'équilibre avant insertion des lignes.
            $totalDebit = '0';
            $totalCredit = '0';
            $lines = [];

            foreach ($byAccount as $line) {
                $net = $line['net'];
                $cmp = bccomp($net, '0', 0);
                if ($cmp === 0) {
                    continue;
                }

                $magnitude = $cmp > 0 ? $net : bcmul($net, '-1', 0);
                $magnitudeInt = Money::checkedIntFromString($magnitude);

                if ($cmp > 0) {
                    $totalDebit = bcadd($totalDebit, $magnitude, 0);
                    $lines[] = $line + ['debit_minor' => $magnitudeInt, 'credit_minor' => 0];
                } else {
                    $totalCredit = bcadd($totalCredit, $magnitude, 0);
                    $lines[] = $line + ['debit_minor' => 0, 'credit_minor' => $magnitudeInt];
                }
            }

            if (count($lines) < 2 || bccomp($totalDebit, $totalCredit, 0) !== 0) {
                throw new UnbalancedLedgerException(sprintf(
                    'Écriture comptable déséquilibrée (%s) : débits=%s, crédits=%s %s.',
                    $transactionUuid,
                    $totalDebit,
                    $totalCredit,
                    $currency
                ));
            }

            // 4. Insertion + contrôle SQL d'équilibre dans la MÊME transaction.
            $now = now();
            $rows = array_map(fn (array $line): array => [
                'uuid' => (string) Str::uuid(),
                'company_id' => $companyId,
                'transaction_uuid' => $transactionUuid,
                'account_id' => $line['account_id'],
                'wallet_id' => $line['wallet_id'],
                'debit_minor' => $line['debit_minor'],
                'credit_minor' => $line['credit_minor'],
                'currency' => $currency,
                'type' => $options['type'] ?? 'settlement',
                'description' => $options['description'] ?? null,
                'reference' => $options['reference'] ?? null,
                'source_type' => $options['source_type'] ?? null,
                'source_id' => isset($options['source_id']) ? (string) $options['source_id'] : null,
                'status' => 'posted',
                'metadata' => isset($options['metadata']) ? json_encode($options['metadata']) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $lines);

            try {
                DB::table('ledger_entries')->insert($rows);
            } catch (UniqueConstraintViolationException) {
                // Course concurrente sur le même transaction_uuid : relire l'écriture gagnante.
                $winner = LedgerEntry::withoutTenancy()
                    ->where('transaction_uuid', $transactionUuid)
                    ->orderBy('id')
                    ->get();

                if ($winner->isEmpty()) {
                    throw new UnbalancedLedgerException('Conflit d\'écriture comptable concurrente non résolu.');
                }

                $this->assertTransactionBalanced($transactionUuid, $currency);

                return [
                    'transaction_uuid' => $transactionUuid,
                    'entries' => $winner,
                    'replayed' => true,
                ];
            }

            $this->assertTransactionBalanced($transactionUuid, $currency);

            /** @var Collection<int, LedgerEntry> $entries */
            $entries = LedgerEntry::withoutTenancy()
                ->where('transaction_uuid', $transactionUuid)
                ->orderBy('id')
                ->get();

            return [
                'transaction_uuid' => $transactionUuid,
                'entries' => $entries,
                'replayed' => false,
            ];
        });
    }

    /**
     * Vérification SQL de l'invariant SUM(debit_minor) === SUM(credit_minor) par devise.
     * Toute violation lève UnbalancedLedgerException → rollback complet.
     */
    public function assertTransactionBalanced(string $transactionUuid, ?string $expectedCurrency = null): void
    {
        $sums = DB::table('ledger_entries')
            ->where('transaction_uuid', $transactionUuid)
            ->where('status', 'posted')
            ->selectRaw('currency, COALESCE(SUM(debit_minor), 0) as total_debit, COALESCE(SUM(credit_minor), 0) as total_credit')
            ->groupBy('currency')
            ->get();

        if ($sums->isEmpty()) {
            throw new UnbalancedLedgerException(sprintf('Aucune écriture postée pour la transaction %s.', $transactionUuid));
        }

        foreach ($sums as $sum) {
            $rowCurrency = (string) $sum->currency;
            if ($expectedCurrency !== null && $rowCurrency !== $expectedCurrency) {
                throw new UnbalancedLedgerException(sprintf(
                    'Transaction %s multi-devises interdite (%s au lieu de %s).',
                    $transactionUuid,
                    $rowCurrency,
                    $expectedCurrency
                ));
            }

            if (bccomp((string) $sum->total_debit, (string) $sum->total_credit, 0) !== 0) {
                throw new UnbalancedLedgerException(sprintf(
                    'Invariant violé pour %s (%s) : SUM(debit_minor)=%s != SUM(credit_minor)=%s.',
                    $transactionUuid,
                    $rowCurrency,
                    (string) $sum->total_debit,
                    (string) $sum->total_credit
                ));
            }
        }
    }

    public static function deterministicUuid(string $namespace): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'payhub:'.$namespace)->toString();
    }

    /**
     * Valide une écriture en vérifiant l'équilibre SQL de toute sa transaction comptable.
     */
    public function postEntry(LedgerEntry $entry): void
    {
        if ($entry->isPosted()) {
            throw new InvalidArgumentException('Cette écriture est déjà validée (comptabilisée en partie double).');
        }

        Transactions::run(function () use ($entry): void {
            LedgerEntry::withoutTenancy()
                ->where('transaction_uuid', (string) $entry->transaction_uuid)
                ->update(['status' => 'posted', 'updated_at' => now()]);

            $this->assertTransactionBalanced((string) $entry->transaction_uuid, (string) $entry->currency);
        }, 3);
    }

    /**
     * Contre-passation comptable immuable de toute une transaction_uuid :
     * l'original reste « posted », une écriture inverse « posted » ramène le solde net à zéro.
     *
     * @return array{transaction_uuid: string, entries: Collection<int, LedgerEntry>, replayed: bool}
     */
    public function reverseTransaction(LedgerEntry $entry, ?string $reason = null): array
    {
        if (! $entry->isPosted()) {
            throw new InvalidArgumentException('Seule une écriture comptabilisée peut être contre-passée.');
        }

        $originalLines = LedgerEntry::withoutTenancy()
            ->where('transaction_uuid', (string) $entry->transaction_uuid)
            ->where('status', 'posted')
            ->get();

        $postings = $originalLines->map(fn (LedgerEntry $line): array => [
            'account_id' => (int) $line->account_id,
            'debit' => (int) $line->credit_minor,
            'credit' => (int) $line->debit_minor,
            'wallet_id' => $line->wallet_id !== null ? (int) $line->wallet_id : null,
        ])->all();

        return Transactions::run(function () use ($entry, $originalLines, $postings, $reason): array {
            // Résolution directe par account_id (comptes déjà existants).
            $accounts = LedgerAccount::withoutTenancy()
                ->whereIn('id', $originalLines->pluck('account_id')->all())
                ->get()
                ->keyBy('id');

            $resolvedPostings = array_map(function (array $p) use ($accounts): array {
                $account = $accounts->get($p['account_id']);

                return [
                    'account' => (string) $account->code,
                    'debit' => $p['debit'],
                    'credit' => $p['credit'],
                    'wallet_id' => $p['wallet_id'],
                ];
            }, $postings);

            return $this->postTransaction((int) $entry->company_id, (string) $entry->currency, $resolvedPostings, [
                'transaction_uuid' => self::deterministicUuid('reversal:'.$entry->transaction_uuid),
                'type' => 'reversal',
                'description' => $reason ?? ('Contre-passation de '.$entry->transaction_uuid),
                'reference' => $entry->reference,
                'source_type' => 'ledger_reversal',
                'source_id' => (string) $entry->transaction_uuid,
            ]);
        });
    }

    /**
     * Règlement d'un paiement :
     * Débit psp_clearing:{provider_id} = amount
     * Crédit merchant_available:{wallet_id} = net_amount
     * Crédit gateway_fees_revenue = fee
     */
    public function recordPaymentSettlement(Payment $payment, Wallet $wallet): string
    {
        $transactionUuid = self::deterministicUuid('payment:'.$payment->id.':settlement');

        $this->postTransaction((int) $payment->company_id, (string) $payment->currency, [
            [
                'account' => self::pspClearingCode($payment->provider_id !== null ? (int) $payment->provider_id : null),
                'debit' => (int) $payment->amount,
            ],
            [
                'account' => self::merchantAvailableCode((int) $wallet->id),
                'credit' => (int) $payment->net_amount,
                'wallet_id' => (int) $wallet->id,
            ],
            [
                'account' => self::GATEWAY_FEES_REVENUE,
                'credit' => (int) $payment->fee,
            ],
        ], [
            'transaction_uuid' => $transactionUuid,
            'type' => 'payment_settlement',
            'description' => 'Règlement paiement #'.$payment->reference,
            'reference' => $payment->reference,
            'source_type' => 'payment',
            'source_id' => (string) $payment->id,
        ]);

        return $transactionUuid;
    }

    /**
     * Solde comptable du disponible marchand (crédits - débits) via agrégat SQL pur.
     */
    public function getMerchantAvailableMinor(Wallet $wallet): int
    {
        $value = DB::table('ledger_entries as le')
            ->join('ledger_accounts as la', 'la.id', '=', 'le.account_id')
            ->where('le.company_id', (int) $wallet->company_id)
            ->where('la.code', self::merchantAvailableCode((int) $wallet->id))
            ->where('le.currency', (string) $wallet->currency)
            ->where('le.status', 'posted')
            ->selectRaw('COALESCE(SUM(le.credit_minor), 0) - COALESCE(SUM(le.debit_minor), 0) as balance_minor')
            ->value('balance_minor');

        return (int) ($value ?? 0);
    }

    /**
     * Solde signé d'un compte arbitraire selon son sens naturel (asset: D-C, liability/revenue: C-D).
     */
    public function getAccountBalanceMinor(int $companyId, string $accountCode, string $currency): int
    {
        $account = LedgerAccount::withoutTenancy()
            ->where('company_id', $companyId)
            ->where('code', $accountCode)
            ->where('currency', Currency::normalize($currency))
            ->first();

        if ($account === null) {
            return 0;
        }

        $totals = DB::table('ledger_entries')
            ->where('account_id', (int) $account->id)
            ->where('status', 'posted')
            ->selectRaw('COALESCE(SUM(debit_minor), 0) as total_debit, COALESCE(SUM(credit_minor), 0) as total_credit')
            ->first();

        return $account->signedBalance((int) ($totals->total_debit ?? 0), (int) ($totals->total_credit ?? 0));
    }

    public function getEntriesByCompany(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return LedgerEntry::withoutTenancy()
            ->where('company_id', $companyId)
            ->with('account')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function getEntriesByWallet(int $walletId, int $perPage = 15): LengthAwarePaginator
    {
        return LedgerEntry::withoutTenancy()
            ->where('wallet_id', $walletId)
            ->with('account')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Soldes comptables agrégés en SQL par devise et par compte (aucun ->get() de toutes les lignes).
     *
     * @return array<string, mixed>
     */
    public function getLedgerBalance(Company $company, ?string $currency = null): array
    {
        $query = DB::table('ledger_entries as le')
            ->join('ledger_accounts as la', 'la.id', '=', 'le.account_id')
            ->where('le.company_id', (int) $company->id)
            ->where('le.status', 'posted');

        if ($currency !== null) {
            $query->where('le.currency', Currency::normalize($currency));
        }

        $rows = $query
            ->groupBy('le.currency', 'la.id', 'la.code', 'la.name', 'la.type', 'la.normal_balance')
            ->selectRaw('le.currency, la.id as account_id, la.code, la.name, la.type, la.normal_balance')
            ->selectRaw('COALESCE(SUM(le.debit_minor), 0) as total_debit')
            ->selectRaw('COALESCE(SUM(le.credit_minor), 0) as total_credit')
            ->selectRaw('COUNT(le.id) as entries_count')
            ->get();

        $currencies = [];
        $totalEntries = 0;

        foreach ($rows as $row) {
            $cur = (string) $row->currency;
            $debit = (int) $row->total_debit;
            $credit = (int) $row->total_credit;
            $balance = $row->normal_balance === LedgerAccount::DEBIT ? $debit - $credit : $credit - $debit;
            $count = (int) $row->entries_count;
            $totalEntries += $count;

            $currencies[$cur] ??= [
                'currency' => $cur,
                'merchant_available' => 0,
                'merchant_frozen' => 0,
                'gateway_fees_revenue' => 0,
                'accounts' => [],
                'entries_count' => 0,
            ];

            $currencies[$cur]['entries_count'] += $count;
            $currencies[$cur]['accounts'][] = [
                'account_id' => (int) $row->account_id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'normal_balance' => (string) $row->normal_balance,
                'total_debit' => $debit,
                'total_credit' => $credit,
                'balance' => $balance,
                'balance_formatted' => Money::ofMinor($balance, $cur)->format(),
                'entries_count' => $count,
            ];

            $code = (string) $row->code;
            if (str_starts_with($code, self::MERCHANT_AVAILABLE.':')) {
                $currencies[$cur]['merchant_available'] += $balance;
            } elseif (str_starts_with($code, self::MERCHANT_FROZEN.':')) {
                $currencies[$cur]['merchant_frozen'] += $balance;
            } elseif ($code === self::GATEWAY_FEES_REVENUE) {
                $currencies[$cur]['gateway_fees_revenue'] += $balance;
            }
        }

        foreach ($currencies as $cur => &$summary) {
            $summary['merchant_available_formatted'] = Money::ofMinor($summary['merchant_available'], $cur)->format();
            $summary['merchant_frozen_formatted'] = Money::ofMinor($summary['merchant_frozen'], $cur)->format();
            $summary['gateway_fees_revenue_formatted'] = Money::ofMinor($summary['gateway_fees_revenue'], $cur)->format();
        }
        unset($summary);

        // Compatibilité rétro : « balance » = disponible marchand (si devise unique).
        $singleBalance = count($currencies) === 1 ? (int) reset($currencies)['merchant_available'] : 0;

        return [
            'balance' => $singleBalance,
            'entries_count' => $totalEntries,
            'posted_entries' => $totalEntries,
            'pending_entries' => 0,
            'currencies' => $currencies,
        ];
    }
}
