<?php

/**
 * Requête de validation pour la création d'une règle de frais
 */

namespace App\Application\Http\Requests\Fee;

use App\Shared\Enums\FeeType;
use App\Shared\Rules\MinorAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateFeeRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'fee_type' => ['required', 'string', Rule::in(array_column(FeeType::cases(), 'value'))],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
            'payment_method' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'fixed_amount' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'min_amount' => ['nullable', 'integer', MinorAmount::nonNegative()],
            'max_amount' => ['nullable', 'integer', MinorAmount::nonNegative(), 'gte:min_amount'],
            'priority' => ['nullable', 'integer', 'min:-1000', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('currency')) {
            $this->merge(['currency' => strtoupper(trim((string) $this->input('currency')))]);
        }
    }

    public function messages(): array
    {
        return [
            'fee_type.required' => 'Le type de frais est requis.',
            'fee_type.in' => 'Le type de frais n\'est pas valide.',
            'percentage.required' => 'Le pourcentage est requis.',
            'percentage.min' => 'Le pourcentage doit être positif.',
            'percentage.max' => 'Le pourcentage ne peut pas dépasser 100%.',
            'fixed_amount.min' => 'Le montant fixe doit être positif.',
            'min_amount.min' => 'Le montant minimum doit être positif.',
            'max_amount.min' => 'Le montant maximum doit être positif.',
            'provider_id.exists' => 'Le fournisseur spécifié n\'existe pas.',
        ];
    }
}
