<?php

/**
 * Requête de validation pour la mise à jour d'une entreprise
 */
namespace App\Application\Http\Requests\Merchant;

use App\Shared\Enums\CompanyStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyRequest extends FormRequest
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
        $companyId = $this->route('company') ?? $this->route('id');

        return [
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => ['sometimes', 'email', 'max:150', Rule::unique('companies')->ignore($companyId)],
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
        ];
    }

    /**
     * Messages d'erreur personnalisés
     */
    public function messages(): array
    {
        return [
            'email.email' => 'L\'email doit être valide.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'website.url' => 'Le site web doit être une URL valide.',
            'default_currency.size' => 'La devise doit être un code ISO à 3 caractères.',
            'timezone.in' => 'Le fuseau horaire n\'est pas valide.',
        ];
    }
}