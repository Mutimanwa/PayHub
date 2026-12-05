<?php

/**
 * Repository pour les rapports
 */

namespace App\Domain\Reporting\Repositories;

use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Reporting\Models\ReportCache;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Support\SqlExpression;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportingRepository
{
    // ==================== Daily Summaries ====================

    /**
     * Génère un résumé journalier
     */
    public function generateDailySummary(int $companyId, string $date): DailySummary
    {
        $dateTime = Carbon::parse($date);
        $startOfDay = $dateTime->copy()->startOfDay();
        $endOfDay = $dateTime->copy()->endOfDay();

        // Statistiques des paiements
        $payments = Payment::forCompany($companyId)
            ->whereBetween('created_at', [$startOfDay, $endOfDay]);

        $totalPayments = (clone $payments)->count();
        $totalAmount = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->sum('amount');
        $totalFees = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->sum('fee');
        $successfulPayments = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->count();

        // Statistiques des remboursements
        $refunds = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->whereBetween('created_at', [$startOfDay, $endOfDay]);

        $totalRefunds = (clone $refunds)->count();
        $refundAmount = (clone $refunds)->where('status', RefundStatus::SUCCESS->value)->sum('amount');

        // Calcul du taux de réussite
        $successRate = $totalPayments > 0
            ? round(($successfulPayments / $totalPayments) * 100, 2)
            : 0;

        return DailySummary::updateOrCreate(
            [
                'company_id' => $companyId,
                'date' => $date,
            ],
            [
                'total_payments' => $totalPayments,
                'total_amount' => $totalAmount,
                'total_fees' => $totalFees,
                'total_refunds' => $totalRefunds,
                'refund_amount' => $refundAmount,
                'success_rate' => $successRate,
            ]
        );
    }

    /**
     * Récupère les résumés journaliers d'une période
     */
    public function getDailySummaries(int $companyId, string $start, string $end): Collection
    {
        return DailySummary::where('company_id', $companyId)
            ->betweenDates($start, $end)
            ->orderBy('date', 'asc')
            ->get();
    }

    // ==================== Report Cache ====================

    /**
     * Récupère un rapport en cache
     */
    public function getCachedReport(int $companyId, string $type, string $start, string $end): ?ReportCache
    {
        $start = Carbon::parse($start)->toDateString();
        $end = Carbon::parse($end)->toDateString();

        return ReportCache::where('company_id', $companyId)
            ->byType($type)
            ->forPeriod($start, $end)
            ->valid()
            ->first();
    }

    /**
     * Sauvegarde un rapport en cache
     */
    public function cacheReport(
        int $companyId,
        string $type,
        string $start,
        string $end,
        array $data,
        int $ttl = 3600
    ): ReportCache {
        $start = Carbon::parse($start)->toDateString();
        $end = Carbon::parse($end)->toDateString();

        return ReportCache::updateOrCreate(
            [
                'company_id' => $companyId,
                'report_type' => $type,
                'period_start' => $start,
                'period_end' => $end,
            ],
            [
                'data' => $data,
                'generated_at' => now(),
                'expires_at' => now()->addSeconds($ttl),
            ]
        );
    }

    /**
     * Nettoie les caches expirés
     */
    public function cleanExpiredCache(): int
    {
        return ReportCache::where('expires_at', '<', now())->delete();
    }

    // ==================== Report Data ====================

    /**
     * Génère un résumé des paiements
     */
    public function getPaymentSummary(int $companyId, string $start, string $end): array
    {
        $payments = Payment::forCompany($companyId)
            ->betweenDates($start, $end);

        $total = (clone $payments)->count();
        $successful = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->count();
        $failed = (clone $payments)->where('status', PaymentStatus::FAILED->value)->count();
        $cancelled = (clone $payments)->where('status', PaymentStatus::CANCELLED->value)->count();
        $pending = $payments->whereIn('status', [
            PaymentStatus::CREATED->value,
            PaymentStatus::PENDING->value,
            PaymentStatus::PROCESSING->value,
        ])->count();
        $refunded = (clone $payments)->where('status', PaymentStatus::REFUNDED->value)->count();

        $totalAmount = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->sum('amount');
        $totalFees = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->sum('fee');
        $netAmount = $totalAmount - $totalFees;

        // Par fournisseur
        $byProvider = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('provider_id, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('provider_id')
            ->with('provider')
            ->get();

        // Par jour
        $byDay = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'summary' => [
                'total_payments' => $total,
                'successful' => $successful,
                'failed' => $failed,
                'cancelled' => $cancelled,
                'pending' => $pending,
                'refunded' => $refunded,
                'success_rate' => $total > 0 ? round(($successful / $total) * 100, 2) : 0,
            ],
            'financial' => [
                'total_amount' => $totalAmount,
                'total_fees' => $totalFees,
                'net_amount' => $netAmount,
            ],
            'by_provider' => $byProvider->toArray(),
            'by_day' => $byDay->toArray(),
        ];
    }

    /**
     * Génère un rapport de revenus
     */
    public function getRevenueReport(int $companyId, string $start, string $end): array
    {
        $payments = Payment::forCompany($companyId)
            ->where('status', PaymentStatus::SUCCESS->value)
            ->betweenDates($start, $end);

        $totalRevenue = (clone $payments)->sum('amount');
        $totalFees = (clone $payments)->sum('fee');
        $netRevenue = $totalRevenue - $totalFees;

        // Revenus par jour
        $dailyRevenue = (clone $payments)->selectRaw('DATE(created_at) as date, SUM(amount) as revenue, SUM(fee) as fees')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // Revenus par devise
        $byCurrency = (clone $payments)->selectRaw('currency, SUM(amount) as total, SUM(fee) as fees')
            ->groupBy('currency')
            ->get();

        // Revenus par mois
        $monthlyRevenue = (clone $payments)->selectRaw(SqlExpression::yearMonth('created_at').' as month, SUM(amount) as revenue')
            ->groupBy('month')
            ->orderBy('month', 'asc')
            ->get();

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'summary' => [
                'total_revenue' => $totalRevenue,
                'total_fees' => $totalFees,
                'net_revenue' => $netRevenue,
                'average_transaction' => (clone $payments)->count() > 0
                    ? round($totalRevenue / (clone $payments)->count(), 2)
                    : 0,
            ],
            'daily' => $dailyRevenue->toArray(),
            'by_currency' => $byCurrency->toArray(),
            'monthly' => $monthlyRevenue->toArray(),
        ];
    }

    /**
     * Génère un rapport d'analyse par fournisseur
     */
    public function getProviderAnalytics(int $companyId, string $start, string $end): array
    {
        $payments = Payment::forCompany($companyId)
            ->betweenDates($start, $end);

        $byProvider = (clone $payments)->selectRaw('provider_id,
            COUNT(*) as total_count,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as success_count,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed_count,
            SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as total_amount,
            SUM(CASE WHEN status = ? THEN fee ELSE 0 END) as total_fees', [
            PaymentStatus::SUCCESS->value,
            PaymentStatus::FAILED->value,
            PaymentStatus::SUCCESS->value,
            PaymentStatus::SUCCESS->value,
        ])
            ->groupBy('provider_id')
            ->with('provider')
            ->get();

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'providers' => $byProvider->map(function (Payment $item): array {
                $totalCount = (int) $item->getAttribute('total_count');
                $successCount = (int) $item->getAttribute('success_count');
                $totalAmount = (float) $item->getAttribute('total_amount');
                $totalFees = (float) $item->getAttribute('total_fees');

                return [
                    'provider_id' => $item->provider_id,
                    'provider_name' => $item->provider->name ?? 'N/A',
                    'total_payments' => $totalCount,
                    'successful' => $successCount,
                    'failed' => (int) $item->getAttribute('failed_count'),
                    'success_rate' => $totalCount > 0
                        ? round(($successCount / $totalCount) * 100, 2)
                        : 0.0,
                    'total_amount' => $totalAmount,
                    'total_fees' => $totalFees,
                    'net_amount' => $totalAmount - $totalFees,
                ];
            })->toArray(),
        ];
    }

    /**
     * Génère un rapport des remboursements
     */
    public function getRefundReport(int $companyId, string $start, string $end): array
    {
        $refunds = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->betweenDates($start, $end);

        $total = (clone $refunds)->count();
        $successful = (clone $refunds)->where('status', RefundStatus::SUCCESS->value)->count();
        $failed = (clone $refunds)->where('status', RefundStatus::FAILED->value)->count();
        $pending = (clone $refunds)->where('status', RefundStatus::PENDING->value)->count();

        $totalAmount = (clone $refunds)->where('status', RefundStatus::SUCCESS->value)->sum('amount');

        // Par paiement
        $byPayment = (clone $refunds)->where('status', RefundStatus::SUCCESS->value)
            ->selectRaw('payment_id, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('payment_id')
            ->with('payment')
            ->get();

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'summary' => [
                'total_refunds' => $total,
                'successful' => $successful,
                'failed' => $failed,
                'pending' => $pending,
                'total_amount' => $totalAmount,
                'success_rate' => $total > 0 ? round(($successful / $total) * 100, 2) : 0,
            ],
            'by_payment' => $byPayment->toArray(),
        ];
    }
}
