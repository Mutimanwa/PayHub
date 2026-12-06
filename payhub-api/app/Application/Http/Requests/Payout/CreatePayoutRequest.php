<?php

/**
 * Requête de validation pour la création d'un retrait
 */

namespace App\Application\Http\Requests\Payout;

use App\Shared\Enums\PayoutMethod;
use App\Shared\Rules\MinorAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'payout_method' => ['required', 'string', Rule::in(array_column(PayoutMethod::cases(), 'value'))],
            'destination_details' => ['required', 'array'],
            'destination_details.bank_name' => ['required_if:payout_method,bank', 'string', 'max:100'],
            'destination_details.account_number' => ['required_if:payout_method,bank', 'string', 'max:50'],
            'destination_details.account_holder' => ['required_if:payout_method,bank', 'string', 'max:100'],
            'destination_details.iban' => ['required_if:payout_method,bank', 'string', 'max:34'],
            'destination_details.bic_swift' => ['required_if:payout_method,bank', 'string', 'max:11'],
            'destination_details.phone_number' => ['required_if:payout_method,mobile_money', 'string', 'max:50'],
            'destination_details.provider' => ['required_if:payout_method,mobile_money', 'string', 'max:50'],
            'destination_details.wallet_id' => ['required_if:payout_method,wallet', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Le montant est requis.',
            'amount.integer' => 'Le montant doit être un entier en unités mineures (flottants interdits).',
            'currency.size' => 'La devise doit être un code ISO à 3 caractères.',
            'payout_method.required' => 'La méthode de retrait est requise.',
            'payout_method.in' => 'La méthode de retrait n\'est pas valide.',
            'destination_details.required' => 'Les détails de destination sont requis.',
            'destination_details.bank_name.required_if' => 'Le nom de la banque est requis pour les virements bancaires.',
            'destination_details.account_number.required_if' => 'Le numéro de compte est requis pour les virements bancaires.',
            'destination_details.account_holder.required_if' => 'Le titulaire du compte est requis pour les virements bancaires.',
            'destination_details.iban.required_if' => 'L\'IBAN est requis pour les virements bancaires.',
            'destination_details.bic_swift.required_if' => 'Le BIC/SWIFT est requis pour les virements bancaires.',
            'destination_details.phone_number.required_if' => 'Le numéro de téléphone est requis pour Mobile Money.',
            'destination_details.provider.required_if' => 'Le fournisseur est requis pour Mobile Money.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'currency' => strtoupper($this->input('currency', 'EUR')),
        ]);
    }
}
