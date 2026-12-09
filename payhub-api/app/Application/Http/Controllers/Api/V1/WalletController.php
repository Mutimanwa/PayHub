<?php

declare(strict_types=1);

/**
 * Contrôleur de gestion des portefeuilles (M2 — soldes entiers & autorisation stricte)
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Wallet\CreateWalletRequest;
use App\Application\Http\Resources\WalletResource;
use App\Application\Http\Resources\WalletTransactionResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Repositories\WalletRepository;
use App\Domain\Wallet\Repositories\WalletTransactionRepository;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Database\Transactions;
use App\Shared\Support\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WalletController extends Controller
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly WalletRepository $walletRepository,
        private readonly WalletTransactionRepository $transactionRepository
    ) {}

    public function index(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $this->authorize('viewAny', Wallet::class);

        return response()->json([
            'success' => true,
            'data' => $this->walletService->getAllBalances($company),
        ]);
    }

    /**
     * Crée un portefeuille. Si un solde initial (unités mineures) est fourni, il est
     * enregistré via un crédit « initial_funding » équilibré en partie double.
     */
    public function store(CreateWalletRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('create', Wallet::class);

        $currency = Currency::normalize((string) $request->input('currency'));
        $initialMinor = $request->integer('balance', 0);

        $wallet = Transactions::run(function () use ($company, $currency, $initialMinor, $request): Wallet {
            $wallet = $this->walletService->createWallet($company, $currency);

            if ($initialMinor > 0) {
                $wallet = $this->walletService->creditWallet(
                    $company,
                    $initialMinor,
                    $currency,
                    null,
                    'Approvisionnement initial du portefeuille',
                    'initial_funding',
                    (string) $wallet->id,
                    'credit',
                );
            }

            if ($request->filled('status') && $request->input('status') !== 'active') {
                $wallet->update(['status' => $request->input('status')]);
            }

            return $wallet->refresh();
        });

        return response()->json([
            'success' => true,
            'message' => 'Portefeuille créé avec succès.',
            'data' => new WalletResource($wallet),
        ], 201);
    }

    public function show(int $companyId, string $currency): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $wallet = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, Currency::normalize($currency));
        if ($wallet !== null) {
            $this->authorize('view', $wallet);
        }

        return response()->json([
            'success' => true,
            'data' => $this->walletService->getBalance($company, $currency),
        ]);
    }

    public function transactions(int $companyId, string $currency, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        // Ne crée plus un wallet vide en simple lecture d'historique.
        $wallet = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, Currency::normalize($currency));
        if ($wallet === null) {
            return response()->json([
                'success' => true,
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0],
            ]);
        }

        $this->authorize('view', $wallet);
        $perPage = min(100, max(1, $request->integer('per_page', 15)));
        $transactions = $this->transactionRepository->getByWalletId((int) $wallet->id, $perPage);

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

    public function freeze(int $companyId, string $currency): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $wallet = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, Currency::normalize($currency));
        abort_if($wallet === null, 404, 'Portefeuille introuvable.');
        $this->authorize('freeze', $wallet);

        $this->walletService->freezeWallet($company, $currency);

        return response()->json([
            'success' => true,
            'message' => 'Portefeuille gelé avec succès.',
        ]);
    }

    public function unfreeze(int $companyId, string $currency): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $wallet = $this->walletRepository->findByCompanyAndCurrency((int) $company->id, Currency::normalize($currency));
        abort_if($wallet === null, 404, 'Portefeuille introuvable.');
        $this->authorize('unfreeze', $wallet);

        $this->walletService->unfreezeWallet($company, $currency);

        return response()->json([
            'success' => true,
            'message' => 'Portefeuille dégelé avec succès.',
        ]);
    }

    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $this->authorize('viewAny', Wallet::class);

        return response()->json([
            'success' => true,
            'data' => $this->walletService->getStats($company),
        ]);
    }
}
