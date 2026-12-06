<?php

/**
 * Contrôleur de gestion des portefeuilles
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Wallet\CreateWalletRequest;
use App\Application\Http\Resources\WalletResource;
use App\Application\Http\Resources\WalletTransactionResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Repositories\WalletTransactionRepository;
use App\Domain\Wallet\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly WalletTransactionRepository $transactionRepository
    ) {}

    /**
     * Récupère tous les portefeuilles d'une entreprise
     */
    public function index(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $balances = $this->walletService->getAllBalances($company);

        return response()->json([
            'success' => true,
            'data' => $balances,
        ]);
    }

    /**
     * Crée un nouveau portefeuille pour une entreprise
     */
    public function store(CreateWalletRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $wallet = $this->walletService->createWallet($company, $request->input('currency'));

        return response()->json([
            'success' => true,
            'message' => 'Portefeuille créé avec succès.',
            'data' => new WalletResource($wallet),
        ], 201);
    }

    /**
     * Affiche le solde d'un portefeuille
     */
    public function show(int $companyId, string $currency): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $balance = $this->walletService->getBalance($company, $currency);

        return response()->json([
            'success' => true,
            'data' => $balance,
        ]);
    }

    /**
     * Récupère les transactions d'un portefeuille
     */
    public function transactions(int $companyId, string $currency, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $wallet = $this->walletService->getOrCreateWallet($company, $currency);

        $perPage = $request->input('per_page', 15);
        $transactions = $this->transactionRepository->getByWalletId($wallet->id, $perPage);

        return response()->json([
            'success' => true,
            'data' => WalletTransactionResource::collection($transactions),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
            ],
        ]);
    }

    /**
     * Gèle un portefeuille
     */
    public function freeze(int $companyId, string $currency): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $this->walletService->freezeWallet($company, $currency);

        return response()->json([
            'success' => true,
            'message' => 'Portefeuille gelé avec succès.',
        ]);
    }

    /**
     * Dégèle un portefeuille
     */
    public function unfreeze(int $companyId, string $currency): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $this->walletService->unfreezeWallet($company, $currency);

        return response()->json([
            'success' => true,
            'message' => 'Portefeuille dégelé avec succès.',
        ]);
    }

    /**
     * Récupère les statistiques des portefeuilles
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->walletService->getStats($company);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
