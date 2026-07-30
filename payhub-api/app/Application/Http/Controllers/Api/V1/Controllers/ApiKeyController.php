<?php

/**
 * Contrôleur de gestion des clés API
 */
namespace App\Application\Http\Controllers\Api\V1\Controllers;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\ApiKey\CreateApiKeyRequest;
use App\Application\Http\Resources\ApiKeyResource;
use App\Domain\Identity\Services\ApiKeyService;
use App\Domain\Merchant\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiKeyController extends Controller
{
    public function __construct(
        private readonly ApiKeyService $apiKeyService
    ) {}

    /**
     * Créer une nouvelle clé API
     */
    public function store(CreateApiKeyRequest $request): JsonResponse
    {
        $company = Company::findOrFail($request->input('company_id'));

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
    public function index(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);

        $apiKeys = $this->apiKeyService->listApiKeysForCompany($company);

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
        $apiKey = \App\Domain\Identity\Models\ApiKey::findOrFail($id);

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
        $apiKey = \App\Domain\Identity\Models\ApiKey::findOrFail($id);

        $this->apiKeyService->revokeApiKey($apiKey);

        return response()->json([
            'success' => true,
            'message' => 'Clé API révoquée avec succès.',
        ]);
    }
}