<?php

/**
 * Requête de validation pour la création d'une règle de fraude
 */

namespace App\Application\Http\Requests\Fraud;

use App\Shared\Enums\FraudRuleAction;
use App\Shared\Enums\FraudRuleConditionType;
use App\Shared\Rules\MinorAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateFraudRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'condition_type' => ['required', 'string', Rule::in(array_column(FraudRuleConditionType::cases(), 'value'))],
            'condition_value' => ['required', 'array'],
            'condition_value.threshold' => [
                'required_if:condition_type,amount_threshold,high_velocity',
                'integer',
                Rule::when($this->input('condition_type') === FraudRuleConditionType::AMOUNT_THRESHOLD->value, [MinorAmount::nonNegative()], ['min:1']),
            ],
            'condition_value.currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'condition_value.values' => ['required_if:condition_type,ip_blacklist,email_blacklist,phone_blacklist', 'array'],
            'condition_value.values.*' => ['string'],
            'condition_value.max_attempts' => ['required_if:condition_type,multiple_attempts', 'integer', 'min:1'],
            'action' => ['required', 'string', Rule::in(array_column(FraudRuleAction::cases(), 'value'))],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de la règle est requis.',
            'condition_type.required' => 'Le type de condition est requis.',
            'condition_type.in' => 'Le type de condition n\'est pas valide.',
            'action.required' => 'L\'action est requise.',
            'action.in' => 'L\'action n\'est pas valide.',
            'condition_value.threshold.required_if' => 'Le seuil est requis pour ce type de condition.',
            'condition_value.threshold.min' => 'Le seuil doit être positif.',
            'condition_value.values.required_if' => 'La liste des valeurs est requise pour ce type de condition.',
            'condition_value.max_attempts.required_if' => 'Le nombre maximum de tentatives est requis.',
            'priority.min' => 'La priorité doit être positive.',
            'priority.max' => 'La priorité ne peut pas dépasser 100.',
        ];
    }
}
