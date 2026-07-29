<?php

namespace App\Domain\Developer\Services;

use App\Domain\Developer\Models\DeveloperApp;

class DeveloperAppService
{
    public function createApp(array $data): DeveloperApp
    {
        return DeveloperApp::create($data);
    }

    public function listApps(int $companyId)
    {
        return DeveloperApp::query()->where('company_id', $companyId)->get();
    }
}
