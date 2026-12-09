<?php

/**
 * Requête de validation pour la configuration d'un fournisseur
 */

namespace App\Application\Http\Requests\Provider;

use Illuminate\Foundation\Http\FormRequest;

class ConfigureCompanyProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'credentials' => ['nullable', 'array'],
            'credentials.client_id' => ['nullable', 'string'],
            'credentials.client_secret' => ['nullable', 'string'],
            'credentials.api_key' => ['nullable', 'string'],
            'credentials.api_secret' => ['nullable', 'string'],
            'credentials.webhook_secret' => ['nullable', 'string'],
            'credentials.merchant_id' => ['nullable', 'string'],
            'mode' => ['nullable', 'string', 'in:sandbox,production'],
            'status' => ['nullable', 'string', 'in:active,inactive'],
            'priority' => ['nullable', 'integer', 'min:0'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'mode.in' => 'Le mode doit être "sandbox" ou "production".',
            'status.in' => 'Le statut doit être "active" ou "inactive".',
            'priority.min' => 'La priorité doit être un nombre positif.',
        ];
    }
}
