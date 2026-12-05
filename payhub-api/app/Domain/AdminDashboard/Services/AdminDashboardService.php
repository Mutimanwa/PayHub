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

        $totalRevenue = Payment::where('status', PaymentStatus::SUCCESS->value)->sum('amount');
        $totalFees = Payment::where('status', PaymentStatus::SUCCESS->value)->sum('fee');
        $netRevenue = $totalRevenue - $totalFees;

        $totalWallets = Wallet::count();
        $totalBalance = Wallet::sum('balance');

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
                'total' => $totalRevenue,
                'fees' => $totalFees,
                'net' => $netRevenue,
            ],
            'providers' => [
                'total' => $totalProviders,
                'active' => $activeProviders,
            ],
            'wallets' => [
                'total' => $totalWallets,
                'total_balance' => $totalBalance,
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
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // Paiements par statut
        $paymentsByStatus = Payment::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->get();

        // Revenus par mois
        $monthlyRevenue = Payment::where('status', PaymentStatus::SUCCESS->value)
            ->where('created_at', '>=', now()->subMonths(12))
            ->selectRaw(SqlExpression::yearMonth('created_at').' as month, SUM(amount) as revenue, SUM(fee) as fees')
            ->groupBy('month')
            ->orderBy('month', 'asc')
            ->get();

        // Paiements par fournisseur
        $paymentsByProvider = Payment::where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('provider_id, COUNT(*) as count, SUM(amount) as total')
            ->whereNotNull('provider_id')
            ->groupBy('provider_id')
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
                    'count' => (int) $item->getAttribute('count'),
                    'amount' => (float) $item->getAttribute('total'),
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
                $revenue = (float) $item->getAttribute('revenue');
                $fees = (float) $item->getAttribute('fees');

                return [
                    'month' => (string) $item->getAttribute('month'),
                    'revenue' => $revenue,
                    'fees' => $fees,
                    'net' => $revenue - $fees,
                ];
            }),
            'payments_by_provider' => $paymentsByProvider->map(function (Payment $item): array {
                return [
                    'provider' => $item->provider->name ?? 'N/A',
                    'count' => (int) $item->getAttribute('count'),
                    'amount' => (float) $item->getAttribute('total'),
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
                    'amount' => (float) $payment->amount,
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

        return $topCompanies->map(function ($company) {
            return [
                'id' => $company->id,
                'name' => $company->name,
                'email' => $company->email,
                'payments_count' => $company->payments_count,
                'total_amount' => (float) ($company->payments_sum_amount ?? 0),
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
