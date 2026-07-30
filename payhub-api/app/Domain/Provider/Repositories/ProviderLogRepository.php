<?php

/**
 * Repository pour les logs des fournisseurs
 */
namespace App\Domain\Provider\Repositories;

use App\Domain\Provider\Models\ProviderLog;
use Illuminate\Pagination\LengthAwarePaginator;

class ProviderLogRepository
{
    /**
     * Crée un nouveau log
     */
    public function create(array $data): ProviderLog
    {
        return ProviderLog::create($data);
    }

    /**
     * Récupère les logs d'un fournisseur
     */
    public function getByProviderId(int $providerId, int $perPage = 15): LengthAwarePaginator
    {
        return ProviderLog::forProvider($providerId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les logs d'un paiement
     */
    public function getByPaymentId(int $paymentId): array
    {
        return ProviderLog::where('payment_id', $paymentId)
            ->orderBy('created_at', 'asc')
            ->get()
            ->toArray();
    }

    /**
     * Récupère les logs d'erreur
     */
    public function getErrors(int $perPage = 15): LengthAwarePaginator
    {
        return ProviderLog::errors()
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Supprime les logs de plus de X jours
     */
    public function deleteOlderThan(int $days): int
    {
        return ProviderLog::where('created_at', '<', now()->subDays($days))->delete();
    }

    /**
     * Calcule le temps de réponse moyen d'un fournisseur
     */
    public function getAverageResponseTime(int $providerId): ?float
    {
        return ProviderLog::forProvider($providerId)
            ->whereNotNull('duration_ms')
            ->avg('duration_ms');
    }

    /**
     * Calcule le taux de succès d'un fournisseur
     */
    public function getSuccessRate(int $providerId): float
    {
        $total = ProviderLog::forProvider($providerId)->count();
        
        if ($total === 0) {
            return 0;
        }
        
        $success = ProviderLog::forProvider($providerId)
            ->where('http_code', '<', 400)
            ->count();
        
        return round(($success / $total) * 100, 2);
    }
}