<?php

/**
 * Requête de validation pour les webhooks entrants des fournisseurs.
 * L'authentification cryptographique est garantie par VerifyWebhookSignatureMiddleware.
 */

namespace App\Application\Http\Requests\Webhook;

use Illuminate\Foundation\Http\FormRequest;

class ProviderWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Défense en profondeur : jamais traité si le middleware n'a pas validé la signature
        // (ou l'exception explicite fake/local).
        return $this->attributes->get('payhub_webhook_verified') === true
            || $this->attributes->get('payhub_webhook_unsigned_fake') === true;
    }

    public function rules(): array
    {
        return [
            'event' => ['required_without:type', 'nullable', 'string', 'max:100'],
            'type' => ['nullable', 'string', 'max:100'],
            'id' => ['nullable', 'string', 'max:191'],
            'event_id' => ['nullable', 'string', 'max:191'],
            'payload' => ['nullable', 'array'],
            'data' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'event.required_without' => 'Le type d\'événement (event ou type) est requis.',
        ];
    }
}
