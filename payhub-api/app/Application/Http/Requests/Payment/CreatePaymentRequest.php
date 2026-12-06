<?php

declare(strict_types=1);

/**
 * Requête de validation pour la création d'un paiement (M2 — unités mineures entières).
 *
 * - amount : entier strict en unités mineures (10 000 BIF → 10000 ; 10,00 USD → 1000).
 *   Tout flottant (10.5, 100.0, "10.00", "1e3") est rejeté.
 * - Idempotency-Key : en-tête HTTP (convention Stripe) ou champ idempotency_key.
 * - company_id provient du TenantContext ; l'environnement est verrouillé sur celui de la clé API.
 */

namespace App\Application\Http\Requests\Payment;

use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Rules\MinorAmount;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CreatePaymentRequest',
    required: ['amount'],
    properties: [
        new OA\Property(property: 'amount', type: 'integer', minimum: 1, example: 10000, description: 'Montant en unités mineures entières : 10000 = 10 000 BIF ; 1000 = 10,00 USD/EUR. Flottants interdits.'),
        new OA\Property(property: 'currency', type: 'string', minLength: 3, maxLength: 3, example: 'BIF', description: 'Code devise ISO 4217 (BIF = 0 décimale, USD/EUR = 2).'),
        new OA\Property(property: 'environment', type: 'string', enum: ['sandbox', 'production'], example: 'sandbox'),
        new OA\Property(property: 'provider_id', type: 'integer', nullable: true),
        new OA\Property(property: 'payment_method_id', type: 'integer', nullable: true),
        new OA\Property(property: 'customer_name', type: 'string', maxLength: 150, nullable: true),
        new OA\Property(property: 'customer_email', type: 'string', format: 'email', nullable: true),
        new OA\Property(property: 'customer_phone', type: 'string', maxLength: 50, nullable: true),
        new OA\Property(property: 'external_reference', type: 'string', maxLength: 100, nullable: true),
        new OA\Property(property: 'idempotency_key', type: 'string', maxLength: 255, nullable: true, description: 'Clé d\'idempotence (ou en-tête Idempotency-Key). Même charge utile → 200 Idempotent-Replay: true ; charge différente → 409 Conflict.'),
        new OA\Property(property: 'redirect_url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'callback_url', type: 'string', format: 'uri', nullable: true),
        new OA\Property(property: 'metadata', type: 'object', nullable: true),
    ]
)]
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
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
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
            'items.*.unit_price' => ['required_with:items', 'integer', MinorAmount::nonNegative()],
            'items.*.total_price' => ['nullable', 'integer', MinorAmount::nonNegative()],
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
            'amount.integer' => 'Le montant doit être un entier en unités mineures (ex. 10000 pour 10 000 BIF ou 1000 pour 10,00 USD).',
            'currency.regex' => 'La devise doit être un code ISO 4217 à 3 lettres majuscules (ex. BIF, USD, EUR).',
            'customer_email.email' => 'L\'email du client doit être valide.',
            'redirect_url.url' => 'L\'URL de redirection doit être valide.',
            'callback_url.url' => 'L\'URL de callback doit être valide.',
            'items.*.name.required_with' => 'Le nom de l\'article est requis.',
            'items.*.quantity.min' => 'La quantité doit être d\'au moins 1.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $tenant = app(TenantContext::class);
        $company = $tenant->company();
        $apiKey = $tenant->apiKey();

        $headerKey = $this->headers->get('Idempotency-Key');
        $bodyKey = $this->input('idempotency_key');

        $this->merge([
            'company_id' => $tenant->shouldScope() ? $tenant->companyId() : $this->input('company_id'),
            'currency' => strtoupper(trim((string) $this->input('currency', $company->default_currency ?? 'EUR'))),
            'environment' => $this->input('environment')
                ?? $apiKey->environment
                ?? PaymentEnvironment::SANDBOX->value,
            'idempotency_key' => $bodyKey ?? ($headerKey !== null ? trim($headerKey) : null),
        ]);
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $headerKey = $this->headers->get('Idempotency-Key');
            $bodyKey = $this->json('idempotency_key');

            if ($headerKey !== null && is_string($bodyKey) && trim($headerKey) !== trim($bodyKey)) {
                $validator->errors()->add(
                    'idempotency_key',
                    'L\'en-tête Idempotency-Key et le champ idempotency_key doivent être identiques.'
                );
            }
        });
    }
}
