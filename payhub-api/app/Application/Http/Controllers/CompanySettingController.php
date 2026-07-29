<?php

namespace App\Application\Http\Controllers;

use App\Domain\Merchant\Services\CompanySettingService;
use Illuminate\Http\Request;

class CompanySettingController extends Controller
{
    public function __construct(private readonly CompanySettingService $settingService)
    {
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'timezone' => ['nullable', 'string', 'max:50'],
            'currency' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'string', 'max:10'],
            'webhook_url' => ['nullable', 'url'],
            'callback_url' => ['nullable', 'url'],
            'theme' => ['nullable', 'string', 'max:50'],
            'notifications_enabled' => ['nullable', 'boolean'],
        ]);

        $settings = $this->settingService->saveSettings($companyId, $data);

        return response()->json(['settings' => $settings], 201);
    }
}
