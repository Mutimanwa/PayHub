<?php

/**
 * Service de détection de fraude
 * Évalue les transactions contre les règles configurées
 */

namespace App\Domain\Fraud\Services;

use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Fraud\Repositories\FraudRepository;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\FraudAlertStatus;

class FraudDetectionService
{
    public function __construct(
        private readonly FraudRepository $fraudRepository
    ) {}

    /**
     * Évalue une transaction pour détecter la fraude
     */
    public function evaluatePayment(Payment $payment, array $context = []): array
    {
        $company = $payment->company;
        $rules = $this->fraudRepository->getActiveRulesByCompanyId($company->id);

        if ($rules->isEmpty()) {
            return [
                'detected' => false,
                'alerts' => [],
                'blocked' => false,
            ];
        }

        $alerts = [];
        $blocked = false;
        $maxScore = 0;

        // Préparer les données d'évaluation
        $data = $this->prepareEvaluationData($payment, $context);

        foreach ($rules as $rule) {
            if ($rule->evaluate($data)) {
                // Calculer le score (basé sur la priorité)
                $score = $this->calculateScore($rule, $data);

                // Créer l'alerte
                $alert = $this->fraudRepository->createAlert([
                    'payment_id' => $payment->id,
                    'rule_id' => $rule->id,
                    'score' => $score,
                    'status' => FraudAlertStatus::PENDING->value,
                ]);

                $alerts[] = [
                    'alert' => $alert,
                    'rule' => $rule,
                    'score' => $score,
                ];

                $maxScore = max($maxScore, $score);

                // Vérifier si l'action est bloquante
                if ($rule->isBlocking()) {
                    $blocked = true;
                }
            }
        }

        // Si des alertes sont détectées, mettre à jour le paiement
        if (! empty($alerts)) {
            // Mettre à jour les métadonnées du paiement
            $payment->metadata = array_merge($payment->metadata ?? [], [
                'fraud' => [
                    'detected' => true,
                    'score' => $maxScore,
                    'alerts_count' => count($alerts),
                    'blocked' => $blocked,
                ],
            ]);
            $payment->save();
        }

        return [
            'detected' => ! empty($alerts),
            'alerts' => $alerts,
            'blocked' => $blocked,
            'max_score' => $maxScore,
        ];
    }

    /**
     * Prépare les données pour l'évaluation
     */
    private function prepareEvaluationData(Payment $payment, array $context): array
    {
        // Compter les tentatives pour ce client (email/phone)
        $attempts = Payment::where('company_id', $payment->company_id)
            ->where(function ($query) use ($payment) {
                $query->where('customer_email', $payment->customer_email)
                    ->orWhere('customer_phone', $payment->customer_phone);
            })
            ->where('created_at', '>', now()->subHours(24))
            ->count();

        return [
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'email' => $payment->customer_email,
            'phone' => $payment->customer_phone,
            'ip' => $context['ip'] ?? $payment->ip_address,
            'user_agent' => $context['user_agent'] ?? $payment->user_agent,
            'billing_country' => $context['billing_country'] ?? null,
            'ip_country' => $context['ip_country'] ?? null,
            'attempts' => $attempts,
            'velocity' => $attempts, // Nombre de tentatives
        ];
    }

    /**
     * Calcule un score de risque pour une règle
     */
    private function calculateScore(FraudRule $rule, array $data): float
    {
        $baseScore = 0.5; // Score de base

        // Ajuster selon le type de condition
        switch ($rule->condition_type->value) {
            case 'amount_threshold':
                $thresholdMinor = max(1, (int) ($rule->condition_value['threshold'] ?? 1000));
                $baseScore = min(1, ((int) $data['amount'] / $thresholdMinor));
                break;
            case 'high_velocity':
                $baseScore = min(1, ($data['velocity'] / ($rule->condition_value['threshold'] ?? 10)));
                break;
            case 'multiple_attempts':
                $baseScore = min(1, ($data['attempts'] / ($rule->condition_value['max_attempts'] ?? 5)));
                break;
            case 'ip_blacklist':
            case 'email_blacklist':
            case 'phone_blacklist':
                $baseScore = 0.95;
                break;
            case 'geographic_anomaly':
                $baseScore = 0.7;
                break;
            default:
                $baseScore = 0.5;
        }

        // Ajuster selon l'action
        if ($rule->isBlocking()) {
            $baseScore = min(1, $baseScore * 1.2);
        }

        // Ajuster selon la priorité
        $priorityFactor = 1 + (($rule->priority ?? 0) / 100);
        $score = min(1, $baseScore * $priorityFactor);

        return round($score, 2);
    }

    /**
     * Récupère les statistiques de fraude
     */
    public function getFraudStats(int $companyId): array
    {
        return $this->fraudRepository->getStats($companyId);
    }

    /**
     * Revient sur une alerte de fraude
     */
    public function reviewAlert(int $alertId, int $reviewerId, string $status): void
    {
        $alert = $this->fraudRepository->findAlertById($alertId);

        if (! $alert) {
            throw new \InvalidArgumentException('Alerte non trouvée.');
        }

        if (! $alert->isPending()) {
            throw new \InvalidArgumentException('Cette alerte a déjà été revue.');
        }

        $statusEnum = FraudAlertStatus::tryFrom($status);

        if (! $statusEnum) {
            throw new \InvalidArgumentException('Statut invalide.');
        }

        $alert->markAsReviewed($reviewerId, $statusEnum);
    }
}
