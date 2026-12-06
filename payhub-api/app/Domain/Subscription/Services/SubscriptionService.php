<?php

/**
 * Service de gestion des abonnements
 * Gère la création, le renouvellement et l'annulation des abonnements
 */

namespace App\Domain\Subscription\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Subscription\Models\Subscription;
use App\Domain\Subscription\Models\SubscriptionInvoice;
use App\Domain\Subscription\Repositories\SubscriptionRepository;
use App\Shared\Database\Transactions;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\SubscriptionInterval;
use App\Shared\Enums\SubscriptionStatus;
use App\Shared\Rules\MinorAmount;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly PaymentEngineService $paymentEngineService
    ) {}

    /**
     * Crée un nouvel abonnement
     */
    public function createSubscription(Company $company, array $data): Subscription
    {
        return Transactions::run(function () use ($company, $data) {
            // Valider les données
            $validated = $this->validateSubscriptionData($data);

            // Vérifier si le client a déjà un abonnement actif
            $existing = Subscription::forCustomer($validated['customer_id'])
                ->where('company_id', $company->id)
                ->active()
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'customer_id' => ['Ce client a déjà un abonnement actif.'],
                ]);
            }

            // Créer le paiement initial
            $paymentData = [
                'company_id' => $company->id,
                'amount' => $validated['amount'],
                'currency' => $validated['currency'] ?? $company->default_currency ?? 'EUR',
                'customer_name' => $validated['customer_name'] ?? null,
                'customer_email' => $validated['customer_email'] ?? null,
                'customer_phone' => $validated['customer_phone'] ?? null,
                'status' => PaymentStatus::PENDING->value,
                'metadata' => [
                    'subscription' => true,
                    'plan_id' => $validated['plan_id'],
                ],
            ];

            $payment = $this->paymentEngineService->createPayment($paymentData);

            // Créer l'abonnement
            $subscriptionData = [
                'company_id' => $company->id,
                'payment_id' => $payment->id,
                'customer_id' => $validated['customer_id'],
                'plan_id' => $validated['plan_id'],
                'plan_name' => $validated['plan_name'] ?? $validated['plan_id'],
                'amount' => $validated['amount'],
                'currency' => $validated['currency'] ?? $company->default_currency ?? 'EUR',
                'interval' => $validated['interval'],
                'interval_count' => $validated['interval_count'] ?? 1,
                'status' => $validated['trial_days'] > 0
                    ? SubscriptionStatus::TRIAL->value
                    : SubscriptionStatus::PENDING->value,
                'starts_at' => now(),
                'expires_at' => $this->calculateExpiryDate($validated['interval'], $validated['interval_count'] ?? 1),
                'trial_ends_at' => $validated['trial_days'] > 0
                    ? now()->addDays($validated['trial_days'])
                    : null,
                'metadata' => $validated['metadata'] ?? null,
            ];

            $subscription = $this->subscriptionRepository->create($subscriptionData);

            // Créer la première facture
            $this->createInvoice($subscription);

            // TODO: Déclencher l'événement SubscriptionCreated

            return $subscription;
        });
    }

    /**
     * Valide les données de l'abonnement
     */
    private function validateSubscriptionData(array $data): array
    {
        $rules = [
            'customer_id' => ['required', 'string', 'max:255'],
            'plan_id' => ['required', 'string', 'max:255'],
            'plan_name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'integer', MinorAmount::positive()],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'interval' => ['required', 'string', 'in:daily,weekly,monthly,quarterly,yearly'],
            'interval_count' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'metadata' => ['nullable', 'array'],
        ];

        $validator = validator($data, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $validated['trial_days'] = $validated['trial_days'] ?? 0;

        return $validated;
    }

    /**
     * Calcule la date d'expiration
     */
    private function calculateExpiryDate(string $interval, int $intervalCount): Carbon
    {
        $intervalEnum = SubscriptionInterval::tryFrom($interval);

        if (! $intervalEnum) {
            return now()->addMonths(1);
        }

        $days = $intervalEnum->days() * $intervalCount;

        return now()->addDays($days);
    }

    /**
     * Crée une facture pour un abonnement
     */
    public function createInvoice(Subscription $subscription): SubscriptionInvoice
    {
        $periodStart = now();
        $periodEnd = ($subscription->getCurrentPeriodEnd() ?? $periodStart)->copy()->addDays(30);

        $invoiceData = [
            'subscription_id' => $subscription->id,
            'invoice_number' => $this->generateInvoiceNumber(),
            'amount' => $subscription->amount,
            'currency' => $subscription->currency,
            'status' => 'sent',
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'due_date' => $periodEnd->copy()->addDays(7),
        ];

        return $this->subscriptionRepository->createInvoice($invoiceData);
    }

    /**
     * Génère un numéro de facture
     */
    private function generateInvoiceNumber(): string
    {
        return 'INV-'.date('Y').'-'.str_pad((string) rand(1, 99999), 5, '0', STR_PAD_LEFT);
    }

    /**
     * Traite le paiement d'une facture
     */
    public function processInvoicePayment(SubscriptionInvoice $invoice, array $paymentData): array
    {
        return Transactions::run(function () use ($invoice, $paymentData) {
            if (! $invoice->canBePaid()) {
                return [
                    'success' => false,
                    'error' => 'Cette facture ne peut pas être payée.',
                ];
            }

            // Créer le paiement
            $payment = $this->paymentEngineService->createPayment([
                'company_id' => $invoice->subscription->company_id,
                'amount' => $invoice->amount,
                'currency' => $invoice->currency,
                'customer_email' => $paymentData['customer_email'] ?? null,
                'customer_name' => $paymentData['customer_name'] ?? null,
                'metadata' => [
                    'subscription_invoice' => true,
                    'invoice_number' => $invoice->invoice_number,
                ],
            ]);

            // Traiter le paiement
            $processedPayment = $this->paymentEngineService->processPayment($payment);

            if ($processedPayment->status === PaymentStatus::SUCCESS) {
                // Marquer la facture comme payée
                $invoice->markAsPaid($payment->id);

                // Mettre à jour l'abonnement
                $subscription = $invoice->subscription;
                $subscription->activate();

                // Créer la prochaine facture
                $this->createInvoice($subscription);

                return [
                    'success' => true,
                    'payment' => $payment,
                    'invoice' => $invoice,
                ];
            }

            return [
                'success' => false,
                'error' => 'Le paiement a échoué.',
            ];
        });
    }

    /**
     * Annule un abonnement
     */
    public function cancelSubscription(Subscription $subscription, ?string $reason = null): void
    {
        $subscription->cancel($reason);
    }

    /**
     * Traite les abonnements en retard
     */
    public function processPastDueSubscriptions(): array
    {
        $processed = [];
        $subscriptions = $this->subscriptionRepository->getPastDueSubscriptions();

        foreach ($subscriptions as $subscription) {
            // Vérifier si une facture impayée existe
            $unpaidInvoice = $subscription->invoices()
                ->unpaid()
                ->orderBy('period_end', 'desc')
                ->first();

            if ($unpaidInvoice) {
                // Marquer la facture comme en retard
                if ($unpaidInvoice->isOverdue()) {
                    $unpaidInvoice->markAsOverdue();

                    // Si la facture est en retard depuis plus de 30 jours
                    if ($unpaidInvoice->due_date !== null && $unpaidInvoice->due_date->diffInDays(now()) > 30) {
                        $subscription->cancel('Impaysé depuis plus de 30 jours');
                        $processed[] = [
                            'subscription_id' => $subscription->id,
                            'action' => 'cancelled',
                            'reason' => 'Impaysé depuis plus de 30 jours',
                        ];

                        continue;
                    }
                }

                $processed[] = [
                    'subscription_id' => $subscription->id,
                    'action' => 'past_due',
                    'invoice_id' => $unpaidInvoice->id,
                ];
            }
        }

        return $processed;
    }

    /**
     * Traite les abonnements expirés
     */
    public function processExpiredSubscriptions(): array
    {
        $processed = [];
        $subscriptions = $this->subscriptionRepository->getExpiredSubscriptions();

        foreach ($subscriptions as $subscription) {
            $processed[] = [
                'subscription_id' => $subscription->id,
                'customer_id' => $subscription->customer_id,
                'expired_at' => $subscription->expires_at,
            ];
        }

        return $processed;
    }

    /**
     * Récupère les statistiques des abonnements
     */
    public function getStats(int $companyId): array
    {
        return $this->subscriptionRepository->getStats($companyId);
    }
}
