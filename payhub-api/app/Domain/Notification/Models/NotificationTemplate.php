<?php

/**
 * Modèle représentant un template de notification
 * Permet de personnaliser le contenu des notifications
 */

namespace App\Domain\Notification\Models;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\NotificationChannel;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationTemplate extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'name',
        'type',
        'channel',
        'subject',
        'body',
        'is_default',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'is_default' => 'boolean',
    ];

    /**
     * Relation : Le template appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Raccourci pour obtenir le canal label
     */
    public function getChannelLabelAttribute(): string
    {
        return NotificationChannel::tryFrom($this->channel)?->label() ?? $this->channel;
    }

    /**
     * Remplit le template avec des variables
     */
    public function render(array $variables): string
    {
        $content = $this->body;

        foreach ($variables as $key => $value) {
            $content = str_replace('{{'.$key.'}}', $value, $content);
        }

        return $content;
    }

    /**
     * Remplit le sujet avec des variables
     */
    public function renderSubject(array $variables): string
    {
        $subject = $this->subject ?? '';

        foreach ($variables as $key => $value) {
            $subject = str_replace('{{'.$key.'}}', $value, $subject);
        }

        return $subject;
    }

    /**
     * Scope : Filtrer les templates par défaut
     */
    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    /**
     * Scope : Filtrer par type
     */
    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * Scope : Filtrer par canal
     */
    public function scopeByChannel($query, string $channel)
    {
        return $query->where('channel', $channel);
    }

    public function tenancyIncludesGlobalRecords(): bool
    {
        return true;
    }
}
