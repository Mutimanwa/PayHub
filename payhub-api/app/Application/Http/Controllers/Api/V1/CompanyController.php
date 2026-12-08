<?php

/**
 * Contrôleur de gestion des entreprises
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Merchant\CreateCompanyRequest;
use App\Application\Http\Requests\Merchant\UpdateCompanyRequest;
use App\Application\Http\Resources\CompanyResource;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuthService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Services\CompanyService;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService,
        private readonly AuthService $authService,
        private readonly TenantContext $tenantContext
    ) {}

    /**
     * Liste les entreprises accessibles : toutes pour un compte plateforme,
     * uniquement celles rattachées dans company_users pour un utilisateur marchand.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Company::class);

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $search = $request->input('search');
        $actor = $request->user();

        $query = Company::withoutTenancy()->with(['settings']);

        if ($actor instanceof User && $actor->company_id !== null) {
            $companyIds = $actor->memberships()->pluck('company_id')->push($actor->company_id)->unique()->all();
            $query->whereIn('companies.id', $companyIds);
        } elseif ($this->tenantContext->hasTenant()) {
            $query->where('companies.id', $this->tenantContext->companyId());
        }

        if ($search) {
            $like = '%'.addcslashes((string) $search, '%_\\').'%';
            $query->where(function ($q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $companies = $query->orderBy('created_at', 'desc')->paginate($perPage);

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
     * Crée une nouvelle entreprise (compte plateforme uniquement ; l'onboarding public passe par /auth/register).
     */
    public function store(CreateCompanyRequest $request): JsonResponse
    {
        $this->authorize('create', Company::class);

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
    public function show(int $company): JsonResponse
    {
        $model = $this->companyService->getCompanyWithRelations($company);
        $this->authorize('view', $model);

        return response()->json([
            'success' => true,
            'data' => new CompanyResource($model),
        ]);
    }

    /**
     * Met à jour une entreprise
     */
    public function update(UpdateCompanyRequest $request, int $company): JsonResponse
    {
        $model = Company::findOrFail($company);
        $this->authorize('update', $model);

        $model = $this->companyService->updateCompany($model, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Entreprise mise à jour avec succès.',
            'data' => new CompanyResource($model->load('settings')),
        ]);
    }

    /**
     * Active une entreprise (plateforme)
     */
    public function activate(int $company): JsonResponse
    {
        $model = Company::withoutTenancy()->findOrFail($company);
        $this->authorize('activate', $model);

        $this->companyService->activateCompany($model);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise activée avec succès.',
            'data' => new CompanyResource($model->load('settings')),
        ]);
    }

    /**
     * Suspend une entreprise (plateforme)
     */
    public function suspend(Request $request, int $company): JsonResponse
    {
        $model = Company::withoutTenancy()->findOrFail($company);
        $this->authorize('suspend', $model);

        $this->companyService->suspendCompany($model, $request->input('reason'));

        return response()->json([
            'success' => true,
            'message' => 'Entreprise suspendue avec succès.',
            'data' => new CompanyResource($model->load('settings')),
        ]);
    }

    /**
     * Réactive une entreprise suspendue (plateforme)
     */
    public function reactivate(int $company): JsonResponse
    {
        $model = Company::withoutTenancy()->findOrFail($company);
        $this->authorize('reactivate', $model);

        $this->companyService->reactivateCompany($model);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise réactivée avec succès.',
            'data' => new CompanyResource($model->load('settings')),
        ]);
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function stats(int $company): JsonResponse
    {
        $model = Company::findOrFail($company);
        $this->authorize('view', $model);

        $stats = $this->companyService->getCompanyStats($model->id);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Supprime une entreprise (plateforme)
     */
    public function destroy(int $company): JsonResponse
    {
        $model = Company::withoutTenancy()->findOrFail($company);
        $this->authorize('delete', $model);

        $this->companyService->deleteCompany($model);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise supprimée avec succès.',
        ]);
    }

    /**
     * Restaure une entreprise supprimée (plateforme)
     */
    public function restore(int $company): JsonResponse
    {
        $model = Company::withoutTenancy()->withTrashed()->findOrFail($company);
        $this->authorize('restore', $model);

        $restored = $this->companyService->restoreCompany($model->id);

        return response()->json([
            'success' => true,
            'message' => 'Entreprise restaurée avec succès.',
            'data' => new CompanyResource($restored->load('settings')),
        ]);
    }

    /**
     * Génère une invitation signée à usage unique pour rejoindre cette entreprise.
     */
    public function invite(Request $request, int $company): JsonResponse
    {
        $model = Company::findOrFail($company);
        $this->authorize('view', $model);
        $this->authorize('create', User::class);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        /** @var Role $role */
        $role = Role::findOrFail($validated['role_id']);
        $token = $this->authService->createInvitation($model, $validated['email'], $role);

        return response()->json([
            'success' => true,
            'message' => 'Invitation générée avec succès.',
            'data' => [
                'invitation_token' => $token,
                'email' => strtolower($validated['email']),
                'company_id' => $model->id,
                'role' => $role->name,
            ],
        ], 201);
    }
}
