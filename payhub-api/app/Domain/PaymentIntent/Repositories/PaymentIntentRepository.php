<?php

/**
 * Repository pour les intentions de paiement
 */

namespace App\Domain\PaymentIntent\Repositories;

use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Shared\Enums\PaymentIntentStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PaymentIntentRepository
{
    /**
     * Crée une nouvelle intention de paiement
     */
    public function create(array $data): PaymentIntent
    {
        return PaymentIntent::create($data);
    }

    /**
     * Trouve une intention par son ID
     */
    public function findById(int $id): ?PaymentIntent
    {
        return PaymentIntent::find($id);
    }

    /**
     * Trouve une intention par son UUID
     */
    public function findByUuid(string $uuid): ?PaymentIntent
    {
        return PaymentIntent::where('uuid', $uuid)->first();
    }

    /**
     * Trouve une intention par son secret client
     */
    public function findByClientSecret(string $clientSecret): ?PaymentIntent
    {
        return PaymentIntent::where('client_secret', $clientSecret)->first();
    }

    /**
     * Trouve une intention par l'ID du fournisseur
     */
    public function findByProviderIntentId(string $providerIntentId): ?PaymentIntent
    {
        return PaymentIntent::where('provider_intent_id', $providerIntentId)->first();
    }

    /**
     * Récupère les intentions d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return PaymentIntent::forCompany($companyId)
            ->with(['provider', 'payment'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les intentions valides
     */
    public function getValidIntents(): Collection
    {
        return PaymentIntent::valid()
            ->where('expires_at', '>', now())
            ->get();
    }

    /**
     * Récupère les intentions expirées
     */
    public function getExpiredIntents(): Collection
    {
        return PaymentIntent::where('expires_at', '<', now())
            ->whereIn('status', [
                PaymentIntentStatus::CREATED->value,
                PaymentIntentStatus::PENDING->value,
            ])
            ->get();
    }

    /**
     * Met à jour une intention
     */
    public function update(PaymentIntent $intent, array $data): PaymentIntent
    {
        $intent->fill($data);
        $intent->save();

        return $intent;
    }

    /**
     * Supprime une intention
     */
    public function delete(PaymentIntent $intent): bool
    {
        return $intent->delete();
    }

    /**
     * Récupère les statistiques des intentions
     */
    public function getStats(int $companyId): array
    {
        $total = PaymentIntent::forCompany($companyId)->count();
        $succeeded = PaymentIntent::forCompany($companyId)
            ->where('status', PaymentIntentStatus::SUCCEEDED->value)
            ->count();
        $failed = PaymentIntent::forCompany($companyId)
            ->where('status', PaymentIntentStatus::FAILED->value)
            ->count();
        $pending = PaymentIntent::forCompany($companyId)
            ->whereIn('status', [
                PaymentIntentStatus::CREATED->value,
                PaymentIntentStatus::PENDING->value,
                PaymentIntentStatus::PROCESSING->value,
            ])
            ->count();

        $totalAmount = PaymentIntent::forCompany($companyId)
            ->where('status', PaymentIntentStatus::SUCCEEDED->value)
            ->sum('amount');

        return [
            'total_intents' => $total,
            'succeeded_intents' => $succeeded,
            'failed_intents' => $failed,
            'pending_intents' => $pending,
            'total_amount' => $totalAmount,
            'success_rate' => $total > 0 ? round(($succeeded / $total) * 100, 2) : 0,
            'conversion_rate' => $total > 0 ? round(($succeeded / $total) * 100, 2) : 0,
        ];
    }
}
