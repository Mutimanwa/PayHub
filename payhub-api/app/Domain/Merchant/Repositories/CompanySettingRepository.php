<?php

/**
 * Repository pour les paramètres d'entreprise
 */

namespace App\Domain\Merchant\Repositories;

use App\Domain\Merchant\Models\CompanySetting;

class CompanySettingRepository
{
    /**
     * Récupère les paramètres d'une entreprise
     */
    public function getByCompanyId(int $companyId): ?CompanySetting
    {
        return CompanySetting::where('company_id', $companyId)->first();
    }

    /**
     * Crée ou met à jour les paramètres
     */
    public function updateOrCreate(int $companyId, array $data): CompanySetting
    {
        return CompanySetting::updateOrCreate(
            ['company_id' => $companyId],
            $data
        );
    }

    /**
     * Met à jour les paramètres
     */
    public function update(CompanySetting $setting, array $data): CompanySetting
    {
        $setting->fill($data);
        $setting->save();

        return $setting;
    }
}
