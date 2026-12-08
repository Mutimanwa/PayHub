<?php

/**
 * Service du tableau de bord administrateur
 * Fournit des statistiques globales pour la supervision de la plateforme
 */

namespace App\Domain\AdminDashboard\Services;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Fraud\Models\FraudAlert;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Domain\Refund\Models\Refund;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Support\SqlExpression;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    /**
     * Récupère le résumé global du tableau de bord
     */
    public function getSummary(): array
    {
        return [
            'users_count' => User::count(),
            'companies_count' => Company::count(),
            'payments_count' => Payment::count(),
            'metrics' => $this->getMetrics(),
            'charts' => $this->getChartData(),
            'recent_activity' => $this->getRecentActivity(),
            'system_status' => $this->getSystemStatus(),
            'top_companies' => $this->getTopCompanies(),
            'alerts' => $this->getAlerts(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Récupère les métriques principales
     */
    private function getMetrics(): array
    {
        $totalCompanies = Company::count();
        $activeCompanies = Company::where('status', 'active')->count();
        $totalUsers = User::count();
        $totalPayments = Payment::count();
        $successfulPayments = Payment::where('status', PaymentStatus::SUCCESS->value)->count();
        $totalProviders = Provider::count();
        $activeProviders = Provider::where('status', 'active')->count();

        $referenceCurrency = (string) config('payhub.reporting_currency', 'EUR');

        $revenueByCurrency = Payment::withoutTenancy()->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('currency, SUM(amount) as total, SUM(fee) as fees')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->currency => [
                'total' => (int) $row->getAttribute('total'),
                'fees' => (int) $row->getAttribute('fees'),
                'net' => (int) $row->getAttribute('total') - (int) $row->getAttribute('fees'),
            ]])
            ->all();

        $referenceRevenue = $revenueByCurrency[$referenceCurrency] ?? ['total' => 0, 'fees' => 0, 'net' => 0];
        $totalRevenue = $referenceRevenue['total'];
        $totalFees = $referenceRevenue['fees'];
        $netRevenue = $referenceRevenue['net'];

        $totalWallets = Wallet::count();
        $balanceByCurrency = Wallet::withoutTenancy()
            ->selectRaw('currency, SUM(balance) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency')
            ->map(fn ($v): int => (int) $v)
            ->all();
        $totalBalance = $balanceByCurrency[$referenceCurrency] ?? 0;

        return [
            'companies' => [
                'total' => $totalCompanies,
                'active' => $activeCompanies,
                'active_rate' => $totalCompanies > 0 ? round(($activeCompanies / $totalCompanies) * 100, 2) : 0,
            ],
            'users' => [
                'total' => $totalUsers,
            ],
            'payments' => [
                'total' => $totalPayments,
                'successful' => $successfulPayments,
                'success_rate' => $totalPayments > 0 ? round(($successfulPayments / $totalPayments) * 100, 2) : 0,
            ],
            'revenue' => [
                'currency' => $referenceCurrency,
                'total' => $totalRevenue,
                'fees' => $totalFees,
                'net' => $netRevenue,
                'by_currency' => $revenueByCurrency,
            ],
            'providers' => [
                'total' => $totalProviders,
                'active' => $activeProviders,
            ],
            'wallets' => [
                'total' => $totalWallets,
                'currency' => $referenceCurrency,
                'total_balance' => $totalBalance,
                'total_balance_by_currency' => $balanceByCurrency,
            ],
        ];
    }

    /**
     * Récupère les données des graphiques
     */
    private function getChartData(): array
    {
        $last30Days = now()->subDays(30);

        // Paiements par jour
        $dailyPayments = Payment::where('created_at', '>=', $last30Days)
            ->selectRaw('DATE(created_at) as date, currency, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('date', 'currency')
            ->orderBy('date', 'asc')
            ->get();

        // Paiements par statut
        $paymentsByStatus = Payment::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get();

        // Revenus par mois
        $monthlyRevenue = Payment::where('status', PaymentStatus::SUCCESS->value)
            ->where('created_at', '>=', now()->subMonths(12))
            ->selectRaw(SqlExpression::yearMonth('created_at').' as month, currency, SUM(amount) as revenue, SUM(fee) as fees')
            ->groupBy('month', 'currency')
            ->orderBy('month', 'asc')
            ->get();

        // Paiements par fournisseur
        $paymentsByProvider = Payment::where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('provider_id, currency, COUNT(*) as count, SUM(amount) as total')
            ->whereNotNull('provider_id')
            ->groupBy('provider_id', 'currency')
            ->with('provider')
            ->limit(10)
            ->get();

        // Nouvelles entreprises par mois
        $newCompanies = Company::where('created_at', '>=', now()->subMonths(12))
            ->selectRaw(SqlExpression::yearMonth('created_at').' as month, COUNT(*) as count')
            ->groupBy('month')
            ->orderBy('month', 'asc')
            ->get();

        return [
            'daily_payments' => $dailyPayments->map(function (Payment $item): array {
                return [
                    'date' => (string) $item->getAttribute('date'),
                    'currency' => (string) $item->getAttribute('currency'),
                    'count' => (int) $item->getAttribute('count'),
                    'amount' => (int) $item->getAttribute('total'),
                ];
            }),
            'payments_by_status' => $paymentsByStatus->map(function (Payment $item): array {
                return [
                    'status' => $item->status->value,
                    'label' => $item->status->label(),
                    'count' => (int) $item->getAttribute('count'),
                ];
            }),
            'monthly_revenue' => $monthlyRevenue->map(function (Payment $item): array {
                $revenue = (int) $item->getAttribute('revenue');
                $fees = (int) $item->getAttribute('fees');

                return [
                    'month' => (string) $item->getAttribute('month'),
                    'currency' => (string) $item->getAttribute('currency'),
                    'revenue' => $revenue,
                    'fees' => $fees,
                    'net' => $revenue - $fees,
                ];
            }),
            'payments_by_provider' => $paymentsByProvider->map(function (Payment $item): array {
                return [
                    'provider' => $item->provider->name ?? 'N/A',
                    'currency' => (string) $item->getAttribute('currency'),
                    'count' => (int) $item->getAttribute('count'),
                    'amount' => (int) $item->getAttribute('total'),
                ];
            }),
            'new_companies' => $newCompanies->map(function (Company $item): array {
                return [
                    'month' => (string) $item->getAttribute('month'),
                    'count' => (int) $item->getAttribute('count'),
                ];
            }),
        ];
    }

    /**
     * Récupère l'activité récente
     */
    private function getRecentActivity(): array
    {
        $recentPayments = Payment::with(['company', 'provider'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $recentCompanies = Company::with('users')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $recentAuditLogs = AuditLog::with(['user', 'company'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return [
            'recent_payments' => $recentPayments->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'reference' => $payment->reference,
                    'amount' => (int) $payment->amount,
                    'currency' => $payment->currency,
                    'status' => $payment->status_label,
                    'company' => $payment->company->name ?? 'N/A',
                    'provider' => $payment->provider->name ?? 'N/A',
                    'created_at' => $payment->created_at?->toIso8601String(),
                ];
            }),
            'recent_companies' => $recentCompanies->map(function ($company) {
                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'email' => $company->email,
                    'status' => $company->status_label,
                    'users_count' => $company->users->count(),
                    'created_at' => $company->created_at?->toIso8601String(),
                ];
            }),
            'recent_audit_logs' => $recentAuditLogs->map(function ($log) {
                return [
                    'id' => $log->id,
                    'action' => $log->action_label,
                    'user' => $log->user->full_name ?? 'Système',
                    'company' => $log->company->name ?? 'N/A',
                    'created_at' => $log->created_at?->toIso8601String(),
                ];
            }),
        ];
    }

    /**
     * Récupère le statut du système
     */
    private function getSystemStatus(): array
    {
        // Vérifier la connexion à la base de données
        $dbStatus = $this->checkDatabaseConnection();

        // Vérifier les files d'attente
        $queueStatus = $this->checkQueueStatus();

        // Vérifier le cache
        $cacheStatus = $this->checkCacheStatus();

        // Vérifier les fournisseurs
        $providerStatus = $this->checkProviderStatus();

        return [
            'database' => $dbStatus,
            'queue' => $queueStatus,
            'cache' => $cacheStatus,
            'providers' => $providerStatus,
            'overall' => $dbStatus && $queueStatus && $cacheStatus,
            'last_check' => now()->toIso8601String(),
        ];
    }

    /**
     * Vérifie la connexion à la base de données
     */
    private function checkDatabaseConnection(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Vérifie le statut des files d'attente
     */
    private function checkQueueStatus(): bool
    {
        try {
            // Vérifier si la table jobs existe
            $jobsCount = DB::table('jobs')->count();
            $failedJobsCount = DB::table('failed_jobs')->count();

            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Vérifie le statut du cache
     */
    private function checkCacheStatus(): bool
    {
        try {
            cache()->put('health_check', 'ok', 10);

            return cache()->get('health_check') === 'ok';
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Vérifie le statut des fournisseurs
     */
    private function checkProviderStatus(): array
    {
        $providers = Provider::where('status', 'active')->get();
        $status = [];

        foreach ($providers as $provider) {
            $status[] = [
                'id' => $provider->id,
                'name' => $provider->name,
                'status' => 'healthy', // TODO: Implémenter la vérification réelle
                'last_check' => now()->toIso8601String(),
            ];
        }

        return $status;
    }

    /**
     * Récupère les entreprises les plus actives
     */
    private function getTopCompanies(): array
    {
        $topCompanies = Company::withCount(['payments' => function ($query) {
            $query->where('status', PaymentStatus::SUCCESS->value);
        }])
            ->withSum(['payments' => function ($query) {
                $query->where('status', PaymentStatus::SUCCESS->value);
            }], 'amount')
            ->orderBy('payments_count', 'desc')
            ->limit(10)
            ->get();

        $companyIds = $topCompanies->pluck('id')->all();
        $amountsByCompanyAndCurrency = Payment::withoutTenancy()
            ->whereIn('company_id', $companyIds)
            ->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('company_id, currency, SUM(amount) as total_minor')
            ->groupBy('company_id', 'currency')
            ->get()
            ->groupBy('company_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($r): array => [(string) $r->currency => (int) $r->getAttribute('total_minor')])->all())
            ->all();

        return $topCompanies->map(function ($company) use ($amountsByCompanyAndCurrency) {
            $byCurrency = $amountsByCompanyAndCurrency[$company->id] ?? [];
            $defaultCurrency = (string) ($company->default_currency ?? 'EUR');

            return [
                'id' => $company->id,
                'name' => $company->name,
                'email' => $company->email,
                'payments_count' => $company->payments_count,
                'currency' => $defaultCurrency,
                'total_amount' => (int) ($byCurrency[$defaultCurrency] ?? 0),
                'total_amount_by_currency' => $byCurrency,
                'created_at' => $company->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * Récupère les alertes système
     */
    private function getAlerts(): array
    {
        $alerts = [];

        // Vérifier les entreprises suspendues
        $suspendedCompanies = Company::where('status', 'suspended')->count();
        if ($suspendedCompanies > 0) {
            $alerts[] = [
                'level' => 'warning',
                'message' => "{$suspendedCompanies} entreprise(s) suspendue(s)",
                'created_at' => now()->toIso8601String(),
            ];
        }

        // Vérifier les paiements en échec
        $failedPayments = Payment::where('status', PaymentStatus::FAILED->value)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($failedPayments > 10) {
            $alerts[] = [
                'level' => 'warning',
                'message' => "{$failedPayments} paiements en échec dans les dernières 24h",
                'created_at' => now()->toIso8601String(),
            ];
        }

        // Vérifier les remboursements en attente
        $pendingRefunds = Refund::where('status', 'pending')->count();
        if ($pendingRefunds > 5) {
            $alerts[] = [
                'level' => 'info',
                'message' => "{$pendingRefunds} remboursement(s) en attente",
                'created_at' => now()->toIso8601String(),
            ];
        }

        // Vérifier les alertes de fraude
        $fraudAlerts = FraudAlert::where('status', 'pending')->count();
        if ($fraudAlerts > 0) {
            $alerts[] = [
                'level' => 'danger',
                'message' => "{$fraudAlerts} alerte(s) de fraude en attente de revue",
                'created_at' => now()->toIso8601String(),
            ];
        }

        return $alerts;
    }

    /**
     * Récupère les statistiques de performance
     */
    public function getPerformanceStats(): array
    {
        // Temps de réponse moyen
        $avgResponseTime = DB::table('api_requests')
            ->where('created_at', '>=', now()->subDay())
            ->avg('duration_ms');

        // Taux d'erreur
        $totalRequests = DB::table('api_requests')
            ->where('created_at', '>=', now()->subDay())
            ->count();

        $errorRequests = DB::table('api_requests')
            ->where('created_at', '>=', now()->subDay())
            ->where('response_code', '>=', 400)
            ->count();

        $errorRate = $totalRequests > 0 ? round(($errorRequests / $totalRequests) * 100, 2) : 0;

        return [
            'average_response_time' => round($avgResponseTime ?? 0, 2),
            'requests_24h' => $totalRequests,
            'error_rate' => $errorRate,
            'peak_requests' => DB::table('api_requests')
                ->where('created_at', '>=', now()->subDay())
                ->selectRaw(SqlExpression::hour('created_at').' as hour, COUNT(*) as count')
                ->groupBy('hour')
                ->orderBy('count', 'desc')
                ->first(),
        ];
    }
}
