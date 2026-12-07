<?php

/**
 * Requête de validation pour la création d'une clé API
 */

namespace App\Application\Http\Requests\ApiKey;

use App\Shared\Enums\ApiKeyEnvironment;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateApiKeyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'name' => ['nullable', 'string', 'max:100'],
            'environment' => ['nullable', 'string', Rule::enum(ApiKeyEnvironment::class)],
            'ip_whitelist' => ['nullable', 'array', 'max:50'],
            'ip_whitelist.*' => ['ip'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [
                'string',
                Rule::in(array_merge(['*'], array_column(PermissionEnum::cases(), 'value'))),
            ],
            'rate_limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
