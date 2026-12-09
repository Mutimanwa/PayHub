<?php

/**
 * Modèle représentant un journal d'audit
 * Trace toutes les actions importantes du système
 */

namespace App\Domain\Audit\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'action',
        'resource_type',
        'resource_id',
        'ip_address',
        'user_agent',
        'payload',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'action' => AuditAction::class,
        'resource_type' => AuditResourceType::class,
        'payload' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Indique si le modèle a des timestamps
     */
    public $timestamps = false;

    /**
     * Relation : Le log appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : Le log a été créé par un utilisateur
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Raccourci pour obtenir l'action label
     */
    public function getActionLabelAttribute(): string
    {
        return $this->action?->label() ?? $this->action;
    }

    /**
     * Raccourci pour obtenir le type de ressource label
     */
    public function getResourceTypeLabelAttribute(): string
    {
        return $this->resource_type?->label() ?? $this->resource_type;
    }

    /**
     * Raccourci pour obtenir la catégorie
     */
    public function getCategoryAttribute(): string
    {
        return $this->action?->category() ?? 'unknown';
    }

    /**
     * Vérifie si l'action est critique
     */
    public function isCritical(): bool
    {
        return $this->action?->isCritical() ?? false;
    }

    /**
     * Récupère l'objet associé à la ressource
     */
    public function getResource(): ?Model
    {
        $modelClass = $this->getResourceModelClass();

        if (! $modelClass) {
            return null;
        }

        return $modelClass::find($this->resource_id);
    }

    /**
     * Retourne la classe du modèle de ressource
     */
    private function getResourceModelClass(): ?string
    {
        return match ($this->resource_type) {
            AuditResourceType::USER => 'App\Domain\Identity\Models\User',
            AuditResourceType::COMPANY => 'App\Domain\Merchant\Models\Company',
            AuditResourceType::API_KEY => 'App\Domain\Identity\Models\ApiKey',
            AuditResourceType::PAYMENT => 'App\Domain\Payment\Models\Payment',
            AuditResourceType::REFUND => 'App\Domain\Refund\Models\Refund',
            AuditResourceType::PROVIDER => 'App\Domain\Provider\Models\Provider',
            AuditResourceType::WALLET => 'App\Domain\Wallet\Models\Wallet',
            AuditResourceType::WEBHOOK => 'App\Domain\Webhook\Models\MerchantWebhookEndpoint',
            AuditResourceType::NOTIFICATION => 'App\Domain\Notification\Models\Notification',
            default => null,
        };
    }

    /**
     * Scope : Filtrer par entreprise
     */
    public function scopeForCompany($query, int $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Scope : Filtrer par utilisateur
     */
    public function scopeByUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope : Filtrer par action
     */
    public function scopeWithAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    /**
     * Scope : Filtrer par type de ressource
     */
    public function scopeWithResourceType($query, string $resourceType)
    {
        return $query->where('resource_type', $resourceType);
    }

    /**
     * Scope : Filtrer les actions critiques
     */
    public function scopeCritical($query)
    {
        return $query->whereIn('action', [
            AuditAction::LOGIN_FAILED->value,
            AuditAction::USER_BLOCKED->value,
            AuditAction::COMPANY_SUSPENDED->value,
            AuditAction::API_KEY_REVOKED->value,
            AuditAction::PAYMENT_FAILED->value,
            AuditAction::PAYMENT_REFUNDED->value,
            AuditAction::REFUND_FAILED->value,
            AuditAction::PROVIDER_DISABLED->value,
            AuditAction::WALLET_FROZEN->value,
            AuditAction::WEBHOOK_FAILED->value,
            AuditAction::SYSTEM_CONFIGURED->value,
            AuditAction::SYSTEM_BACKUP->value,
            AuditAction::SYSTEM_RESTORE->value,
        ]);
    }

    /**
     * Scope : Filtrer par période
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', [$start, $end]);
    }

    /**
     * Scope : Recherche
     */
    public function scopeSearch($query, string $search)
    {
        return $query->where('action', 'LIKE', "%{$search}%")
            ->orWhere('resource_type', 'LIKE', "%{$search}%")
            ->orWhere('ip_address', 'LIKE', "%{$search}%");
    }

    public function tenancyAutoFillCompanyId(): bool
    {
        return false;
    }

    public function tenancyStrictOnCreate(): bool
    {
        return false;
    }
}
