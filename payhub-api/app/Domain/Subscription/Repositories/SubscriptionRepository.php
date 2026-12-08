<?php

/**
 * Repository pour les abonnements
 */

namespace App\Domain\Subscription\Repositories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Subscription\Models\Subscription;
use App\Domain\Subscription\Models\SubscriptionInvoice;
use App\Shared\Enums\SubscriptionInterval;
use App\Shared\Enums\SubscriptionStatus;
use App\Shared\Support\Money;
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

        $defaultCurrency = (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');
        $revenueByCurrency = SubscriptionInvoice::withoutTenancy()
            ->whereHas('subscription', fn ($q) => $q->where('company_id', $companyId))
            ->where('status', 'paid')
            ->selectRaw('currency, SUM(amount) as total_minor')
            ->groupBy('currency')
            ->pluck('total_minor', 'currency')
            ->map(fn ($v): int => (int) $v)
            ->all();
        $totalRevenue = $revenueByCurrency[$defaultCurrency] ?? 0;
        $mrrByCurrency = $this->calculateMRRByCurrency($companyId);

        return [
            'total_subscriptions' => $total,
            'active_subscriptions' => $active,
            'past_due_subscriptions' => $pastDue,
            'cancelled_subscriptions' => $cancelled,
            'expired_subscriptions' => $expired,
            'currency' => $defaultCurrency,
            'total_revenue' => (int) $totalRevenue,
            'total_revenue_by_currency' => $revenueByCurrency,
            'monthly_recurring_revenue' => $mrrByCurrency[$defaultCurrency] ?? 0,
            'monthly_recurring_revenue_by_currency' => $mrrByCurrency,
        ];
    }

    /**
     * Calcule le MRR (Monthly Recurring Revenue)
     */
    private function calculateMRRByCurrency(int $companyId): array
    {
        $mrrByCurrency = [];

        $subscriptions = Subscription::withoutTenancy()
            ->forCompany($companyId)
            ->active()
            ->get();

        foreach ($subscriptions as $subscription) {
            $currency = (string) $subscription->currency;
            $count = max(1, (int) ($subscription->interval_count ?? 1));
            $monthly = Money::ofMinor((int) $subscription->amount, $currency);

            $monthly = match ($subscription->interval) {
                SubscriptionInterval::YEARLY => $monthly->divide(12 * $count),
                SubscriptionInterval::QUARTERLY => $monthly->divide(3 * $count),
                SubscriptionInterval::MONTHLY => $monthly->divide($count),
                SubscriptionInterval::WEEKLY => $monthly->multiply('4.33')->divide($count),
                SubscriptionInterval::DAILY => $monthly->multiply(30)->divide($count),
            };

            $mrrByCurrency[$currency] = ($mrrByCurrency[$currency] ?? 0) + $monthly->minorAmount();
        }

        return $mrrByCurrency;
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
