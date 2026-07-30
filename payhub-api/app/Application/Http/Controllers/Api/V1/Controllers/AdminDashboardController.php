<?php

/**
 * Contrôleur du tableau de bord administrateur
 */
namespace App\Application\Http\Controllers\Api\V1\Controllers;

use App\Application\Http\Controllers\Controller;
use App\Domain\AdminDashboard\Services\AdminDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function __construct(
        private readonly AdminDashboardService $dashboardService
    ) {}

    /**
     * Récupère le résumé du tableau de bord
     */
    public function index(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary,
        ]);
    }

    /**
     * Récupère uniquement les métriques
     */
    public function metrics(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary['metrics'],
        ]);
    }

    /**
     * Récupère les données des graphiques
     */
    public function charts(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary['charts'],
        ]);
    }

    /**
     * Récupère l'activité récente
     */
    public function activity(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary['recent_activity'],
        ]);
    }

    /**
     * Récupère les statistiques de performance
     */
    public function performance(): JsonResponse
    {
        $stats = $this->dashboardService->getPerformanceStats();

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Récupère le statut du système
     */
    public function systemStatus(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary['system_status'],
        ]);
    }

    /**
     * Récupère les alertes système
     */
    public function alerts(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary['alerts'],
        ]);
    }

    /**
     * Récupère les entreprises les plus actives
     */
    public function topCompanies(): JsonResponse
    {
        $summary = $this->dashboardService->getSummary();

        return response()->json([
            'success' => true,
            'data' => $summary['top_companies'],
        ]);
    }
}