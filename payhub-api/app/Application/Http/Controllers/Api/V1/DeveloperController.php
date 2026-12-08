<?php

/**
 * Contrôleur du portail développeur
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Services\DeveloperService;
use App\Domain\Merchant\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeveloperController extends Controller
{
    public function __construct(
        private readonly DeveloperService $developerService
    ) {}

    // ==================== Applications ====================

    /**
     * Liste les applications d'une entreprise
     */
    public function indexApps(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $apps = DeveloperApp::forCompany($companyId)->get();

        return response()->json([
            'success' => true,
            'data' => $apps,
        ]);
    }

    /**
     * Crée une application
     */
    public function storeApp(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'callback_url' => ['nullable', 'string', 'url', 'max:255'],
            'webhook_url' => ['nullable', 'string', 'url', 'max:255'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'blocked'])],
            'api_version' => ['nullable', 'string', 'max:10'],
            'metadata' => ['nullable', 'array'],
        ]);

        $app = $this->developerService->createApp($company, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Application créée avec succès.',
            'data' => $app,
        ], 201);
    }

    /**
     * Met à jour une application
     */
    public function updateApp(Request $request, int $companyId, int $appId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $app = DeveloperApp::where('company_id', $companyId)
            ->findOrFail($appId);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'callback_url' => ['nullable', 'string', 'url', 'max:255'],
            'webhook_url' => ['nullable', 'string', 'url', 'max:255'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive', 'blocked'])],
            'api_version' => ['nullable', 'string', 'max:10'],
            'metadata' => ['nullable', 'array'],
        ]);

        $app = $this->developerService->updateApp($app, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Application mise à jour avec succès.',
            'data' => $app,
        ]);
    }

    /**
     * Supprime une application
     */
    public function destroyApp(int $companyId, int $appId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $app = DeveloperApp::where('company_id', $companyId)
            ->findOrFail($appId);

        $app->delete();

        return response()->json([
            'success' => true,
            'message' => 'Application supprimée avec succès.',
        ]);
    }

    /**
     * Active une application
     */
    public function activateApp(int $companyId, int $appId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $app = DeveloperApp::where('company_id', $companyId)
            ->findOrFail($appId);

        $this->developerService->activateApp($app);

        return response()->json([
            'success' => true,
            'message' => 'Application activée avec succès.',
            'data' => $app,
        ]);
    }

    /**
     * Désactive une application
     */
    public function deactivateApp(int $companyId, int $appId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $app = DeveloperApp::where('company_id', $companyId)
            ->findOrFail($appId);

        $this->developerService->deactivateApp($app);

        return response()->json([
            'success' => true,
            'message' => 'Application désactivée avec succès.',
            'data' => $app,
        ]);
    }

    // ==================== Documentation ====================

    /**
     * Récupère la documentation API
     */
    public function docs(Request $request): JsonResponse
    {
        $version = $request->input('version', 'v1');
        $docs = $this->developerService->getApiDocumentation($version);

        return response()->json([
            'success' => true,
            'data' => $docs,
        ]);
    }

    /**
     * Récupère les SDK disponibles
     */
    public function sdks(): JsonResponse
    {
        $sdks = $this->developerService->getSdks();

        return response()->json([
            'success' => true,
            'data' => $sdks,
        ]);
    }

    // ==================== Statistiques ====================

    /**
     * Récupère les statistiques des applications
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->developerService->getStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }
}
