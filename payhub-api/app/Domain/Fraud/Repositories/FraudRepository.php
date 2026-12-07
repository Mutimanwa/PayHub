<?php

/**
 * Repository pour la détection de fraude
 */

namespace App\Domain\Fraud\Repositories;

use App\Domain\Fraud\Models\FraudAlert;
use App\Domain\Fraud\Models\FraudRule;
use App\Shared\Enums\FraudAlertStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class FraudRepository
{
    // ==================== Règles ====================

    /**
     * Crée une règle de fraude
     */
    public function createRule(array $data): FraudRule
    {
        return FraudRule::create($data);
    }

    /**
     * Trouve une règle par son ID
     */
    public function findRuleById(int $id): ?FraudRule
    {
        return FraudRule::find($id);
    }

    /**
     * Récupère les règles d'une entreprise
     */
    public function getRulesByCompanyId(int $companyId): Collection
    {
        return FraudRule::forCompany($companyId)
            ->orderedByPriority()
            ->get();
    }

    /**
     * Récupère les règles actives d'une entreprise
     */
    public function getActiveRulesByCompanyId(int $companyId): Collection
    {
        return FraudRule::forCompany($companyId)
            ->active()
            ->orderedByPriority()
            ->get();
    }

    /**
     * Met à jour une règle
     */
    public function updateRule(FraudRule $rule, array $data): FraudRule
    {
        $rule->fill($data);
        $rule->save();

        return $rule;
    }

    /**
     * Supprime une règle
     */
    public function deleteRule(FraudRule $rule): bool
    {
        return $rule->delete();
    }

    /**
     * Active une règle
     */
    public function activateRule(int $id): void
    {
        FraudRule::where('id', $id)->update(['is_active' => true]);
    }

    /**
     * Désactive une règle
     */
    public function deactivateRule(int $id): void
    {
        FraudRule::where('id', $id)->update(['is_active' => false]);
    }

    // ==================== Alertes ====================

    /**
     * Crée une alerte de fraude
     */
    public function createAlert(array $data): FraudAlert
    {
        return FraudAlert::create($data);
    }

    /**
     * Trouve une alerte par son ID
     */
    public function findAlertById(int $id): ?FraudAlert
    {
        return FraudAlert::find($id);
    }

    /**
     * Récupère les alertes d'une entreprise
     */
    public function getAlertsByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return FraudAlert::whereHas('payment', function ($query) use ($companyId) {
            $query->where('company_id', $companyId);
        })
            ->with(['payment', 'rule', 'reviewer'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les alertes en attente
     */
    public function getPendingAlerts(?int $companyId = null, int $perPage = 15): LengthAwarePaginator
    {
        $query = FraudAlert::pending()->with(['payment', 'rule']);

        if ($companyId) {
            $query->whereHas('payment', function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
            });
        }

        return $query->orderBy('created_at', 'asc')
            ->paginate($perPage);
    }

    /**
     * Récupère les alertes pour un paiement
     */
    public function getAlertsByPaymentId(int $paymentId): Collection
    {
        return FraudAlert::forPayment($paymentId)
            ->with(['rule'])
            ->get();
    }

    /**
     * Met à jour une alerte
     */
    public function updateAlert(FraudAlert $alert, array $data): FraudAlert
    {
        $alert->fill($data);
        $alert->save();

        return $alert;
    }

    /**
     * Récupère les statistiques de fraude
     */
    public function getStats(?int $companyId = null): array
    {
        $query = FraudAlert::query();

        if ($companyId) {
            $query->whereHas('payment', function ($q) use ($companyId) {
                $q->where('company_id', $companyId);
            });
        }

        $total = $query->count();
        $pending = $query->pending()->count();
        $confirmed = $query->where('status', FraudAlertStatus::CONFIRMED->value)->count();
        $falsePositives = $query->where('status', FraudAlertStatus::FALSE_POSITIVE->value)->count();
        $avgScore = $query->avg('score');

        return [
            'total_alerts' => $total,
            'pending_alerts' => $pending,
            'confirmed_fraud' => $confirmed,
            'false_positives' => $falsePositives,
            'false_positive_rate' => $total > 0 ? round(($falsePositives / $total) * 100, 2) : 0,
            'average_risk_score' => round($avgScore ?? 0, 2),
            'rules_count' => FraudRule::forCompany($companyId ?? 0)->count(),
            'active_rules' => FraudRule::forCompany($companyId ?? 0)->active()->count(),
        ];
    }
}
