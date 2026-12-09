<?php

/**
 * Modèle représentant un webhook entrant reçu d'un fournisseur de paiement.
 */

namespace App\Domain\Webhook\Models;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderWebhook extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'provider_id',
        'payment_id',
        'external_event_id',
        'event',
        'payload',
        'status',
        'attempts',
        'signature_verified_at',
        'received_at',
        'processed_at',
        'error_message',
    ];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'signature_verified_at' => 'datetime',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    protected $hidden = [
        'payload',
    ];

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isProcessed(): bool
    {
        return $this->status === 'processed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function markAsProcessing(): void
    {
        $this->update(['status' => 'processing']);
    }

    public function markAsProcessed(): void
    {
        $this->update([
            'status' => 'processed',
            'processed_at' => now(),
            'error_message' => null,
        ]);
    }

    public function markAsFailed(?string $error = null): void
    {
        $this->update([
            'status' => 'failed',
            'processed_at' => now(),
            'error_message' => $error !== null ? mb_substr($error, 0, 2000) : null,
        ]);
    }

    public function recordAttemptError(string $error, bool $willRetry): void
    {
        $this->update([
            'status' => $willRetry ? 'received' : 'failed',
            'processed_at' => $willRetry ? null : now(),
            'error_message' => mb_substr($error, 0, 2000),
        ]);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'received');
    }

    public function scopeForProvider($query, int $providerId)
    {
        return $query->where('provider_id', $providerId);
    }

    public function scopeForEvent($query, string $event)
    {
        return $query->where('event', $event);
    }

    public function tenancyAutoFillCompanyId(): bool
    {
        return false;
    }
}
