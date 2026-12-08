<?php

/**
 * Service de gestion des sessions de checkout
 * Crée et gère les liens de paiement
 */

namespace App\Domain\Checkout\Services;

use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Checkout\Repositories\CheckoutRepository;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Shared\Database\Transactions;
use App\Shared\Enums\CheckoutStatus;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Rules\MinorAmount;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutSessionService
{
    public function __construct(
        private readonly CheckoutRepository $checkoutRepository,
        private readonly PaymentEngineService $paymentEngineService
    ) {}

    /**
     * Crée une nouvelle session de checkout
     */
    public function createSession(Company $company, array $data): CheckoutSession
    {
        return Transactions::run(function () use ($company, $data) {
            // Valider les données
            $validated = $this->validateSessionData($data);

            // Générer le token
            $token = $this->generateUniqueToken();

            // Créer le paiement associé
            $paymentData = [
                'company_id' => $company->id,
                'provider_id' => $data['provider_id'] ?? null,
                'amount' => $validated['amount'],
                'currency' => $validated['currency'] ?? $company->default_currency ?? 'EUR',
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_email' => $validated['customer_email'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'status' => PaymentStatus::PENDING->value,
                'external_reference' => $data['external_reference'] ?? null,
                'callback_url' => $data['callback_url'] ?? null,
                'metadata' => $data['metadata'] ?? null,
            ];

            $payment = $this->paymentEngineService->createPayment($paymentData);

            // Créer la session de checkout
            $sessionData = [
                'company_id' => $company->id,
                'payment_id' => $payment->id,
                'token' => $token,
                'amount' => $validated['amount'],
                'currency' => $validated['currency'] ?? $company->default_currency ?? 'EUR',
                'status' => CheckoutStatus::CREATED->value,
                'expires_at' => $validated['expires_at'] ?? now()->addHours(24),
                'success_url' => $validated['success_url'] ?? null,
                'cancel_url' => $validated['cancel_url'] ?? null,
                'customer_email' => $validated['customer_email'] ?? null,
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'metadata' => $data['metadata'] ?? null,
            ];

            $session = $this->checkoutRepository->create($sessionData);

            // TODO: Déclencher l'événement CheckoutSessionCreated

            return $session;
        });
    }

    /**
     * Valide les données de la session
     */
    private function validateSessionData(array $data): array
    {
        $rules = [
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'success_url' => ['nullable', 'string', 'url', 'max:255'],
            'cancel_url' => ['nullable', 'string', 'url', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'callback_url' => ['nullable', 'string', 'url', 'max:255'],
        ];

        $validator = validator($data, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * Génère un token unique
     */
    private function generateUniqueToken(): string
    {
        do {
            $token = 'cs_'.Str::random(32);
        } while ($this->checkoutRepository->findByToken($token) !== null);

        return $token;
    }

    /**
     * Récupère une session de checkout
     */
    public function getSession(string $token): ?CheckoutSession
    {
        $session = $this->checkoutRepository->findByToken($token);

        if (! $session) {
            return null;
        }

        // Vérifier si la session a expiré
        if ($session->isExpired() && ! $session->status->isFinal()) {
            $session->markAsExpired();
            $session->refresh();
        }

        return $session;
    }

    /**
     * Valide une session de checkout
     */
    public function validateSession(string $token): array
    {
        $session = $this->getSession($token);

        if (! $session) {
            return [
                'valid' => false,
                'error' => 'Session de paiement introuvable.',
            ];
        }

        if (! $session->isValid()) {
            return [
                'valid' => false,
                'error' => 'Cette session de paiement n\'est plus valide.',
                'status' => $session->status_label,
            ];
        }

        return [
            'valid' => true,
            'session' => $session,
        ];
    }

    /**
     * Traite une session de checkout
     */
    public function processSession(string $token): array
    {
        $session = $this->getSession($token);

        if (! $session) {
            return [
                'success' => false,
                'error' => 'Session de paiement introuvable.',
            ];
        }

        // Rejeu côté client pendant que le PSP traite déjà le paiement : renvoyer l'action existante.
        if ($session->status === CheckoutStatus::PROCESSING && $session->payment !== null) {
            $payment = $session->payment;
            if ($payment->status === PaymentStatus::SUCCESS) {
                $session->markAsCompleted();

                return [
                    'success' => true,
                    'pending' => false,
                    'payment' => $payment,
                    'session' => $session->refresh(),
                    'redirect_url' => $session->success_url ?? $payment->redirect_url,
                    'payment_action' => null,
                ];
            }

            if ($payment->isProcessing() && $payment->provider_transaction_id !== null) {
                return [
                    'success' => true,
                    'pending' => true,
                    'payment' => $payment,
                    'session' => $session,
                    'redirect_url' => $payment->metadata['_gateway_action']['payment_url'] ?? null,
                    'payment_action' => $payment->metadata['_gateway_action'] ?? null,
                ];
            }
        }

        if (! $session->isValid()) {
            return [
                'success' => false,
                'error' => 'Cette session de paiement n\'est plus valide.',
                'status' => $session->status_label,
            ];
        }

        // Marquer la session comme en traitement
        $session->update(['status' => CheckoutStatus::PROCESSING->value]);

        try {
            // Initier le paiement auprès du PSP (hors transaction SQL — M3).
            $payment = $this->paymentEngineService->processPayment($session->payment);

            if ($payment->status === PaymentStatus::SUCCESS) {
                $session->markAsCompleted();

                return [
                    'success' => true,
                    'pending' => false,
                    'payment' => $payment,
                    'session' => $session->refresh(),
                    'redirect_url' => $session->success_url ?? $payment->redirect_url,
                    'payment_action' => null,
                ];
            }

            if ($payment->isProcessing()) {
                // Confirmation asynchrone attendue (webhook PSP) : la session reste `processing`.
                return [
                    'success' => true,
                    'pending' => true,
                    'payment' => $payment,
                    'session' => $session->refresh(),
                    'redirect_url' => $payment->metadata['_gateway_action']['payment_url'] ?? null,
                    'payment_action' => $payment->metadata['_gateway_action'] ?? null,
                ];
            }

            $session->update(['status' => CheckoutStatus::CANCELLED->value]);

            return [
                'success' => false,
                'error' => 'Le paiement a été refusé par le fournisseur.',
                'status' => $session->status_label,
            ];
        } catch (PaymentProviderException $e) {
            // Rejet définitif du PSP (le paiement est déjà FAILED) : la session ne repasse JAMAIS en attente.
            $session->update(['status' => CheckoutStatus::CANCELLED->value]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'status' => $session->refresh()->status_label,
            ];
        } catch (\Exception $e) {
            // Erreur inattendue : si le paiement a déjà été transmis (processing/success),
            // ne jamais réouvrir la session en `pending` (risque de double initiation).
            $currentPayment = $session->payment?->fresh();
            if ($currentPayment !== null && ($currentPayment->isProcessing() || $currentPayment->status === PaymentStatus::SUCCESS)) {
                if ($currentPayment->status === PaymentStatus::SUCCESS) {
                    $session->markAsCompleted();
                }

                return [
                    'success' => true,
                    'pending' => $currentPayment->isProcessing(),
                    'payment' => $currentPayment,
                    'session' => $session->refresh(),
                    'redirect_url' => $currentPayment->metadata['_gateway_action']['payment_url'] ?? $session->success_url,
                    'payment_action' => $currentPayment->metadata['_gateway_action'] ?? null,
                ];
            }

            $session->update(['status' => CheckoutStatus::PENDING->value]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'status' => $session->refresh()->status_label,
            ];
        }
    }

    /**
     * Annule une session de checkout
     */
    public function cancelSession(string $token, ?string $reason = null): array
    {
        $session = $this->getSession($token);

        if (! $session) {
            return [
                'success' => false,
                'error' => 'Session de paiement introuvable.',
            ];
        }

        if (! $session->status->canBeCancelled()) {
            return [
                'success' => false,
                'error' => 'Cette session ne peut pas être annulée.',
                'status' => $session->status_label,
            ];
        }

        // Annuler la session
        $session->markAsCancelled();

        // Annuler le paiement associé
        try {
            $this->paymentEngineService->cancelPayment(
                $session->payment,
                $reason ?? 'Session de checkout annulée'
            );
        } catch (\Exception $e) {
            // Ignorer l'erreur si le paiement ne peut pas être annulé
        }

        return [
            'success' => true,
            'message' => 'Session de paiement annulée avec succès.',
            'session' => $session,
            'redirect_url' => $session->cancel_url,
        ];
    }

    /**
     * Nettoie les sessions expirées
     */
    public function cleanupExpiredSessions(): int
    {
        $sessions = $this->checkoutRepository->getExpiredSessions();

        foreach ($sessions as $session) {
            $session->markAsExpired();
        }

        // Supprimer les sessions expirées de plus de 7 jours
        return $this->checkoutRepository->deleteExpiredOlderThan(7);
    }

    /**
     * Récupère les statistiques de checkout
     */
    public function getStats(int $companyId): array
    {
        $sessions = CheckoutSession::where('company_id', $companyId);

        $total = $sessions->count();
        $completed = $sessions->where('status', CheckoutStatus::COMPLETED->value)->count();
        $pending = $sessions->whereIn('status', [
            CheckoutStatus::CREATED->value,
            CheckoutStatus::PENDING->value,
            CheckoutStatus::PROCESSING->value,
        ])->count();
        $expired = $sessions->where('status', CheckoutStatus::EXPIRED->value)->count();

        return [
            'total_sessions' => $total,
            'completed_sessions' => $completed,
            'pending_sessions' => $pending,
            'expired_sessions' => $expired,
            'conversion_rate' => $total > 0 ? round(($completed / $total) * 100, 2) : 0,
        ];
    }
}
