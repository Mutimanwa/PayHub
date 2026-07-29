<?php

namespace App\Application\Http\Controllers;

use App\Domain\Provider\Services\ProviderService;
use Illuminate\Http\Request;

class ProviderController extends Controller
{
    public function __construct(private readonly ProviderService $providerService)
    {
    }

    public function index()
    {
        return response()->json($this->providerService->listProviders());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'string'],
            'status' => ['nullable', 'string'],
        ]);

        $provider = $this->providerService->createProvider($data);

        return response()->json(['provider' => $provider], 201);
    }
}
