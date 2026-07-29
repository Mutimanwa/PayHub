<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\User;
use Illuminate\Support\Str;

class ApiKeyService
{
    public function createApiKey(User $user, string $name = 'default'): array
    {
        $plainTextToken = Str::random(32);

        $user->tokens()->create([
            'name' => $name,
            'token' => hash('sha256', $plainTextToken),
            'abilities' => ['*'],
        ]);

        return [
            'name' => $name,
            'token' => $plainTextToken,
        ];
    }
}
