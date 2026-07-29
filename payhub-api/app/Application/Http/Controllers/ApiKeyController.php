<?php

namespace App\Application\Http\Controllers;

use App\Domain\Identity\Services\ApiKeyService;
use Illuminate\Http\Request;

class ApiKeyController extends Controller
{
    public function __construct(private readonly ApiKeyService $apiKeyService)
    {
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->apiKeyService->createApiKey($request->user(), $data['name'] ?? 'default');

        return response()->json($result, 201);
    }
}
