<?php

/**
 * Contrôleur de gestion des configurations fournisseurs d'entreprise
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Provider\ConfigureCompanyProviderRequest;
use App\Application\Http\Resources\CompanyProviderResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Services\CompanyProviderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyProviderController extends Controller
{
    public function __construct(
        private readonly CompanyProviderService $companyProviderService
    ) {}

    /**
     * Liste les configurations des fournisseurs d'une entreprise
     */
    public function index(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $providers = $this->companyProviderService->getCompanyProviders($company);

        return response()->json([
            'success' => true,
            'data' => $providers,
        ]);
    }

    /**
     * Configure un fournisseur pour une entreprise
     */
    public function store(ConfigureCompanyProviderRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $validated = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
        ] + $request->rules());

        $companyProvider = $this->companyProviderService->configureProvider(
            $company,
            (int) $validated['provider_id'],
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur configuré avec succès.',
            'data' => new CompanyProviderResource($companyProvider->load('provider')),
        ], 201);
    }

    /**
     * Affiche la configuration d'un fournisseur pour une entreprise
     */
    public function show(int $companyId, int $providerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $companyProvider = $this->companyProviderService->getCompanyProvider($company, $providerId);

        if (! $companyProvider) {
            return response()->json([
                'success' => false,
                'message' => 'Ce fournisseur n\'est pas configuré pour cette entreprise.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new CompanyProviderResource($companyProvider->load('provider')),
        ]);
    }

    /**
     * Met à jour la configuration d'un fournisseur
     */
    public function update(ConfigureCompanyProviderRequest $request, int $companyId, int $providerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $companyProvider = $this->companyProviderService->configureProvider(
            $company,
            $providerId,
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Configuration mise à jour avec succès.',
            'data' => new CompanyProviderResource($companyProvider->load('provider')),
        ]);
    }

    /**
     * Supprime la configuration d'un fournisseur pour une entreprise
     */
    public function destroy(int $companyId, int $providerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $this->companyProviderService->unconfigureProvider($company, $providerId);

        return response()->json([
            'success' => true,
            'message' => 'Configuration supprimée avec succès.',
        ]);
    }

    /**
     * Définit le fournisseur par défaut d'une entreprise
     */
    public function setDefault(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $providerId = $request->input('provider_id');

        $this->companyProviderService->setDefaultProvider($company, $providerId);

        return response()->json([
            'success' => true,
            'message' => 'Fournisseur par défaut défini avec succès.',
        ]);
    }

    /**
     * Vérifie la santé d'un fournisseur pour une entreprise
     */
    public function checkHealth(int $companyId, int $providerId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $companyProvider = $this->companyProviderService->getCompanyProvider($company, $providerId);

        if (! $companyProvider) {
            return response()->json([
                'success' => false,
                'message' => 'Ce fournisseur n\'est pas configuré pour cette entreprise.',
            ], 404);
        }

        $status = $this->companyProviderService->checkProviderHealth($companyProvider);

        return response()->json([
            'success' => true,
            'data' => [
                'health_status' => $status,
                'label' => $status->label(),
                'is_available' => $status->isAvailable(),
            ],
        ]);
    }
}
