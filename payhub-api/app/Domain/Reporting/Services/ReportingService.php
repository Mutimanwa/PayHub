<?php

/**
 * Service de gestion des rapports
 * Génère et met en cache les rapports
 */

namespace App\Domain\Reporting\Services;

use App\Domain\Fraud\Models\FraudAlert;
use App\Domain\Merchant\Models\Company;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Reporting\Repositories\ReportingRepository;
use App\Shared\Enums\ReportType;

class ReportingService
{
    public function __construct(
        private readonly ReportingRepository $reportingRepository
    ) {}

    /**
     * Génère un rapport avec mise en cache
     */
    public function generateReport(
        Company $company,
        string $type,
        string $start,
        string $end,
        bool $useCache = true,
        int $cacheTtl = 3600
    ): array {
        // Vérifier le cache
        if ($useCache) {
            $cached = $this->reportingRepository->getCachedReport(
                $company->id,
                $type,
                $start,
                $end
            );

            if ($cached) {
                return $cached->data;
            }
        }

        // Générer le rapport
        $data = $this->generateReportData($company, $type, $start, $end);

        // Mettre en cache
        if ($useCache) {
            $this->reportingRepository->cacheReport(
                $company->id,
                $type,
                $start,
                $end,
                $data,
                $cacheTtl
            );
        }

        return $data;
    }

    /**
     * Génère les données du rapport
     */
    private function generateReportData(Company $company, string $type, string $start, string $end): array
    {
        return match ($type) {
            ReportType::PAYMENTS_SUMMARY->value => $this->reportingRepository->getPaymentSummary($company->id, $start, $end),
            ReportType::REVENUE->value => $this->reportingRepository->getRevenueReport($company->id, $start, $end),
            ReportType::PROVIDER_ANALYTICS->value => $this->reportingRepository->getProviderAnalytics($company->id, $start, $end),
            ReportType::REFUNDS->value => $this->reportingRepository->getRefundReport($company->id, $start, $end),
            default => throw new \InvalidArgumentException('Type de rapport non supporté.'),
        };
    }

    /**
     * Génère un résumé du tableau de bord
     */
    public function getDashboardSummary(Company $company): array
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $weekAgo = now()->subWeek()->toDateString();
        $monthAgo = now()->subMonth()->toDateString();

        // Aujourd'hui
        $todaySummary = $this->reportingRepository->getPaymentSummary(
            $company->id,
            $today,
            $today
        );

        // Cette semaine
        $weekSummary = $this->reportingRepository->getPaymentSummary(
            $company->id,
            $weekAgo,
            $today
        );

        // Ce mois
        $monthSummary = $this->reportingRepository->getPaymentSummary(
            $company->id,
            $monthAgo,
            $today
        );

        // Statistiques de fraude
        $fraudStats = FraudAlert::whereHas('payment', function ($query) use ($company) {
            $query->where('company_id', $company->id);
        })->get();

        return [
            'today' => [
                'payments' => $todaySummary['summary']['total_payments'],
                'amount' => $todaySummary['financial']['total_amount'],
                'success_rate' => $todaySummary['summary']['success_rate'],
                'pending' => $todaySummary['summary']['pending'],
            ],
            'week' => [
                'payments' => $weekSummary['summary']['total_payments'],
                'amount' => $weekSummary['financial']['total_amount'],
                'success_rate' => $weekSummary['summary']['success_rate'],
            ],
            'month' => [
                'payments' => $monthSummary['summary']['total_payments'],
                'amount' => $monthSummary['financial']['total_amount'],
                'success_rate' => $monthSummary['summary']['success_rate'],
            ],
            'fraud' => [
                'alerts' => $fraudStats->count(),
                'pending' => $fraudStats->where('status', 'pending')->count(),
                'confirmed' => $fraudStats->where('status', 'confirmed_fraud')->count(),
            ],
            'wallet' => [
                'balance' => $company->wallets()->sum('balance'),
                'available' => $company->wallets()->sum('balance') - $company->wallets()->sum('frozen_amount'),
            ],
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Génère les résumés journaliers pour les jours manquants
     */
    public function generateMissingDailySummaries(Company $company, int $days = 30): int
    {
        $generated = 0;

        for ($i = 0; $i < $days; $i++) {
            $date = now()->subDays($i)->toDateString();

            // Vérifier si le résumé existe déjà
            $existing = DailySummary::where('company_id', $company->id)
                ->where('date', $date)
                ->exists();

            if (! $existing) {
                $this->reportingRepository->generateDailySummaries((int) $company->id, $date);
                $generated++;
            }
        }

        return $generated;
    }

    /**
     * Exporte un rapport dans un format donné
     */
    public function exportReport(
        Company $company,
        string $type,
        string $start,
        string $end,
        string $format = 'csv'
    ): array {
        // Générer les données
        $data = $this->generateReport($company, $type, $start, $end, false);

        // Exporter selon le format
        return match ($format) {
            'csv' => $this->exportToCsv($data),
            'json' => $this->exportToJson($data),
            default => throw new \InvalidArgumentException('Format non supporté.'),
        };
    }

    /**
     * Exporte en CSV
     */
    private function exportToCsv(array $data): array
    {
        // Logique d'export CSV
        return [
            'format' => 'csv',
            'headers' => ['Clé', 'Valeur'],
            'rows' => $this->flattenArray($data),
        ];
    }

    /**
     * Exporte en JSON
     */
    private function exportToJson(array $data): array
    {
        return [
            'format' => 'json',
            'data' => $data,
        ];
    }

    /**
     * Aplatit un tableau pour l'export CSV
     */
    private function flattenArray(array $data, string $prefix = ''): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $newKey = $prefix ? $prefix.'.'.$key : $key;

            if (is_array($value)) {
                $result = array_merge($result, $this->flattenArray($value, $newKey));
            } else {
                $result[$newKey] = $value;
            }
        }

        return $result;
    }
}
