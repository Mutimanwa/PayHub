<?php

namespace App\Domain\Provider\Services;

use App\Domain\Provider\Models\Provider;
use Illuminate\Support\Str;

class ProviderService
{
    public function createProvider(array $data): Provider
    {
        $data['slug'] = $data['slug'] ?? Str::slug($data['name']);

        return Provider::create($data);
    }

    public function listProviders()
    {
        return Provider::query()->where('status', 'active')->get();
    }
}
