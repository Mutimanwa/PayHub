<?php

/**
 * Service principal du moteur de paiement
 * Gère la création, le traitement et le suivi des paiements
 */

namespace App\Domain\Payment\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Repositories\PaymentRepository;
use App\Domain\Provider\Services\CompanyProviderService;
use App\Domain\Wallet\Services\WalletService;
use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentEngineService
{
    public function __construct(
        private readonly PaymentRepository $paymentRepository,
        private readonly CompanyProviderService $companyProviderService,
        private readonly WalletService $walletService,
        private readonly FeeCalculationService $feeCalculationService
    ) {}

    /**
     * Crée un nouveau paiement
     */
    public function createPayment(array $data): Payment
    {
        return DB::transaction(function () use ($data) {
            // Vérifier l'entreprise
            $company = Company::findOrFail($data['company_id']);

            // Vérifier que l'entreprise peut traiter des paiements
            if (! $company->canProcessPayments()) {
                throw ValidationException::withMessages([
                    'company_id' => ['L\'entreprise ne peut pas traiter des paiements actuellement.'],
                ]);
            }

            // Vérifier l'idempotence
            if (isset($data['idempotency_key'])) {
                $existing = $this->paymentRepository->findByIdempotencyKey((int) $company->id, (string) $data['idempotency_key']);
                if ($existing) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Un paiement avec cette clé d\'idempotence existe déjà.'],
                    ]);
                }
            }

            $environment = $data['environment'] ?? PaymentEnvironment::SANDBOX->value;
            $apiKey = app(TenantContext::class)->apiKey();

            if ($apiKey && $environment !== $apiKey->environment) {
                throw ValidationException::withMessages([
                    'environment' => ['L\'environnement du paiement doit correspondre à celui de la clé API.'],
                ]);
            }

            // Déterminer le fournisseur dans le MÊME mode (sandbox / production) que la clé / demande.
            $providerId = $data['provider_id'] ?? null;

            if ($providerId) {
                $companyProvider = $this->companyProviderService->getCompanyProvider($company, $providerId);
                if (! $companyProvider || ! $companyProvider->isActive()) {
                    throw ValidationException::withMessages([
                        'provider_id' => ['Ce fournisseur n\'est pas disponible pour cette entreprise.'],
                    ]);
                }
                if ($companyProvider->mode !== $environment) {
                    throw ValidationException::withMessages([
                        'provider_id' => ["Ce fournisseur est configuré en mode « {$companyProvider->mode} » et ne peut pas traiter un paiement « {$environment} »."],
                    ]);
                }
            } else {
                $companyProvider = $this->companyProviderService->getPreferredProvider($company, $environment);
                if (! $companyProvider) {
                    throw ValidationException::withMessages([
                        'provider' => ["Aucun fournisseur actif configuré en mode « {$environment} » pour cette entreprise."],
                    ]);
                }
                $data['provider_id'] = $companyProvider->provider_id;
            }

            // Calculer les frais
            $fee = $this->feeCalculationService->calculateFee(
                $data['amount'],
                $company,
                $companyProvider->provider
            );

            // Créer le paiement
            $paymentData = [
                'uuid' => (string) Str::uuid(),
                'company_id' => $company->id,
                'provider_id' => $data['provider_id'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'reference' => $this->generateReference(),
                'external_reference' => $data['external_reference'] ?? null,
                'amount' => $data['amount'],
                'fee' => $fee['total'],
                'net_amount' => $data['amount'] - $fee['total'],
                'currency' => $data['currency'] ?? $company->default_currency ?? 'EUR',
                'environment' => $data['environment'] ?? 'sandbox',
                'status' => PaymentStatus::CREATED->value,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_email' => $data['customer_email'] ?? null,
                'customer_phone' => $data['customer_phone'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'metadata' => $data['metadata'] ?? null,
                'expires_at' => $data['expires_at'] ?? now()->addMinutes(30),
                'redirect_url' => $data['redirect_url'] ?? null,
                'callback_url' => $data['callback_url'] ?? null,
                'user_agent' => request()->userAgent(),
                'ip_address' => request()->ip(),
            ];

            try {
                $payment = $this->paymentRepository->create($paymentData);
            } catch (UniqueConstraintViolationException $e) {
                if (! empty($paymentData['idempotency_key'])) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => ['Un paiement avec cette clé d\'idempotence existe déjà.'],
                    ]);
                }

                throw $e;
            }

            // Ajouter les articles si présents
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    $payment->items()->create($item);
                }
            }

            // Ajouter les métadonnées si présentes
            if (isset($data['metadata']) && is_array($data['metadata'])) {
                foreach ($data['metadata'] as $key => $value) {
                    $payment->metadataItems()->create([
                        'key' => $key,
                        'value' => is_array($value) ? json_encode($value) : $value,
                    ]);
                }
            }

            // Enregistrer l'historique
            $payment->statusHistories()->create([
                'old_status' => null,
                'new_status' => PaymentStatus::CREATED->value,
                'reason' => 'Paiement créé',
            ]);

            // Mettre à jour le statut du wallet (si paiement réussi)
            // Le statut sera mis à jour lors de la confirmation

            // TODO: Déclencher l'événement PaymentCreated

            return $payment;
        });
    }

    /**
     * Génère une référence unique pour le paiement
     */
    private function generateReference(): string
    {
        return 'pay_'.Str::upper(Str::random(8)).'_'.time();
    }

    /**
     * Traite un paiement (appel au fournisseur)
     */
    public function processPayment(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            // Vérifier que le paiement peut être traité
            if (! $payment->status->canTransitionTo(PaymentStatus::PROCESSING)) {
                throw new \InvalidArgumentException('Le paiement ne peut pas être traité actuellement.');
            }

            // Mettre à jour le statut
            $payment->transitionTo(PaymentStatus::PROCESSING, 'Traitement en cours');

            // TODO: Appeler le fournisseur de paiement
            // $result = $this->providerManager->processPayment($payment);

            // TODO: Traiter le résultat
            // if ($result['success']) {
            //     $this->confirmPayment($payment, $result);
            // } else {
            //     $this->failPayment($payment, $result['error']);
            // }

            return $payment;
        });
    }

    /**
     * Confirme un paiement (webhook ou callback)
     */
    public function confirmPayment(Payment $payment, array $data): Payment
    {
        return DB::transaction(function () use ($payment, $data) {
            // Vérifier que le paiement est dans un état valide
            if (! $payment->status->canTransitionTo(PaymentStatus::SUCCESS)) {
                throw new \InvalidArgumentException('Le paiement ne peut pas être confirmé.');
            }

            // Mettre à jour la transaction du fournisseur
            if (isset($data['provider_transaction_id'])) {
                $payment->provider_transaction_id = $data['provider_transaction_id'];
            }

            // Mettre à jour le statut
            $payment->transitionTo(PaymentStatus::SUCCESS, 'Paiement confirmé par le fournisseur');

            // Mettre à jour le wallet
            $this->walletService->creditWallet(
                $payment->company,
                (float) $payment->net_amount,
                $payment->currency,
                $payment,
                'Paiement #'.$payment->reference
            );

            // TODO: Déclencher l'événement PaymentSucceeded

            return $payment;
        });
    }

    /**
     * Échoue un paiement
     */
    public function failPayment(Payment $payment, string $reason): Payment
    {
        return DB::transaction(function () use ($payment, $reason) {
            if (! $payment->status->canTransitionTo(PaymentStatus::FAILED)) {
                throw new \InvalidArgumentException('Le paiement ne peut pas être marqué comme échoué.');
            }

            $payment->transitionTo(PaymentStatus::FAILED, $reason);

            // TODO: Déclencher l'événement PaymentFailed

            return $payment;
        });
    }

    /**
     * Annule un paiement
     */
    public function cancelPayment(Payment $payment, ?string $reason = null): Payment
    {
        return DB::transaction(function () use ($payment, $reason) {
            if (! $payment->canBeCancelled()) {
                throw new \InvalidArgumentException('Ce paiement ne peut pas être annulé.');
            }

            // Appeler le fournisseur pour annuler le paiement
            // TODO: $this->providerManager->cancelPayment($payment);

            $payment->transitionTo(PaymentStatus::CANCELLED, $reason ?? 'Annulé par l\'utilisateur');

            // TODO: Déclencher l'événement PaymentCancelled

            return $payment;
        });
    }

    /**
     * Récupère le statut d'un paiement
     */
    public function getPaymentStatus(Payment $payment): array
    {
        // Si le paiement est dans un état final, retourner le statut
        if ($payment->isFinal()) {
            return [
                'status' => $payment->status->value,
                'label' => $payment->status_label,
                'is_final' => true,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ];
        }

        // Vérifier si le paiement a expiré
        if ($payment->expires_at && $payment->expires_at->isPast()) {
            $payment->transitionTo(PaymentStatus::EXPIRED, 'Délai de paiement expiré');
            $payment->refresh();
        }

        // TODO: Vérifier le statut auprès du fournisseur
        // $providerStatus = $this->providerManager->checkStatus($payment);

        return [
            'status' => $payment->status->value,
            'label' => $payment->status_label,
            'is_final' => $payment->isFinal(),
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];
    }

    /**
     * Récupère un paiement par son identifiant interne
     */
    /**
     * Statistiques de paiement agrégées pour une entreprise.
     */
    public function getStatsForCompany(int $companyId): array
    {
        return $this->paymentRepository->getStatsForCompany($companyId);
    }

    public function getPayment(int $id): ?Payment
    {
        return $this->paymentRepository->findById($id);
    }

    /**
     * Recherche des paiements
     */
    public function searchPayments(int $companyId, array $filters, int $perPage = 15)
    {
        $query = Payment::forCompany($companyId)->with(['provider', 'paymentMethod']);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['reference'])) {
            $query->where('reference', 'LIKE', "%{$filters['reference']}%");
        }

        if (isset($filters['external_reference'])) {
            $query->where('external_reference', 'LIKE', "%{$filters['external_reference']}%");
        }

        if (isset($filters['customer_email'])) {
            $query->where('customer_email', 'LIKE', "%{$filters['customer_email']}%");
        }

        if (isset($filters['customer_name'])) {
            $query->where('customer_name', 'LIKE', "%{$filters['customer_name']}%");
        }

        if (isset($filters['amount_min'])) {
            $query->where('amount', '>=', $filters['amount_min']);
        }

        if (isset($filters['amount_max'])) {
            $query->where('amount', '<=', $filters['amount_max']);
        }

        if (isset($filters['date_from'])) {
            $query->where('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->where('created_at', '<=', $filters['date_to']);
        }

        if (isset($filters['provider_id'])) {
            $query->where('provider_id', $filters['provider_id']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }
}
