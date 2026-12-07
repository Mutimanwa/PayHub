<?php

/**
 * Service de gestion des intentions de paiement
 * Gère la création, la confirmation et l'annulation des intentions
 */

namespace App\Domain\PaymentIntent\Services;

use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Domain\PaymentIntent\Repositories\PaymentIntentRepository;
use App\Domain\Provider\Services\CompanyProviderService;
use App\Shared\Database\Transactions;
use App\Shared\Enums\PaymentIntentStatus;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Rules\MinorAmount;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentIntentService
{
    public function __construct(
        private readonly PaymentIntentRepository $paymentIntentRepository,
        private readonly PaymentEngineService $paymentEngineService,
        private readonly CompanyProviderService $companyProviderService
    ) {}

    /**
     * Crée une nouvelle intention de paiement
     */
    public function createIntent(Company $company, array $data): PaymentIntent
    {
        return Transactions::run(function () use ($company, $data) {
            // Valider les données
            $validated = $this->validateIntentData($data);

            // Déterminer le fournisseur
            $providerId = $validated['provider_id'] ?? null;
            $companyProvider = null;

            if ($providerId) {
                $companyProvider = $this->companyProviderService->getCompanyProvider($company, $providerId);
                if (! $companyProvider || ! $companyProvider->isActive()) {
                    throw ValidationException::withMessages([
                        'provider_id' => ['Ce fournisseur n\'est pas disponible pour cette entreprise.'],
                    ]);
                }
            } else {
                $companyProvider = $this->companyProviderService->getPreferredProvider($company);
                if (! $companyProvider) {
                    throw ValidationException::withMessages([
                        'provider' => ['Aucun fournisseur disponible pour cette entreprise.'],
                    ]);
                }
                $validated['provider_id'] = $companyProvider->provider_id;
            }

            // Créer l'intention
            $intentData = [
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'provider_id' => $validated['provider_id'],
                'amount' => $validated['amount'],
                'currency' => $validated['currency'] ?? $company->default_currency ?? 'EUR',
                'status' => PaymentIntentStatus::CREATED->value,
                'payment_method_types' => $validated['payment_method_types'] ?? ['card'],
                'metadata' => $validated['metadata'] ?? null,
                'expires_at' => $validated['expires_at'] ?? now()->addMinutes(30),
            ];

            $intent = $this->paymentIntentRepository->create($intentData);

            // Générer le secret client
            $clientSecret = $intent->generateClientSecret();

            // TODO: Appeler le fournisseur pour créer l'intention
            // $providerIntent = $this->providerManager->createIntent($intent);
            // $intent->provider_intent_id = $providerIntent['id'];
            // $intent->save();

            // TODO: Déclencher l'événement PaymentIntentCreated

            return $intent;
        });
    }

    /**
     * Valide les données de l'intention
     */
    private function validateIntentData(array $data): array
    {
        $rules = [
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'payment_method_types' => ['nullable', 'array'],
            'payment_method_types.*' => ['string'],
            'metadata' => ['nullable', 'array'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];

        $validator = validator($data, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * Récupère une intention de paiement
     */
    public function getIntent(string $uuid): ?PaymentIntent
    {
        $intent = $this->paymentIntentRepository->findByUuid($uuid);

        if (! $intent) {
            return null;
        }

        // Vérifier si l'intention a expiré
        if ($intent->isExpired() && ! $intent->status->isFinal()) {
            $intent->markAsExpired();
            $intent->refresh();
        }

        return $intent;
    }

    /**
     * Valide une intention de paiement
     */
    public function validateIntent(string $uuid, string $clientSecret): array
    {
        $intent = $this->getIntent($uuid);

        if (! $intent) {
            return [
                'valid' => false,
                'error' => 'Intention de paiement introuvable.',
            ];
        }

        if ($intent->client_secret !== $clientSecret) {
            return [
                'valid' => false,
                'error' => 'Secret client invalide.',
            ];
        }

        if (! $intent->isValid()) {
            return [
                'valid' => false,
                'error' => 'Cette intention de paiement n\'est plus valide.',
                'status' => $intent->status_label,
            ];
        }

        return [
            'valid' => true,
            'intent' => $intent,
        ];
    }

    /**
     * Confirme une intention de paiement
     */
    public function confirmIntent(string $uuid, string $clientSecret, array $paymentData): array
    {
        $validation = $this->validateIntent($uuid, $clientSecret);

        if (! $validation['valid']) {
            return [
                'success' => false,
                'error' => $validation['error'],
                'status' => $validation['status'] ?? null,
            ];
        }

        $intent = $validation['intent'];

        // 1. Verrouiller l'intention et créer le paiement local en transaction courte (aucun réseau).
        $prepared = Transactions::run(function () use ($intent, $paymentData): array {
            $locked = PaymentIntent::withoutTenancy()
                ->whereKey($intent->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->payment_id !== null && in_array($locked->status, [PaymentIntentStatus::PROCESSING, PaymentIntentStatus::SUCCEEDED], true)) {
                $existingPayment = Payment::withoutTenancy()->find((int) $locked->payment_id);
                if ($existingPayment !== null) {
                    return ['intent' => $locked, 'payment' => $existingPayment, 'existing' => true];
                }
            }

            if (! $locked->canBeConfirmed()) {
                return ['error' => true, 'intent' => $locked];
            }

            $locked->status = PaymentIntentStatus::PROCESSING;
            $locked->save();

            $payment = $this->paymentEngineService->createPayment([
                'company_id' => $locked->company_id,
                'provider_id' => $locked->provider_id,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'metadata' => [
                    'payment_intent_uuid' => $locked->uuid,
                    'payment_intent_id' => $locked->id,
                ],
                ...$paymentData,
            ]);

            $locked->update(['payment_id' => $payment->id]);

            return ['intent' => $locked, 'payment' => $payment, 'existing' => false];
        });

        if (isset($prepared['error'])) {
            return [
                'success' => false,
                'error' => 'Cette intention ne peut pas être confirmée.',
                'status' => $prepared['intent']->status_label,
            ];
        }

        /** @var PaymentIntent $intent */
        $intent = $prepared['intent'];
        /** @var Payment $payment */
        $payment = $prepared['payment'];

        // 2. Initiation PSP HORS transaction SQL (M3).
        try {
            $result = $this->paymentEngineService->processPayment($payment);
        } catch (PaymentProviderException $e) {
            $intent->markAsFailed($e->getMessage());

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'status' => $intent->status_label,
                'payment' => $payment,
            ];
        }

        $intent->update(['provider_intent_id' => $result->provider_transaction_id]);

        if ($result->status === PaymentStatus::SUCCESS) {
            $intent->markAsConfirmed((int) $result->id);

            return [
                'success' => true,
                'pending' => false,
                'payment' => $result,
                'intent' => $intent->refresh(),
            ];
        }

        if ($result->status === PaymentStatus::FAILED) {
            $intent->markAsFailed('Le paiement a été refusé par le fournisseur.');

            return [
                'success' => false,
                'error' => 'Le paiement a été refusé par le fournisseur.',
                'status' => $intent->status_label,
                'payment' => $result,
            ];
        }

        // 3. PENDING / PROCESSING : attente d'action client ou de webhook PSP (PAS un échec).
        return [
            'success' => true,
            'pending' => true,
            'payment' => $result,
            'intent' => $intent->refresh(),
            'payment_action' => $result->metadata['_gateway_action'] ?? null,
        ];
    }

    /**
     * Annule une intention de paiement
     */
    public function cancelIntent(string $uuid, string $clientSecret, ?string $reason = null): array
    {
        $intent = $this->getIntent($uuid);

        if (! $intent) {
            return [
                'success' => false,
                'error' => 'Intention de paiement introuvable.',
            ];
        }

        if ($intent->client_secret !== $clientSecret) {
            return [
                'success' => false,
                'error' => 'Secret client invalide.',
            ];
        }

        if (! $intent->canBeCancelled()) {
            return [
                'success' => false,
                'error' => 'Cette intention ne peut pas être annulée.',
                'status' => $intent->status_label,
            ];
        }

        $intent->markAsCancelled($reason);

        // TODO: Appeler le fournisseur pour annuler l'intention
        // $this->providerManager->cancelIntent($intent);

        return [
            'success' => true,
            'message' => 'Intention de paiement annulée avec succès.',
            'intent' => $intent,
        ];
    }

    /**
     * Nettoie les intentions expirées
     */
    public function cleanupExpiredIntents(): int
    {
        $intents = $this->paymentIntentRepository->getExpiredIntents();
        $count = 0;

        foreach ($intents as $intent) {
            $intent->markAsExpired();
            $count++;
        }

        return $count;
    }

    /**
     * Récupère les statistiques des intentions
     */
    public function getStats(int $companyId): array
    {
        return $this->paymentIntentRepository->getStats($companyId);
    }
}
