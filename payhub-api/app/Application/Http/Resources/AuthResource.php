<?php

/**
 * Resource pour l'authentification
 */

namespace App\Application\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthResource extends JsonResource
{
    protected $tokens;

    public function __construct($resource, $tokens = null)
    {
        parent::__construct($resource);
        $this->tokens = $tokens;
    }

    public function toArray(Request $request): array
    {
        return [
            'user' => new UserResource($this->resource),
            'tokens' => $this->when($this->tokens, function () {
                return [
                    'access_token' => $this->tokens['access_token'] ?? null,
                    'token_type' => $this->tokens['token_type'] ?? 'Bearer',
                    'expires_in' => $this->tokens['expires_in'] ?? null,
                    'refresh_token' => $this->tokens['refresh_token'] ?? null,
                    'refresh_token_expires_in' => $this->tokens['refresh_token_expires_in'] ?? null,
                ];
            }),
        ];
    }
}
