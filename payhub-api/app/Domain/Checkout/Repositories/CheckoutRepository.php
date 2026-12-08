<?php

/**
 * Repository pour les sessions de checkout
 */

namespace App\Domain\Checkout\Repositories;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Shared\Enums\CheckoutStatus;
use Illuminate\Support\Collection;

class CheckoutRepository
{
    /**
     * Crée une nouvelle session de checkout
     */
    public function create(array $data): CheckoutSession
    {
        return CheckoutSession::create($data);
    }

    /**
     * Trouve une session par son ID
     */
    public function findById(int $id): ?CheckoutSession
    {
        return CheckoutSession::find($id);
    }

    /**
     * Trouve une session par son token
     */
    public function findByToken(string $token): ?CheckoutSession
    {
        return CheckoutSession::where('token', $token)->first();
    }

    /**
     * Récupère les sessions d'une entreprise
     */
    public function getByCompanyId(int $companyId): Collection
    {
        return CheckoutSession::where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Récupère les sessions valides d'une entreprise
     */
    public function getValidSessions(int $companyId): Collection
    {
        return CheckoutSession::where('company_id', $companyId)
            ->valid()
            ->get();
    }

    /**
     * Récupère les sessions expirées
     */
    public function getExpiredSessions(): Collection
    {
        return CheckoutSession::expired()->get();
    }

    /**
     * Met à jour une session
     */
    public function update(CheckoutSession $session, array $data): CheckoutSession
    {
        $session->fill($data);
        $session->save();

        return $session;
    }

    /**
     * Supprime une session
     */
    public function delete(CheckoutSession $session): bool
    {
        return $session->delete();
    }

    /**
     * Supprime les sessions expirées de plus de X jours
     */
    public function deleteExpiredOlderThan(int $days): int
    {
        return CheckoutSession::where('status', CheckoutStatus::EXPIRED->value)
            ->where('created_at', '<', now()->subDays($days))
            ->delete();
    }
}
