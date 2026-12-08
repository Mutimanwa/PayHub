<?php

/**
 * Modèle représentant une notification
 * Gère l'envoi et le suivi des notifications
 */

namespace App\Domain\Notification\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\NotificationChannel;
use App\Shared\Enums\NotificationStatus;
use App\Shared\Enums\NotificationType;
use App\Shared\Tenancy\BelongsToCompany;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'company_id',
        'user_id',
        'payment_id',
        'type',
        'channel',
        'recipient',
        'subject',
        'message',
        'status',
        'sent_at',
        'delivered_at',
        'error_message',
        'attempts',
        'max_attempts',
        'next_retry_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'type' => NotificationType::class,
        'channel' => NotificationChannel::class,
        'status' => NotificationStatus::class,
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'next_retry_at' => 'datetime',
        'attempts' => 'integer',
        'max_attempts' => 'integer',
    ];

    /**
     * Les attributs qui doivent être cachés pour la sérialisation
     */
    protected $hidden = [
        'message',
    ];

    /**
     * Relation : La notification appartient à une entreprise
     *
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Relation : La notification est liée à un utilisateur
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relation : La notification est liée à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Raccourci pour obtenir le type label
     */
    public function getTypeLabelAttribute(): string
    {
        return $this->type?->label() ?? $this->type;
    }

    /**
     * Raccourci pour obtenir le canal label
     */
    public function getChannelLabelAttribute(): string
    {
        return $this->channel?->label() ?? $this->channel;
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si la notification est envoyée
     */
    public function isSent(): bool
    {
        return $this->status === NotificationStatus::SENT;
    }

    /**
     * Vérifie si la notification est livrée
     */
    public function isDelivered(): bool
    {
        return $this->status === NotificationStatus::DELIVERED;
    }

    /**
     * Vérifie si la notification a échoué
     */
    public function isFailed(): bool
    {
        return $this->status === NotificationStatus::FAILED;
    }

    /**
     * Vérifie si la notification peut être relancée
     */
    public function canRetry(): bool
    {
        return $this->status?->canRetry() ?? false;
    }

    /**
     * Marque la notification comme envoyée
     */
    public function markAsSent(): void
    {
        $this->update([
            'status' => NotificationStatus::SENT->value,
            'sent_at' => now(),
        ]);
    }

    /**
     * Marque la notification comme livrée
     */
    public function markAsDelivered(): void
    {
        $this->update([
            'status' => NotificationStatus::DELIVERED->value,
            'delivered_at' => now(),
        ]);
    }

    /**
     * Marque la notification comme échouée
     */
    public function markAsFailed(string $errorMessage): void
    {
        $this->update([
            'status' => NotificationStatus::FAILED->value,
            'error_message' => $errorMessage,
        ]);
    }

    /**
     * Prépare une nouvelle tentative
     */
    public function prepareRetry(): void
    {
        $this->attempts++;
        $this->status = NotificationStatus::PENDING;
        $this->next_retry_at = $this->calculateNextRetry();
        $this->save();
    }

    /**
     * Calcule le prochain délai de retry
     */
    private function calculateNextRetry(): Carbon
    {
        $delay = min(pow(2, $this->attempts - 1), 3600) * 5;

        return now()->addSeconds($delay);
    }

    /**
     * Scope : Filtrer les notifications en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', NotificationStatus::PENDING->value);
    }

    /**
     * Scope : Filtrer les notifications à relancer
     */
    public function scopeRetryable($query)
    {
        return $query->whereIn('status', [
            NotificationStatus::FAILED->value,
            NotificationStatus::RETRY->value,
        ])->where('attempts', '<', 'max_attempts')
            ->where(function ($q) {
                $q->whereNull('next_retry_at')
                    ->orWhere('next_retry_at', '<=', now());
            });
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
}
