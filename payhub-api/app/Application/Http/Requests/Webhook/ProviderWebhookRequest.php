<?php

/**
 * Requête de validation pour les webhooks entrants des fournisseurs
 */

namespace App\Application\Http\Requests\Webhook;

use Illuminate\Foundation\Http\FormRequest;

class ProviderWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'event' => ['required', 'string'],
            'payload' => ['required', 'array'],
            'signature' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'event.required' => 'L\'événement est requis.',
            'payload.required' => 'Le payload est requis.',
        ];
    }
}
