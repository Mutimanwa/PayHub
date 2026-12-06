<?php

/**
 * Modèle représentant une règle de détection de fraude
 * Définit les conditions et actions à prendre
 */

namespace App\Domain\Fraud\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\FraudRuleAction;
use App\Shared\Enums\FraudRuleConditionType;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FraudRule extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'name',
        'condition_type',
        'condition_value',
        'action',
        'priority',
        'is_active',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'condition_type' => FraudRuleConditionType::class,
        'action' => FraudRuleAction::class,
        'condition_value' => 'array',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Relation : La règle appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La règle a plusieurs alertes
     *
     * @return HasMany<FraudAlert, $this>
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(FraudAlert::class);
    }

    /**
     * Raccourci pour obtenir le type de condition label
     */
    public function getConditionTypeLabelAttribute(): string
    {
        return $this->condition_type?->label() ?? $this->condition_type;
    }

    /**
     * Raccourci pour obtenir l'action label
     */
    public function getActionLabelAttribute(): string
    {
        return $this->action?->label() ?? $this->action;
    }

    /**
     * Vérifie si la règle est active
     */
    public function isActive(): bool
    {
        return $this->is_active;
    }

    /**
     * Vérifie si l'action est bloquante
     */
    public function isBlocking(): bool
    {
        return $this->action?->isBlocking() ?? false;
    }

    /**
     * Vérifie si l'action nécessite une revue
     */
    public function requiresReview(): bool
    {
        return $this->action?->requiresReview() ?? false;
    }

    /**
     * Évalue la règle sur une transaction
     */
    public function evaluate(array $data): bool
    {
        $conditionValue = $this->condition_value;
        $threshold = $conditionValue['threshold'] ?? null;
        $values = $conditionValue['values'] ?? [];
        $maxAttempts = $conditionValue['max_attempts'] ?? null;

        switch ($this->condition_type->value) {
            case FraudRuleConditionType::AMOUNT_THRESHOLD->value:
                $ruleCurrency = isset($conditionValue['currency']) ? strtoupper((string) $conditionValue['currency']) : null;
                if ($ruleCurrency !== null && $ruleCurrency !== ($data['currency'] ?? null)) {
                    return false;
                }

                return (int) ($data['amount'] ?? 0) > (int) ($threshold ?? 0);

            case FraudRuleConditionType::IP_BLACKLIST->value:
                return in_array($data['ip'] ?? '', $values);

            case FraudRuleConditionType::EMAIL_BLACKLIST->value:
                return in_array($data['email'] ?? '', $values);

            case FraudRuleConditionType::PHONE_BLACKLIST->value:
                return in_array($data['phone'] ?? '', $values);

            case FraudRuleConditionType::HIGH_VELOCITY->value:
                // Vérifier le nombre de transactions dans un laps de temps
                return ($data['velocity'] ?? 0) > ($threshold ?? 0);

            case FraudRuleConditionType::MULTIPLE_ATTEMPTS->value:
                // Vérifier les tentatives multiples
                return ($data['attempts'] ?? 0) > ($maxAttempts ?? 3);

            case FraudRuleConditionType::GEOGRAPHIC_ANOMALY->value:
                // Vérifier si le pays est différent du pays de la carte
                return ($data['billing_country'] ?? '') !== ($data['ip_country'] ?? '');

            default:
                return false;
        }
    }

    /**
     * Scope : Filtrer les règles actives
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope : Filtrer par type de condition
     */
    public function scopeOfConditionType($query, string $conditionType)
    {
        return $query->where('condition_type', $conditionType);
    }

    /**
     * Scope : Filtrer par action
     */
    public function scopeWithAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    /**
     * Scope : Trier par priorité
     */
    public function scopeOrderedByPriority($query)
    {
        return $query->orderBy('priority', 'asc');
    }
}
