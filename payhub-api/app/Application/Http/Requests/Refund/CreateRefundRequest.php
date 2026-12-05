<?php

/**
 * Requête de validation pour la création d'un remboursement
 */

namespace App\Application\Http\Requests\Refund;

use Illuminate\Foundation\Http\FormRequest;

class CreateRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Le montant est requis.',
            'amount.min' => 'Le montant doit être supérieur à 0.',
            'reason.max' => 'La raison ne peut pas dépasser 500 caractères.',
        ];
    }
}
