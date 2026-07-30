<?php

/**
 * Requête de validation pour la création d'une entreprise
 */
namespace App\Application\Http\Requests\Merchant;

use App\Shared\Enums\CompanyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCompanyRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:companies'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'string', 'max:255', 'url'],
            'logo' => ['nullable', 'string', 'max:255'],
            'default_currency' => ['nullable', 'string', 'size:3'],
            'timezone' => ['nullable', 'string', Rule::in(timezone_identifiers_list())],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'string', Rule::in(['pending', 'active', 'inactive', 'suspended'])],
            'language' => ['nullable', 'string', Rule::in(['fr', 'en', 'es', 'pt', 'ar'])],
        ];
    }

    /**
     * Messages d'erreur personnalisés
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de l\'entreprise est requis.',
            'email.required' => 'L\'email de l\'entreprise est requis.',
            'email.email' => 'L\'email doit être valide.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'website.url' => 'Le site web doit être une URL valide.',
            'default_currency.size' => 'La devise doit être un code ISO à 3 caractères.',
            'timezone.in' => 'Le fuseau horaire n\'est pas valide.',
            'language.in' => 'La langue n\'est pas supportée.',
        ];
    }

    /**
     * Prépare les données pour la validation
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'default_currency' => strtoupper($this->input('default_currency', 'EUR')),
        ]);
    }
}