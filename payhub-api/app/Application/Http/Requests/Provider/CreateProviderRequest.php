<?php

/**
 * Requête de validation pour la création d'un fournisseur
 */

namespace App\Application\Http\Requests\Provider;

use App\Shared\Enums\ProviderStatus;
use App\Shared\Enums\ProviderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:100', 'unique:providers'],
            'type' => ['required', 'string', Rule::in(array_column(ProviderType::cases(), 'value'))],
            'supports_refund' => ['nullable', 'boolean'],
            'supports_webhook' => ['nullable', 'boolean'],
            'supports_recurring' => ['nullable', 'boolean'],
            'config_schema' => ['nullable', 'array'],
            'logo_url' => ['nullable', 'string', 'url', 'max:255'],
            'docs_url' => ['nullable', 'string', 'url', 'max:255'],
            'support_email' => ['nullable', 'email', 'max:150'],
            'priority' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'string', Rule::in(array_column(ProviderStatus::cases(), 'value'))],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du fournisseur est requis.',
            'type.required' => 'Le type de fournisseur est requis.',
            'type.in' => 'Le type de fournisseur n\'est pas valide.',
            'slug.unique' => 'Ce slug est déjà utilisé.',
            'logo_url.url' => 'Le logo doit être une URL valide.',
            'docs_url.url' => 'La documentation doit être une URL valide.',
            'support_email.email' => 'L\'email de support doit être valide.',
            'status.in' => 'Le statut n\'est pas valide.',
        ];
    }
}
