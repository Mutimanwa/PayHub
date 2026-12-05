<?php

/**
 * Repository pour les abonnements
 */

namespace App\Domain\Subscription\Repositories;

use App\Domain\Subscription\Models\Subscription;
use App\Domain\Subscription\Models\SubscriptionInvoice;
use App\Shared\Enums\SubscriptionInterval;
use App\Shared\Enums\SubscriptionStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class SubscriptionRepository
{
    // ==================== Abonnements ====================

    /**
     * Crée un nouvel abonnement
     */
    public function create(array $data): Subscription
    {
        return Subscription::create($data);
    }

    /**
     * Trouve un abonnement par son ID
     */
    public function findById(int $id): ?Subscription
    {
        return Subscription::find($id);
    }

    /**
     * Récupère les abonnements d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return Subscription::forCompany($companyId)
            ->with(['initialPayment', 'invoices'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les abonnements actifs d'une entreprise
     */
    public function getActiveSubscriptions(int $companyId): Collection
    {
        return Subscription::forCompany($companyId)
            ->active()
            ->get();
    }

    /**
     * Récupère les abonnements en retard
     */
    public function getPastDueSubscriptions(): Collection
    {
        return Subscription::pastDue()
            ->where('expires_at', '>', now())
            ->get();
    }

    /**
     * Récupère les abonnements expirés
     */
    public function getExpiredSubscriptions(): Collection
    {
        return Subscription::where('status', SubscriptionStatus::EXPIRED->value)
            ->get();
    }

    /**
     * Met à jour un abonnement
     */
    public function update(Subscription $subscription, array $data): Subscription
    {
        $subscription->fill($data);
        $subscription->save();

        return $subscription;
    }

    /**
     * Supprime un abonnement
     */
    public function delete(Subscription $subscription): bool
    {
        return $subscription->delete();
    }

    /**
     * Récupère les statistiques des abonnements
     */
    public function getStats(int $companyId): array
    {
        $total = Subscription::forCompany($companyId)->count();
        $active = Subscription::forCompany($companyId)->active()->count();
        $pastDue = Subscription::forCompany($companyId)->pastDue()->count();
        $cancelled = Subscription::forCompany($companyId)
            ->where('status', SubscriptionStatus::CANCELLED->value)
            ->count();
        $expired = Subscription::forCompany($companyId)
            ->where('status', SubscriptionStatus::EXPIRED->value)
            ->count();

        $totalRevenue = SubscriptionInvoice::whereHas('subscription', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->where('status', 'paid')->sum('amount');

        return [
            'total_subscriptions' => $total,
            'active_subscriptions' => $active,
            'past_due_subscriptions' => $pastDue,
            'cancelled_subscriptions' => $cancelled,
            'expired_subscriptions' => $expired,
            'total_revenue' => $totalRevenue,
            'monthly_recurring_revenue' => $this->calculateMRR($companyId),
        ];
    }

    /**
     * Calcule le MRR (Monthly Recurring Revenue)
     */
    private function calculateMRR(int $companyId): float
    {
        $mrr = 0;

        $subscriptions = Subscription::forCompany($companyId)
            ->active()
            ->get();

        foreach ($subscriptions as $subscription) {
            $amount = $subscription->amount;

            // Convertir en montant mensuel
            if ($subscription->interval === SubscriptionInterval::YEARLY) {
                $amount = $amount / 12;
            } elseif ($subscription->interval === SubscriptionInterval::QUARTERLY) {
                $amount = $amount / 3;
            } elseif ($subscription->interval === SubscriptionInterval::WEEKLY) {
                $amount = $amount * 4.33;
            } elseif ($subscription->interval === SubscriptionInterval::DAILY) {
                $amount = $amount * 30;
            }

            $mrr += $amount;
        }

        return round($mrr, 2);
    }

    // ==================== Factures ====================

    /**
     * Crée une facture
     */
    public function createInvoice(array $data): SubscriptionInvoice
    {
        return SubscriptionInvoice::create($data);
    }

    /**
     * Trouve une facture par son ID
     */
    public function findInvoiceById(int $id): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::find($id);
    }

    /**
     * Récupère les factures d'un abonnement
     */
    public function getInvoicesBySubscriptionId(int $subscriptionId): Collection
    {
        return SubscriptionInvoice::forSubscription($subscriptionId)
            ->orderBy('period_start', 'desc')
            ->get();
    }

    /**
     * Récupère les factures impayées
     */
    public function getUnpaidInvoices(): Collection
    {
        return SubscriptionInvoice::unpaid()
            ->where('due_date', '<', now()->addDays(7))
            ->get();
    }

    /**
     * Met à jour une facture
     */
    public function updateInvoice(SubscriptionInvoice $invoice, array $data): SubscriptionInvoice
    {
        $invoice->fill($data);
        $invoice->save();

        return $invoice;
    }
}
