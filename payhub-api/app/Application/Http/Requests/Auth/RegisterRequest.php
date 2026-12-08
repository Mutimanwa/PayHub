<?php

/**
 * Requête de validation pour l'inscription publique (onboarding marchand).
 *
 * Les champs privilégiés (role_id, company_id, status…) sont explicitement
 * interdits : un client ne choisit jamais son rôle ni une entreprise existante.
 */

namespace App\Application\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:50'],

            // Onboarding : création d'entreprise OU invitation signée à usage unique.
            'company_name' => ['nullable', 'string', 'max:150'],
            'company_email' => ['nullable', 'email', 'max:150', 'unique:companies,email'],
            'default_currency' => ['nullable', 'string', 'size:3'],
            'country' => ['nullable', 'string', 'max:100'],
            'invitation_token' => ['nullable', 'string', 'max:512'],

            // Anti-élévation de privilèges : rejet explicite (422) de tout champ réservé.
            'role_id' => ['prohibited'],
            'company_id' => ['prohibited'],
            'role' => ['prohibited'],
            'status' => ['prohibited'],
            'is_admin' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'first_name.required' => 'Le prénom est requis.',
            'last_name.required' => 'Le nom est requis.',
            'email.required' => 'L\'email est requis.',
            'email.email' => 'L\'email doit être valide.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'password.required' => 'Le mot de passe est requis.',
            'password.min' => 'Le mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
            'company_email.unique' => 'Cet email est déjà utilisé par une autre entreprise.',
            'role_id.prohibited' => 'Le rôle ne peut pas être choisi à l\'inscription.',
            'company_id.prohibited' => 'Le rattachement à une entreprise existante requiert une invitation.',
            'role.prohibited' => 'Le rôle ne peut pas être choisi à l\'inscription.',
            'status.prohibited' => 'Le statut du compte ne peut pas être choisi à l\'inscription.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('default_currency')) {
            $this->merge(['default_currency' => strtoupper((string) $this->input('default_currency'))]);
        }
    }
}
