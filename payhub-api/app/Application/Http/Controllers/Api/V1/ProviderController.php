<?php

/**
 * Contrôleur de gestion des fournisseurs
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Provider\CreateProviderRequest;
use App\Application\Http\Resources\ProviderResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Services\ProviderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderController extends Controller
{
    public function __construct(
        private readonly ProviderService $providerService
    ) {}

    /**
     * Liste tous les fournisseurs
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Provider::class);

        $perPage = $request->input('per_page', 15);
        $type = $request->input('type');
        $search = $request->input('search');

        $query = Provider::with('methods');

        if ($type) {
            $query->ofType($type);
        }

        if ($search) {
            $query->search($search);
        }

        $providers = $query->orderBy('priority', 'asc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => ProviderResource::collection($providers),
            'meta' => [
                'current_page' => $providers->currentPage(),
                'last_page' => $providers->lastPage(),
                'per_page' => $providers->perPage(),
                'total' => $providers->total(),
            ],
        ]);
    }

    /**
     * Crée un nouveau fournisseur
     */
    public function store(CreateProviderRequest $request): JsonResponse
    {
        $this->authorize('create', Provider::class);

        $provider = $this->providerService->createProvider($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur créé avec succès.',
            'data' => new ProviderResource($provider->load('methods')),
        ], 201);
    }

    /**
     * Affiche les détails d'un fournisseur
     */
    public function show(int $id): JsonResponse
    {
        $provider = Provider::with(['methods'])
            ->findOrFail($id);
        $this->authorize('view', $provider);

        return response()->json([
            'success' => true,
            'data' => new ProviderResource($provider),
        ]);
    }

    /**
     * Met à jour un fournisseur
     */
    public function update(CreateProviderRequest $request, int $id): JsonResponse
    {
        $provider = Provider::findOrFail($id);
        $provider = $this->providerService->updateProvider($provider, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur mis à jour avec succès.',
            'data' => new ProviderResource($provider->load('methods')),
        ]);
    }

    /**
     * Active un fournisseur
     */
    public function activate(int $id): JsonResponse
    {
        $provider = Provider::findOrFail($id);
        $this->providerService->activateProvider($provider);

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur activé avec succès.',
            'data' => new ProviderResource($provider),
        ]);
    }

    /**
     * Désactive un fournisseur
     */
    public function deactivate(Request $request, int $id): JsonResponse
    {
        $provider = Provider::findOrFail($id);
        $this->providerService->deactivateProvider($provider, $request->input('reason'));

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur désactivé avec succès.',
            'data' => new ProviderResource($provider),
        ]);
    }

    /**
     * Récupère les statistiques d'un fournisseur
     */
    public function stats(int $id): JsonResponse
    {
        $provider = Provider::findOrFail($id);
        $this->authorize('view', $provider);

        $stats = $this->providerService->getProviderStats($id);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Supprime un fournisseur
     */
    public function destroy(int $id): JsonResponse
    {
        $provider = Provider::findOrFail($id);
        $this->providerService->deleteProvider($provider);

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur supprimé avec succès.',
        ]);
    }

    /**
     * Récupère les fournisseurs disponibles pour une entreprise
     */
    public function availableForCompany(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $providers = $this->providerService->getAvailableProvidersForCompany($companyId);

        return response()->json([
            'success' => true,
            'data' => $providers,
        ]);
    }
}
