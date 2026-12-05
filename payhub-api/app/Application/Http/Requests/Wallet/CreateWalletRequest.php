<?php

/**
 * Requête de validation pour la création d'un portefeuille
 */

namespace App\Application\Http\Requests\Wallet;

use Illuminate\Foundation\Http\FormRequest;

class CreateWalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'size:3'],
            'balance' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'in:active,frozen,closed'],
        ];
    }

    public function messages(): array
    {
        return [
            'currency.required' => 'La devise est requise.',
            'currency.size' => 'La devise doit être un code ISO à 3 caractères.',
            'balance.min' => 'Le solde initial doit être positif.',
            'status.in' => 'Le statut n\'est pas valide.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => strtoupper($this->input('currency', 'EUR')),
        ]);
    }
}
