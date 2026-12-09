<?php

/**
 * Service de gestion des paramètres d'entreprise
 */

namespace App\Domain\Merchant\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanySetting;
use App\Domain\Merchant\Repositories\CompanySettingRepository;

class CompanySettingService
{
    public function __construct(
        private readonly CompanySettingRepository $settingRepository
    ) {}

    /**
     * Récupère les paramètres d'une entreprise
     */
    public function getSettings(Company $company): CompanySetting
    {
        $settings = $this->settingRepository->getByCompanyId($company->id);

        if (! $settings) {
            // Créer des paramètres par défaut
            $settings = $this->settingRepository->updateOrCreate($company->id, [
                'timezone' => config('app.timezone'),
                'currency' => $company->default_currency ?? 'EUR',
                'language' => config('app.locale'),
                'notifications_enabled' => true,
            ]);
        }

        return $settings;
    }

    /**
     * Met à jour les paramètres d'une entreprise
     */
    public function updateSettings(Company $company, array $data): CompanySetting
    {
        // Valider les données
        $validated = $this->validateSettings($data);

        // Mettre à jour les paramètres
        $settings = $this->settingRepository->updateOrCreate($company->id, $validated);

        // Si la devise par défaut change, mettre à jour l'entreprise
        if (isset($validated['currency']) && $validated['currency'] !== $company->default_currency) {
            $company->update(['default_currency' => $validated['currency']]);
        }

        return $settings;
    }

    /**
     * Valide les paramètres
     */
    private function validateSettings(array $data): array
    {
        $validated = [];

        if (isset($data['timezone']) && in_array($data['timezone'], timezone_identifiers_list())) {
            $validated['timezone'] = $data['timezone'];
        }

        if (isset($data['currency']) && strlen($data['currency']) === 3) {
            $validated['currency'] = strtoupper($data['currency']);
        }

        if (isset($data['language']) && in_array($data['language'], ['fr', 'en', 'es', 'pt', 'ar'])) {
            $validated['language'] = $data['language'];
        }

        if (isset($data['webhook_url']) && filter_var($data['webhook_url'], FILTER_VALIDATE_URL)) {
            $validated['webhook_url'] = $data['webhook_url'];
        }

        if (isset($data['callback_url']) && filter_var($data['callback_url'], FILTER_VALIDATE_URL)) {
            $validated['callback_url'] = $data['callback_url'];
        }

        if (isset($data['theme']) && in_array($data['theme'], ['light', 'dark', 'auto'])) {
            $validated['theme'] = $data['theme'];
        }

        if (isset($data['notifications_enabled'])) {
            $validated['notifications_enabled'] = (bool) $data['notifications_enabled'];
        }

        if (isset($data['default_provider_id'])) {
            $validated['default_provider_id'] = $data['default_provider_id'];
        }

        return $validated;
    }

    /**
     * Active ou désactive les notifications
     */
    public function toggleNotifications(Company $company, bool $enabled): CompanySetting
    {
        $settings = $this->getSettings($company);
        $settings->update(['notifications_enabled' => $enabled]);

        return $settings;
    }

    /**
     * Récupère l'URL de webhook configurée
     */
    public function getWebhookUrl(Company $company): ?string
    {
        $settings = $this->getSettings($company);

        return $settings->webhook_url;
    }
}
