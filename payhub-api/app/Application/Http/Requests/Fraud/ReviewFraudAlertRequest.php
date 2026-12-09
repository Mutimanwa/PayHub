<?php

/**
 * Requête de validation pour la revue d'une alerte de fraude
 */

namespace App\Application\Http\Requests\Fraud;

use App\Shared\Enums\FraudAlertStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewFraudAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(array_column(FraudAlertStatus::cases(), 'value'))],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => 'Le statut est requis.',
            'status.in' => 'Le statut n\'est pas valide.',
            'comment.max' => 'Le commentaire ne peut pas dépasser 500 caractères.',
        ];
    }
}
