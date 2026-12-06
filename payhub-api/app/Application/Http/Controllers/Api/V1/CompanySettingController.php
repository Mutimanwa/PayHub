<?php

/**
 * Contrôleur de gestion des paramètres d'entreprise
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Merchant\UpdateCompanySettingsRequest;
use App\Application\Http\Resources\CompanySettingResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Services\CompanySettingService;
use Illuminate\Http\JsonResponse;

class CompanySettingController extends Controller
{
    public function __construct(
        private readonly CompanySettingService $settingService
    ) {}

    /**
     * Récupère les paramètres d'une entreprise
     */
    public function show(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $settings = $this->settingService->getSettings($company);

        return response()->json([
            'success' => true,
            'data' => new CompanySettingResource($settings->load('defaultProvider')),
        ]);
    }

    /**
     * Met à jour les paramètres d'une entreprise
     */
    public function update(UpdateCompanySettingsRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('update', $company);
        $settings = $this->settingService->updateSettings($company, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Paramètres mis à jour avec succès.',
            'data' => new CompanySettingResource($settings->load('defaultProvider')),
        ]);
    }

    /**
     * Active/désactive les notifications
     */
    public function toggleNotifications(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('update', $company);
        $settings = $this->settingService->getSettings($company);

        $enabled = ! $settings->notifications_enabled;
        $settings = $this->settingService->toggleNotifications($company, $enabled);

        return response()->json([
            'success' => true,
            'message' => $enabled ? 'Notifications activées.' : 'Notifications désactivées.',
            'data' => [
                'notifications_enabled' => $settings->notifications_enabled,
            ],
        ]);
    }
}
