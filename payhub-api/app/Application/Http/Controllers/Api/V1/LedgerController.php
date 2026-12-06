<?php

/**
 * Contrôleur de gestion des écritures comptables
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\LedgerEntryResource;
use App\Domain\Ledger\Models\LedgerEntry;
use App\Domain\Ledger\Services\LedgerService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledgerService
    ) {}

    /**
     * Liste les écritures comptables d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $perPage = $request->input('per_page', 15);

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
     * Crée une nouvelle écriture comptable
     */
    public function store(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $validated = $request->validate([
            'wallet_id' => ['required', 'integer', 'exists:wallets,id'],
            'type' => ['required', 'string', 'in:credit,debit,fee,refund,payout,adjustment'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:500'],
            'reference' => ['nullable', 'string', 'max:100'],
            'metadata' => ['nullable', 'array'],
        ]);

        $wallet = Wallet::findOrFail($validated['wallet_id']);

        $entry = $this->ledgerService->createEntry(
            $company,
            $wallet,
            $validated['type'],
            $validated['amount'],
            $validated['description'] ?? null,
            $validated['reference'] ?? null,
            $validated['metadata'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Écriture comptable créée avec succès.',
            'data' => new LedgerEntryResource($entry),
        ], 201);
    }

    /**
     * Affiche les détails d'une écriture
     */
    public function show(int $companyId, int $entryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $entry = LedgerEntry::where('company_id', $companyId)
            ->with(['wallet'])
            ->findOrFail($entryId);

        return response()->json([
            'success' => true,
            'data' => new LedgerEntryResource($entry),
        ]);
    }

    /**
     * Valide une écriture comptable
     */
    public function post(int $companyId, int $entryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $entry = LedgerEntry::where('company_id', $companyId)
            ->findOrFail($entryId);

        $this->ledgerService->postEntry($entry);

        return response()->json([
            'success' => true,
            'message' => 'Écriture validée avec succès.',
            'data' => new LedgerEntryResource($entry),
        ]);
    }

    /**
     * Annule une écriture comptable
     */
    public function void(int $companyId, int $entryId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $entry = LedgerEntry::where('company_id', $companyId)
            ->findOrFail($entryId);

        $this->ledgerService->voidEntry($entry);

        return response()->json([
            'success' => true,
            'message' => 'Écriture annulée avec succès.',
            'data' => new LedgerEntryResource($entry),
        ]);
    }

    /**
     * Récupère le solde comptable
     */
    public function balance(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $balance = $this->ledgerService->getLedgerBalance($company);

        return response()->json([
            'success' => true,
            'data' => $balance,
        ]);
    }
}
