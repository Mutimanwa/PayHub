<?php

/**
 * Contrôleur de gestion des clés API
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\ApiKey\CreateApiKeyRequest;
use App\Application\Http\Resources\ApiKeyResource;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Services\ApiKeyService;
use App\Domain\Merchant\Models\Company;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiKeyController extends Controller
{
    public function __construct(
        private readonly ApiKeyService $apiKeyService,
        private readonly TenantContext $tenantContext
    ) {}

    /**
     * Créer une nouvelle clé API pour le tenant courant.
     */
    public function store(CreateApiKeyRequest $request): JsonResponse
    {
        $this->authorize('create', ApiKey::class);

        $companyId = $this->tenantContext->companyId() ?? (int) $request->input('company_id');
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $result = $this->apiKeyService->createApiKey($company, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Clé API créée avec succès.',
            'data' => [
                'api_key' => new ApiKeyResource($result['api_key']),
                'secret_key' => $result['secret_key'], // Affiché une seule fois
            ],
        ], 201);
    }

    /**
     * Lister les clés API d'une entreprise
     */
    public function index(Request $request, int $company): JsonResponse
    {
        $this->authorize('viewAny', ApiKey::class);

        $tenant = Company::findOrFail($company);
        $this->authorize('view', $tenant);

        $apiKeys = $this->apiKeyService->listApiKeysForCompany($tenant);

        return response()->json([
            'success' => true,
            'data' => ApiKeyResource::collection($apiKeys),
            'meta' => [
                'current_page' => $apiKeys->currentPage(),
                'last_page' => $apiKeys->lastPage(),
                'per_page' => $apiKeys->perPage(),
                'total' => $apiKeys->total(),
            ],
        ]);
    }

    /**
     * Effectuer une rotation de clé API
     */
    public function rotate(Request $request, int $id): JsonResponse
    {
        $apiKey = ApiKey::findOrFail($id);
        $this->authorize('rotate', $apiKey);

        // Une clé API ne peut pas effectuer sa propre rotation de manière à s'auto-révoquer
        // sans autorisation explicite : le scope rotate_api_key est vérifié ci-dessus.
        $result = $this->apiKeyService->rotateApiKey($apiKey);

        return response()->json([
            'success' => true,
            'message' => 'Rotation de clé API effectuée avec succès.',
            'data' => [
                'api_key' => new ApiKeyResource($result['api_key']),
                'new_secret_key' => $result['secret_key'], // Affiché une seule fois
            ],
        ]);
    }

    /**
     * Révoquer une clé API
     */
    public function destroy(int $id): JsonResponse
    {
        $apiKey = ApiKey::findOrFail($id);
        $this->authorize('revoke', $apiKey);

        $this->apiKeyService->revokeApiKey($apiKey);

        return response()->json([
            'success' => true,
            'message' => 'Clé API révoquée avec succès.',
        ]);
    }
}
