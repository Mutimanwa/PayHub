<?php

namespace App\Domain\Merchant\Services;

use App\Domain\Merchant\Models\CompanySetting;

class CompanySettingService
{
    public function saveSettings(int $companyId, array $data): CompanySetting
    {
        $settings = CompanySetting::firstOrNew(['company_id' => $companyId]);
        $settings->fill($data);
        $settings->save();

        return $settings;
    }
}
