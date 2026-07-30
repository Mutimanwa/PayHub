<?php

/**
 * Contrôleur de gestion des entreprises
 */
namespace App\Application\Http\Controllers\Api\V1\Controllers;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Merchant\CreateCompanyRequest;
use App\Application\Http\Requests\Merchant\UpdateCompanyRequest;
use App\Application\Http\Resources\CompanyResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService
    ) {}

    /**
     * Liste toutes les entreprises
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);
        $search = $request->input('search');

        if ($search) {
            $companies = $this->companyService->searchCompanies($search, $perPage);
        } else {
            $companies = Company::with(['settings'])
                ->orderBy('created_at', 'desc')
                ->paginate($perPage);
        }

        return response()->json([
            'success' => true,
            'data' => CompanyResource::collection($companies),
            'meta' => [
                'current_page' => $companies->currentPage(),
                'last_page' => $companies->lastPage(),
                'per_page' => $companies->perPage(),
                'total' => $companies->total(),
            ],
        ]);
    }

    /**
     * Crée une nouvelle entreprise
     */
    public function store(CreateCompanyRequest $request): JsonResponse
    {
        $company = $this->companyService->createCompany($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Entreprise créée avec succès.',
            'data' => new CompanyResource($company->load('settings')),
        ], 201);
    }

    /**
     * Affiche les détails d'une entreprise
     */
    public function show(int $id): JsonResponse
    {
        $company = $this->companyService->getCompanyWithRelations($id);

        return response()->json([
            'success' => true,
            'data' => new CompanyResource($company),
        ]);
    }

    /**
     * Met à jour une entreprise
     */
    public function update(UpdateCompanyRequest $request, int $id): JsonResponse
    {
        $company = Company::findOrFail($id);
        $company = $this->companyService->updateCompany($company, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Entreprise mise à jour avec succès.',
            'data' => new CompanyResource($company->load('settings')),
        ]);
    }

    /**
     * Active une entreprise
     */
    public function activate(int $id): JsonResponse
    {
        $company = Company::findOrFail($id);
        $this->companyService->activateCompany($company);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise activée avec succès.',
            'data' => new CompanyResource($company->load('settings')),
        ]);
    }

    /**
     * Suspend une entreprise
     */
    public function suspend(Request $request, int $id): JsonResponse
    {
        $company = Company::findOrFail($id);
        $this->companyService->suspendCompany($company, $request->input('reason'));

        return response()->json([
            'success' => true,
            'message' => 'Entreprise suspendue avec succès.',
            'data' => new CompanyResource($company->load('settings')),
        ]);
    }

    /**
     * Réactive une entreprise suspendue
     */
    public function reactivate(int $id): JsonResponse
    {
        $company = Company::findOrFail($id);
        $this->companyService->reactivateCompany($company);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise réactivée avec succès.',
            'data' => new CompanyResource($company->load('settings')),
        ]);
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function stats(int $id): JsonResponse
    {
        $stats = $this->companyService->getCompanyStats($id);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Supprime une entreprise
     */
    public function destroy(int $id): JsonResponse
    {
        $company = Company::findOrFail($id);
        $this->companyService->deleteCompany($company);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise supprimée avec succès.',
        ]);
    }

    /**
     * Restaure une entreprise supprimée
     */
    public function restore(int $id): JsonResponse
    {
        $company = $this->companyService->restoreCompany($id);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise restaurée avec succès.',
            'data' => new CompanyResource($company->load('settings')),
        ]);
    }
}