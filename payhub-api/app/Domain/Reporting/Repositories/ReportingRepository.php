<?php

/**
 * Repository pour les rapports
 */
namespace App\Domain\Reporting\Repositories;

use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use App\Domain\Payout\Models\Payout;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Reporting\Models\ReportCache;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Enums\PayoutStatus;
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

        $totalPayments = $payments->count();
        $totalAmount = $payments->where('status', PaymentStatus::SUCCESS->value)->sum('amount');
        $totalFees = $payments->where('status', PaymentStatus::SUCCESS->value)->sum('fee');
        $successfulPayments = $payments->where('status', PaymentStatus::SUCCESS->value)->count();

        // Statistiques des remboursements
        $refunds = Refund::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })->whereBetween('created_at', [$startOfDay, $endOfDay]);

        $totalRefunds = $refunds->count();
        $refundAmount = $refunds->where('status', RefundStatus::SUCCESS->value)->sum('amount');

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

        $total = $payments->count();
        $successful = $payments->where('status', PaymentStatus::SUCCESS->value)->count();
        $failed = $payments->where('status', PaymentStatus::FAILED->value)->count();
        $cancelled = $payments->where('status', PaymentStatus::CANCELLED->value)->count();
        $pending = $payments->whereIn('status', [
            PaymentStatus::CREATED->value,
            PaymentStatus::PENDING->value,
            PaymentStatus::PROCESSING->value,
        ])->count();
        $refunded = $payments->where('status', PaymentStatus::REFUNDED->value)->count();

        $totalAmount = $payments->where('status', PaymentStatus::SUCCESS->value)->sum('amount');
        $totalFees = $payments->where('status', PaymentStatus::SUCCESS->value)->sum('fee');
        $netAmount = $totalAmount - $totalFees;

        // Par fournisseur
        $byProvider = $payments->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('provider_id, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('provider_id')
            ->with('provider')
            ->get();

        // Par jour
        $byDay = $payments->where('status', PaymentStatus::SUCCESS->value)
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

        $totalRevenue = $payments->sum('amount');
        $totalFees = $payments->sum('fee');
        $netRevenue = $totalRevenue - $totalFees;

        // Revenus par jour
        $dailyRevenue = $payments->selectRaw('DATE(created_at) as date, SUM(amount) as revenue, SUM(fee) as fees')
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        // Revenus par devise
        $byCurrency = $payments->selectRaw('currency, SUM(amount) as total, SUM(fee) as fees')
            ->groupBy('currency')
            ->get();

        // Revenus par mois
        $monthlyRevenue = $payments->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, SUM(amount) as revenue')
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
                'average_transaction' => $payments->count() > 0
                    ? round($totalRevenue / $payments->count(), 2)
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

        $byProvider = $payments->selectRaw('provider_id, 
            COUNT(*) as total_count,
            SUM(CASE WHEN status = "success" THEN 1 ELSE 0 END) as success_count,
            SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed_count,
            SUM(CASE WHEN status = "success" THEN amount ELSE 0 END) as total_amount,
            SUM(CASE WHEN status = "success" THEN fee ELSE 0 END) as total_fees')
            ->groupBy('provider_id')
            ->with('provider')
            ->get();

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'providers' => $byProvider->map(function ($item) {
                return [
                    'provider_id' => $item->provider_id,
                    'provider_name' => $item->provider?->name ?? 'N/A',
                    'total_payments' => $item->total_count,
                    'successful' => $item->success_count,
                    'failed' => $item->failed_count,
                    'success_rate' => $item->total_count > 0
                        ? round(($item->success_count / $item->total_count) * 100, 2)
                        : 0,
                    'total_amount' => $item->total_amount,
                    'total_fees' => $item->total_fees,
                    'net_amount' => $item->total_amount - $item->total_fees,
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

        $total = $refunds->count();
        $successful = $refunds->where('status', RefundStatus::SUCCESS->value)->count();
        $failed = $refunds->where('status', RefundStatus::FAILED->value)->count();
        $pending = $refunds->where('status', RefundStatus::PENDING->value)->count();

        $totalAmount = $refunds->where('status', RefundStatus::SUCCESS->value)->sum('amount');

        // Par paiement
        $byPayment = $refunds->where('status', RefundStatus::SUCCESS->value)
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