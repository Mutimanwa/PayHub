<?php

/**
 * Repository pour les méthodes de paiement
 */

namespace App\Domain\Payment\Repositories;

use App\Domain\Payment\Models\PaymentMethod;
use Illuminate\Support\Collection;

class PaymentMethodRepository
{
    /**
     * Crée une nouvelle méthode de paiement
     */
    public function create(array $data): PaymentMethod
    {
        return PaymentMethod::create($data);
    }

    /**
     * Trouve une méthode par son ID
     */
    public function findById(int $id): ?PaymentMethod
    {
        return PaymentMethod::find($id);
    }

    /**
     * Trouve une méthode par son code
     */
    public function findByCode(string $code): ?PaymentMethod
    {
        return PaymentMethod::byCode($code)->first();
    }

    /**
     * Liste les méthodes d'une entreprise
     */
    public function getByCompanyId(int $companyId): Collection
    {
        return PaymentMethod::where('company_id', $companyId)
            ->active()
            ->get();
    }

    /**
     * Liste les méthodes actives d'une entreprise
     */
    public function getActiveByCompanyId(int $companyId): Collection
    {
        return PaymentMethod::where('company_id', $companyId)
            ->where('is_active', true)
            ->get();
    }

    /**
     * Met à jour une méthode
     */
    public function update(PaymentMethod $method, array $data): PaymentMethod
    {
        $method->fill($data);
        $method->save();

        return $method;
    }

    /**
     * Supprime une méthode
     */
    public function delete(PaymentMethod $method): bool
    {
        return $method->delete();
    }

    /**
     * Active une méthode
     */
    public function activate(int $id): void
    {
        PaymentMethod::where('id', $id)->update(['is_active' => true]);
    }

    /**
     * Désactive une méthode
     */
    public function deactivate(int $id): void
    {
        PaymentMethod::where('id', $id)->update(['is_active' => false]);
    }
}
