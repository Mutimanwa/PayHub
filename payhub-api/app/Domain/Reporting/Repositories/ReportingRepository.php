<?php

/**
 * Repository pour les rapports
 */

namespace App\Domain\Reporting\Repositories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Refund\Models\Refund;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Reporting\Models\ReportCache;
use App\Shared\Enums\PaymentStatus;
use App\Shared\Enums\RefundStatus;
use App\Shared\Support\Currency;
use App\Shared\Support\Money;
use App\Shared\Support\SqlExpression;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportingRepository
{
    // ==================== Daily Summaries ====================

    /**
     * Génère un résumé journalier
     */
    public function generateDailySummary(int $companyId, string $date, ?string $currency = null): DailySummary
    {
        $summaries = $this->generateDailySummaries($companyId, $date, $currency);
        $defaultCurrency = $currency ?? (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');

        return $summaries->firstWhere('currency', $defaultCurrency) ?? $summaries->firstOrFail();
    }

    /**
     * Génère un résumé journalier PAR DEVISE (unités mineures entières).
     *
     * @return Collection<int, DailySummary>
     */
    public function generateDailySummaries(int $companyId, string $date, ?string $currency = null): Collection
    {
        $dateTime = Carbon::parse($date);
        $startOfDay = $dateTime->copy()->startOfDay();
        $endOfDay = $dateTime->copy()->endOfDay();
        $defaultCurrency = (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');

        $basePayments = fn () => Payment::withoutTenancy()
            ->forCompany($companyId)
            ->whereBetween('created_at', [$startOfDay, $endOfDay]);

        $baseRefunds = fn () => Refund::withoutTenancy()
            ->whereHas('payment', fn ($q) => $q->where('company_id', $companyId))
            ->whereBetween('created_at', [$startOfDay, $endOfDay]);

        if ($currency !== null) {
            $currencies = [Currency::normalize($currency)];
        } else {
            $currencies = $basePayments()->distinct()->pluck('currency')
                ->merge($baseRefunds()->join('payments', 'payments.id', '=', 'refunds.payment_id')->distinct()->pluck('payments.currency'))
                ->push($defaultCurrency)
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $result = new Collection;

        foreach ($currencies as $cur) {
            $cur = Currency::normalize((string) $cur);
            $payments = $basePayments()->where('currency', $cur);
            $refunds = $baseRefunds()->whereHas('payment', fn ($q) => $q->where('currency', $cur));

            $totalPayments = (clone $payments)->count();
            $successfulPayments = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->count();
            $totalAmount = (int) (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->sum('amount');
            $totalFees = (int) (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->sum('fee');
            $totalRefunds = (clone $refunds)->count();
            $refundAmount = (int) (clone $refunds)->where('status', RefundStatus::SUCCESS->value)->sum('amount');

            $successRate = $totalPayments > 0
                ? round(($successfulPayments / $totalPayments) * 100, 2)
                : 0;

            $result->push(DailySummary::withoutTenancy()->updateOrCreate(
                [
                    'company_id' => $companyId,
                    'date' => Carbon::parse($date)->toDateString(),
                    'currency' => $cur,
                ],
                [
                    'total_payments' => $totalPayments,
                    'total_amount' => $totalAmount,
                    'total_fees' => $totalFees,
                    'total_refunds' => $totalRefunds,
                    'refund_amount' => $refundAmount,
                    'success_rate' => $successRate,
                ]
            ));
        }

        return $result;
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

        $defaultCurrency = (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');
        $totalAmount = (int) (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->where('currency', $defaultCurrency)->sum('amount');
        $totalFees = (int) (clone $payments)->where('status', PaymentStatus::SUCCESS->value)->where('currency', $defaultCurrency)->sum('fee');
        $netAmount = $totalAmount - $totalFees;

        $financialByCurrency = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('currency, SUM(amount) as total_amount, SUM(fee) as total_fees')
            ->groupBy('currency')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->currency => [
                'total_amount' => (int) $row->getAttribute('total_amount'),
                'total_fees' => (int) $row->getAttribute('total_fees'),
                'net_amount' => (int) $row->getAttribute('total_amount') - (int) $row->getAttribute('total_fees'),
            ]])
            ->all();

        // Par fournisseur et devise
        $byProvider = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('provider_id, currency, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('provider_id', 'currency')
            ->with('provider')
            ->get();

        // Par jour et devise
        $byDay = (clone $payments)->where('status', PaymentStatus::SUCCESS->value)
            ->selectRaw('DATE(created_at) as date, currency, COUNT(*) as count, SUM(amount) as total')
            ->groupBy('date', 'currency')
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
                'currency' => $defaultCurrency,
                'total_amount' => $totalAmount,
                'total_fees' => $totalFees,
                'net_amount' => $netAmount,
                'by_currency' => $financialByCurrency,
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

        $defaultCurrency = (string) (Company::withoutTenancy()->whereKey($companyId)->value('default_currency') ?? 'EUR');
        $totalRevenue = (int) (clone $payments)->where('currency', $defaultCurrency)->sum('amount');
        $totalFees = (int) (clone $payments)->where('currency', $defaultCurrency)->sum('fee');
        $netRevenue = $totalRevenue - $totalFees;

        // Revenus par jour et devise
        $dailyRevenue = (clone $payments)->selectRaw('DATE(created_at) as date, currency, SUM(amount) as revenue, SUM(fee) as fees')
            ->groupBy('date', 'currency')
            ->orderBy('date', 'asc')
            ->get();

        // Revenus par devise
        $byCurrency = (clone $payments)->selectRaw('currency, SUM(amount) as total, SUM(fee) as fees')
            ->groupBy('currency')
            ->get();

        // Revenus par mois
        $monthlyRevenue = (clone $payments)->selectRaw(SqlExpression::yearMonth('created_at').' as month, currency, SUM(amount) as revenue')
            ->groupBy('month', 'currency')
            ->orderBy('month', 'asc')
            ->get();

        return [
            'period' => [
                'start' => $start,
                'end' => $end,
            ],
            'summary' => [
                'currency' => $defaultCurrency,
                'total_revenue' => $totalRevenue,
                'total_fees' => $totalFees,
                'net_revenue' => $netRevenue,
                'average_transaction' => (clone $payments)->where('currency', $defaultCurrency)->count() > 0
                    ? Money::ofMinor($totalRevenue, $defaultCurrency)
                        ->divide((clone $payments)->where('currency', $defaultCurrency)->count())
                        ->minorAmount()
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
            currency,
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
            ->groupBy('provider_id', 'currency')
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
                $totalAmount = (int) $item->getAttribute('total_amount');
                $totalFees = (int) $item->getAttribute('total_fees');

                return [
                    'provider_id' => $item->provider_id,
                    'currency' => (string) $item->getAttribute('currency'),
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
