<?php

/**
 * Requête de validation pour la création d'un remboursement
 */

namespace App\Application\Http\Requests\Refund;

use App\Shared\Rules\MinorAmount;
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
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'reason' => ['nullable', 'string', 'max:500'],
            'process' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Le montant est requis.',
            'amount.integer' => 'Le montant doit être un entier en unités mineures (flottants interdits).',
            'reason.max' => 'La raison ne peut pas dépasser 500 caractères.',
        ];
    }
}
