<?php

/**
 * Contrôleur de gestion des rapports
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Domain\Merchant\Models\Company;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Reporting\Models\ReportCache;
use App\Domain\Reporting\Services\ReportingService;
use App\Shared\Enums\ReportType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportingController extends Controller
{
    public function __construct(
        private readonly ReportingService $reportingService
    ) {}

    /**
     * Génère un rapport
     */
    public function generate(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $request->validate([
            'type' => ['required', 'string', Rule::in(array_column(ReportType::cases(), 'value'))],
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
            'format' => ['nullable', 'string', 'in:json,csv'],
            'use_cache' => ['nullable', 'boolean'],
            'cache_ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
        ]);

        $type = $request->input('type');
        $start = $request->input('start');
        $end = $request->input('end');
        $format = $request->input('format', 'json');
        $useCache = $request->input('use_cache', true);
        $cacheTtl = $request->input('cache_ttl', 3600);

        if ($format === 'csv') {
            $report = $this->reportingService->exportReport(
                $company,
                $type,
                $start,
                $end,
                'csv'
            );

            return response()->json([
                'success' => true,
                'data' => $report,
                'message' => 'Rapport exporté en CSV.',
            ]);
        }

        $report = $this->reportingService->generateReport(
            $company,
            $type,
            $start,
            $end,
            $useCache,
            $cacheTtl
        );

        return response()->json([
            'success' => true,
            'data' => $report,
        ]);
    }

    /**
     * Récupère le résumé du tableau de bord
     */
    public function dashboard(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $summary = $this->reportingService->getDashboardSummary($company);

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    /**
     * Récupère les résumés journaliers
     */
    public function dailySummaries(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $request->validate([
            'start' => ['nullable', 'date'],
            'end' => ['nullable', 'date', 'after_or_equal:start'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $end = $request->input('end', now()->toDateString());
        $days = $request->input('days', 30);
        $start = $request->input('start', now()->subDays($days)->toDateString());

        $summaries = DailySummary::where('company_id', $company->id)
            ->betweenDates($start, $end)
            ->orderBy('date', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $summaries,
        ]);
    }

    /**
     * Génère les résumés journaliers manquants
     */
    public function generateSummaries(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $days = $request->input('days', 30);
        $generated = $this->reportingService->generateMissingDailySummaries($company, $days);

        return response()->json([
            'success' => true,
            'message' => "{$generated} résumés journaliers générés.",
            'data' => ['generated' => $generated],
        ]);
    }

    /**
     * Nettoie les caches de rapport
     */
    public function cleanCache(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $deleted = ReportCache::where('company_id', $company->id)
            ->where('expires_at', '<', now())
            ->delete();

        return response()->json([
            'success' => true,
            'message' => "{$deleted} caches expirés supprimés.",
            'data' => ['deleted' => $deleted],
        ]);
    }
}
