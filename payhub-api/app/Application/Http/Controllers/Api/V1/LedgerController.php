<?php

declare(strict_types=1);

/**
 * Contrôleur du grand livre en partie double (M2).
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\LedgerEntryResource;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\PermissionEnum;
use App\Shared\Rules\MinorAmount;
use App\Shared\Support\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly WalletService $walletService
    ) {}

    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        $entries = $this->ledgerService->getEntriesByCompany($companyId, $perPage);

        return response()->json([
            'success' => true,
            'data' => LedgerEntryResource::collection($entries),
            'meta' => [
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'per_page' => $entries->perPage(),
                'total' => $entries->total(),
            ],
        ]);
    }

    /**
     * Enregistre une opération comptable ÉQUILIBRÉE uniquement :
     *  - soit un ajustement de portefeuille { wallet_id, type: credit|debit, amount (minor int), currency? }
     *    exécuté via WalletService (mouvement wallet + contrepartie platform_suspense atomiques) ;
     *  - soit une écriture en partie double explicite { currency, postings: [{account, debit?, credit?}] }.
     * Aucune écriture simple-partie ne peut plus être créée.
     */
    public function store(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $this->authorize('permission', PermissionEnum::CREATE_PAYMENT->value);

        $validated = $request->validate([
            'wallet_id' => ['required_without:postings', 'integer', 'exists:wallets,id'],
            'type' => ['required_with:wallet_id', 'string', 'in:credit,debit,adjustment'],
            'direction' => ['nullable', 'string', 'in:credit,debit'],
            'amount' => ['required_with:wallet_id', 'integer', MinorAmount::positive()],
            'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:100'],
            'postings' => ['required_without:wallet_id', 'array', 'min:2'],
            'postings.*.account' => ['required_with:postings', 'string', 'max:120'],
            'postings.*.debit' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'postings.*.credit' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'postings.*.wallet_id' => ['nullable', 'integer', 'exists:wallets,id'],
            'metadata' => ['nullable', 'array'],
        ]);

        if (isset($validated['postings'])) {
            $currency = Currency::normalize((string) ($validated['currency'] ?? $company->default_currency ?? 'EUR'));

            $result = $this->ledgerService->postTransaction((int) $company->id, $currency, $validated['postings'], [
                'transaction_uuid' => (string) Str::uuid(),
                'type' => 'manual_journal',
                'description' => $validated['description'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'source_type' => 'manual_journal',
                'metadata' => $validated['metadata'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Écriture comptable en partie double créée avec succès.',
                'transaction_uuid' => $result['transaction_uuid'],
                'balanced' => true,
                'data' => LedgerEntryResource::collection($result['entries']->load('account')),
            ], 201);
        }

        /** @var Wallet $wallet */
        $wallet = Wallet::withoutTenancy()
            ->where('company_id', (int) $company->id)
            ->findOrFail((int) $validated['wallet_id']);

        $currency = (string) $wallet->currency;
        if (isset($validated['currency'])) {
            Currency::normalize($validated['currency']) === $currency
                ?: abort(422, 'La devise fournie ne correspond pas à celle du portefeuille.');
        }

        $amountMinor = (int) $validated['amount'];
        $direction = $validated['direction']
            ?? ($validated['type'] === 'debit' ? 'debit' : 'credit');
        $sourceId = (string) ($validated['reference'] ?? (string) Str::uuid());

        $updatedWallet = $direction === 'debit'
            ? $this->walletService->debitWallet(
                $company, $amountMinor, $currency, null, $validated['description'] ?? null,
                'ledger_adjustment', $sourceId, 'debit'
            )
            : $this->walletService->creditWallet(
                $company, $amountMinor, $currency, null, $validated['description'] ?? null,
                'ledger_adjustment', $sourceId, 'credit'
            );

        $transactionUuid = LedgerService::deterministicUuid('ledger_adjustment:'.$sourceId.':'.$direction);
        $entries = LedgerEntry::withoutTenancy()
            ->where('transaction_uuid', $transactionUuid)
            ->with('account')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Ajustement comptable en partie double enregistré avec succès.',
            'transaction_uuid' => $transactionUuid,
            'balanced' => true,
            'wallet_balance' => (int) $updatedWallet->balance,
            'data' => LedgerEntryResource::collection($entries),
        ], 201);
    }

    public function show(int $companyId, int $entryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $entry = LedgerEntry::withoutTenancy()
            ->where('company_id', $companyId)
            ->with(['account', 'wallet'])
            ->findOrFail($entryId);

        $siblings = LedgerEntry::withoutTenancy()
            ->where('transaction_uuid', (string) $entry->transaction_uuid)
            ->with('account')
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'data' => new LedgerEntryResource($entry),
            'transaction' => [
                'transaction_uuid' => $entry->transaction_uuid,
                'total_debit' => (int) $siblings->sum('debit_minor'),
                'total_credit' => (int) $siblings->sum('credit_minor'),
                'balanced' => (int) $siblings->sum('debit_minor') === (int) $siblings->sum('credit_minor'),
                'entries' => LedgerEntryResource::collection($siblings),
            ],
        ]);
    }

    public function post(int $companyId, int $entryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $entry = LedgerEntry::withoutTenancy()->where('company_id', $companyId)->findOrFail($entryId);

        $this->ledgerService->postEntry($entry);

        return response()->json([
            'success' => true,
            'message' => 'Écriture validée avec succès.',
            'data' => new LedgerEntryResource($entry->refresh()->load('account')),
        ]);
    }

    public function void(Request $request, int $companyId, int $entryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $entry = LedgerEntry::withoutTenancy()->where('company_id', $companyId)->findOrFail($entryId);

        $reason = $request->input('reason');
        $result = $this->ledgerService->reverseTransaction($entry, is_string($reason) ? $reason : null);

        return response()->json([
            'success' => true,
            'message' => 'Écriture contre-passée avec succès (écriture inverse équilibrée).',
            'reversal_transaction_uuid' => $result['transaction_uuid'],
            'data' => LedgerEntryResource::collection($result['entries']->load('account')),
        ]);
    }

    public function balance(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $currency = $request->query('currency');
        $balance = $this->ledgerService->getLedgerBalance(
            $company,
            is_string($currency) && $currency !== '' ? Currency::normalize($currency) : null
        );

        return response()->json([
            'success' => true,
            'data' => $balance,
        ]);
    }
}
