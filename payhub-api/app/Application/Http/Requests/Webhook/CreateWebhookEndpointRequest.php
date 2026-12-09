<?php

/**
 * Requête de validation pour la création d'un endpoint webhook
 */

namespace App\Application\Http\Requests\Webhook;

use Illuminate\Foundation\Http\FormRequest;

class CreateWebhookEndpointRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'url' => ['required', 'string', 'url', 'max:255'],
            'secret' => ['nullable', 'string', 'min:16'],
            'environment' => ['nullable', 'string', 'in:sandbox,production'],
            'events' => ['nullable', 'array'],
            'events.*' => ['string'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'url.required' => 'L\'URL du webhook est requise.',
            'url.url' => 'L\'URL doit être valide.',
            'secret.min' => 'Le secret doit faire au moins 16 caractères.',
            'environment.in' => 'L\'environnement doit être "sandbox" ou "production".',
        ];
    }
}
