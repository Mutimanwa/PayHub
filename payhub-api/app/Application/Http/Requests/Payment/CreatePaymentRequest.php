<?php

/**
 * Requête de validation pour la création d'un paiement.
 *
 * company_id provient du TenantContext (jamais d'un autre tenant), et
 * l'environnement d'un appel par clé API est verrouillé sur celui de la clé
 * (pk_test_ → sandbox, pk_live_ → production).
 */

namespace App\Application\Http\Requests\Payment;

use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $apiKey = app(TenantContext::class)->apiKey();
        $allowedEnvironments = $apiKey ? [$apiKey->environment] : ['sandbox', 'production'];

        return [
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'environment' => ['required', 'string', Rule::in($allowedEnvironments)],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
            'redirect_url' => ['nullable', 'string', 'url', 'max:255'],
            'callback_url' => ['nullable', 'string', 'url', 'max:255'],
            'metadata' => ['nullable', 'array'],
            'items' => ['nullable', 'array'],
            'items.*.name' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0'],
            'items.*.total_price' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'environment.in' => 'L\'environnement demandé ne correspond pas à celui de la clé API (pk_test_ → sandbox, pk_live_ → production).',
            'company_id.required' => 'Le contexte entreprise est requis.',
            'company_id.exists' => 'L\'entreprise spécifiée n\'existe pas.',
            'provider_id.exists' => 'Le fournisseur spécifié n\'existe pas.',
            'amount.required' => 'Le montant est requis.',
            'amount.min' => 'Le montant doit être supérieur à 0.',
            'currency.size' => 'La devise doit être un code ISO à 3 caractères.',
            'customer_email.email' => 'L\'email du client doit être valide.',
            'redirect_url.url' => 'L\'URL de redirection doit être valide.',
            'callback_url.url' => 'L\'URL de callback doit être valide.',
            'items.*.name.required_with' => 'Le nom de l\'article est requis.',
            'items.*.quantity.min' => 'La quantité doit être d\'au moins 1.',
            'items.*.unit_price.min' => 'Le prix unitaire doit être positif.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $tenant = app(TenantContext::class);
        $company = $tenant->company();
        $apiKey = $tenant->apiKey();

        $this->merge([
            'company_id' => $tenant->shouldScope() ? $tenant->companyId() : $this->input('company_id'),
            'currency' => strtoupper((string) $this->input('currency', $company->default_currency ?? 'EUR')),
            'environment' => $this->input('environment')
                ?? $apiKey->environment
                ?? PaymentEnvironment::SANDBOX->value,
        ]);
    }
}
