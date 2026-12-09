<?php

/**
 * Requête de validation pour la mise à jour des paramètres d'entreprise
 */

namespace App\Application\Http\Requests\Merchant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanySettingsRequest extends FormRequest
{
    /**
     * Détermine si l'utilisateur est autorisé à faire cette requête
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Règles de validation
     */
    public function rules(): array
    {
        return [
            'timezone' => ['nullable', 'string', Rule::in(timezone_identifiers_list())],
            'currency' => ['nullable', 'string', 'size:3'],
            'language' => ['nullable', 'string', Rule::in(['fr', 'en', 'es', 'pt', 'ar'])],
            'webhook_url' => ['nullable', 'string', 'url', 'max:255'],
            'callback_url' => ['nullable', 'string', 'url', 'max:255'],
            'default_provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'theme' => ['nullable', 'string', Rule::in(['light', 'dark', 'auto'])],
            'notifications_enabled' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Messages d'erreur personnalisés
     */
    public function messages(): array
    {
        return [
            'webhook_url.url' => 'L\'URL du webhook doit être valide.',
            'callback_url.url' => 'L\'URL de callback doit être valide.',
            'default_provider_id.exists' => 'Le fournisseur spécifié n\'existe pas.',
            'timezone.in' => 'Le fuseau horaire n\'est pas valide.',
            'language.in' => 'La langue n\'est pas supportée.',
            'theme.in' => 'Le thème n\'est pas supporté.',
        ];
    }
}
