<?php

namespace App\Application\Http\Controllers;

use App\Domain\Developer\Services\DeveloperAppService;
use Illuminate\Http\Request;

class DeveloperAppController extends Controller
{
    public function __construct(private readonly DeveloperAppService $developerAppService)
    {
    }

    public function index(int $companyId)
    {
        return response()->json($this->developerAppService->listApps($companyId));
    }

    public function store(Request $request, int $companyId)
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'callback_url' => ['nullable', 'url'],
            'status' => ['nullable', 'string'],
        ]);

        $data['company_id'] = $companyId;
        $app = $this->developerAppService->createApp($data);

        return response()->json(['developer_app' => $app], 201);
    }
}
