<?php

/**
 * Requête de validation pour la création d'un abonnement
 */

namespace App\Application\Http\Requests\Subscription;

use App\Shared\Enums\SubscriptionInterval;
use App\Shared\Rules\MinorAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'string', 'max:255'],
            'plan_id' => ['required', 'string', 'max:255'],
            'plan_name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'interval' => ['required', 'string', Rule::in(array_column(SubscriptionInterval::cases(), 'value'))],
            'interval_count' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'metadata' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'L\'ID du client est requis.',
            'plan_id.required' => 'L\'ID du plan est requis.',
            'amount.required' => 'Le montant est requis.',
            'amount.integer' => 'Le montant doit être un entier en unités mineures (flottants interdits).',
            'currency.size' => 'La devise doit être un code ISO à 3 caractères.',
            'interval.required' => 'L\'intervalle de facturation est requis.',
            'interval.in' => 'L\'intervalle n\'est pas valide.',
            'interval_count.min' => 'Le nombre d\'intervalles doit être d\'au moins 1.',
            'trial_days.min' => 'La période d\'essai doit être positive.',
            'customer_email.email' => 'L\'email du client doit être valide.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => strtoupper($this->input('currency', 'EUR')),
            'trial_days' => (int) $this->input('trial_days', 0),
            'interval_count' => (int) $this->input('interval_count', 1),
        ]);
    }
}
