<?php

/**
 * Repository pour les journaux d'audit
 */
namespace App\Domain\Audit\Repositories;

use App\Domain\Audit\Models\AuditLog;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class AuditRepository
{
    /**
     * Crée un nouveau log d'audit
     */
    public function create(array $data): AuditLog
    {
        $data['created_at'] = $data['created_at'] ?? now();

        return AuditLog::create($data);
    }

    /**
     * Trouve un log par son ID
     */
    public function findById(int $id): ?AuditLog
    {
        return AuditLog::find($id);
    }

    /**
     * Récupère les logs d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return AuditLog::forCompany($companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les logs d'un utilisateur
     */
    public function getByUserId(int $userId, int $perPage = 15): LengthAwarePaginator
    {
        return AuditLog::byUser($userId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les logs par action
     */
    public function getByAction(string $action, int $perPage = 15): LengthAwarePaginator
    {
        return AuditLog::withAction($action)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les logs d'une ressource
     */
    public function getByResource(string $resourceType, int $resourceId, int $perPage = 15): LengthAwarePaginator
    {
        return AuditLog::withResourceType($resourceType)
            ->where('resource_id', $resourceId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les logs critiques
     */
    public function getCriticalLogs(int $perPage = 15): LengthAwarePaginator
    {
        return AuditLog::critical()
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les logs par période
     */
    public function getByPeriod(string $start, string $end, int $perPage = 15): LengthAwarePaginator
    {
        return AuditLog::betweenDates($start, $end)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Recherche des logs
     */
    public function search(string $search, int $companyId = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = AuditLog::search($search);

        if ($companyId) {
            $query->forCompany($companyId);
        }

        return $query->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Supprime les logs de plus de X jours
     */
    public function deleteOlderThan(int $days): int
    {
        return AuditLog::where('created_at', '<', now()->subDays($days))->delete();
    }

    /**
     * Récupère les statistiques d'audit
     */
    public function getStats(int $companyId = null): array
    {
        $query = AuditLog::query();

        if ($companyId) {
            $query->forCompany($companyId);
        }

        $total = $query->count();
        $critical = $query->critical()->count();

        $actions = $query->selectRaw('action, COUNT(*) as count')
            ->groupBy('action')
            ->get()
            ->pluck('count', 'action')
            ->toArray();

        $categories = [];
        foreach (AuditAction::cases() as $action) {
            $category = $action->category();
            if (!isset($categories[$category])) {
                $categories[$category] = 0;
            }
            $categories[$category] += $actions[$action->value] ?? 0;
        }

        return [
            'total_logs' => $total,
            'critical_logs' => $critical,
            'actions_count' => count($actions),
            'most_frequent_actions' => $this->getMostFrequentActions($companyId, 5),
            'categories' => $categories,
            'period' => [
                'oldest' => $query->min('created_at'),
                'latest' => $query->max('created_at'),
            ],
        ];
    }

    /**
     * Récupère les actions les plus fréquentes
     */
    private function getMostFrequentActions(int $companyId = null, int $limit = 5): array
    {
        $query = AuditLog::selectRaw('action, COUNT(*) as count')
            ->groupBy('action')
            ->orderBy('count', 'desc');

        if ($companyId) {
            $query->forCompany($companyId);
        }

        return $query->limit($limit)
            ->get()
            ->toArray();
    }
}