<?php

/**
 * Contrôleur de gestion des journaux d'audit
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Resources\AuditLogResource;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Services\AuditService;
use App\Domain\Merchant\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    /**
     * Liste les logs d'audit d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $perPage = $request->input('per_page', 15);
        $search = $request->input('search');

        if ($search) {
            $logs = $this->auditService->searchLogs($search, $companyId, $perPage);
        } else {
            $logs = $this->auditService->getLogsForCompany($companyId, $perPage);
        }

        return response()->json([
            'success' => true,
            'data' => AuditLogResource::collection($logs),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    /**
     * Affiche les détails d'un log
     */
    public function show(int $companyId, int $logId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $log = AuditLog::where('company_id', $companyId)
            ->with(['user', 'company'])
            ->findOrFail($logId);

        return response()->json([
            'success' => true,
            'data' => new AuditLogResource($log),
        ]);
    }

    /**
     * Liste les logs critiques
     */
    public function critical(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $perPage = $request->input('per_page', 15);
        $logs = AuditLog::forCompany($companyId)
            ->critical()
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => AuditLogResource::collection($logs),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    /**
     * Récupère les statistiques d'audit
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $stats = $this->auditService->getStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    /**
     * Récupère les logs par période
     */
    public function byPeriod(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = $request->input('per_page', 15);
        $logs = AuditLog::forCompany($companyId)
            ->betweenDates($request->input('start'), $request->input('end'))
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => AuditLogResource::collection($logs),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    /**
     * Exporte les logs en CSV
     */
    public function export(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $request->validate([
            'start' => ['nullable', 'date'],
            'end' => ['nullable', 'date'],
            'format' => ['nullable', 'string', 'in:csv,json'],
        ]);

        $query = AuditLog::forCompany($companyId);

        if ($request->has('start')) {
            $query->where('created_at', '>=', $request->input('start'));
        }

        if ($request->has('end')) {
            $query->where('created_at', '<=', $request->input('end'));
        }

        $logs = $query->orderBy('created_at', 'desc')->get();

        // TODO: Générer l'export selon le format

        return response()->json([
            'success' => true,
            'message' => 'Export généré avec succès.',
            'data' => [
                'total' => $logs->count(),
                'logs' => AuditLogResource::collection($logs),
            ],
        ]);
    }
}
