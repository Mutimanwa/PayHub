<?php

/**
 * Repository pour les clients
 */

namespace App\Domain\Customer\Repositories;

use App\Domain\Customer\Models\Customer;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CustomerRepository
{
    /**
     * Crée un nouveau client
     */
    public function create(array $data): Customer
    {
        return Customer::create($data);
    }

    /**
     * Trouve un client par son ID
     */
    public function findById(int $id): ?Customer
    {
        return Customer::find($id);
    }

    /**
     * Trouve un client par email
     */
    public function findByEmail(string $email, int $companyId): ?Customer
    {
        return Customer::forCompany($companyId)
            ->byEmail($email)
            ->first();
    }

    /**
     * Trouve un client par téléphone
     */
    public function findByPhone(string $phone, int $companyId): ?Customer
    {
        return Customer::forCompany($companyId)
            ->byPhone($phone)
            ->first();
    }

    /**
     * Récupère les clients d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return Customer::forCompany($companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les clients actifs d'une entreprise
     */
    public function getActiveCustomers(int $companyId): Collection
    {
        return Customer::forCompany($companyId)
            ->active()
            ->get();
    }

    /**
     * Recherche des clients
     */
    public function search(int $companyId, string $search, int $perPage = 15): LengthAwarePaginator
    {
        return Customer::forCompany($companyId)
            ->search($search)
            ->paginate($perPage);
    }

    /**
     * Met à jour un client
     */
    public function update(Customer $customer, array $data): Customer
    {
        $customer->fill($data);
        $customer->save();

        return $customer;
    }

    /**
     * Supprime un client
     */
    public function delete(Customer $customer): bool
    {
        return $customer->delete();
    }

    /**
     * Récupère les statistiques des clients
     */
    public function getStats(int $companyId): array
    {
        $total = Customer::forCompany($companyId)->count();
        $active = Customer::forCompany($companyId)->active()->count();
        $inactive = Customer::forCompany($companyId)->where('status', 'inactive')->count();
        $blocked = Customer::forCompany($companyId)->where('status', 'blocked')->count();

        // Clients avec au moins un paiement
        $customersWithPayments = Customer::forCompany($companyId)
            ->whereHas('payments', function ($query) {
                $query->where('status', 'success');
            })
            ->count();

        return [
            'total_customers' => $total,
            'active_customers' => $active,
            'inactive_customers' => $inactive,
            'blocked_customers' => $blocked,
            'customers_with_payments' => $customersWithPayments,
            'conversion_rate' => $total > 0 ? round(($customersWithPayments / $total) * 100, 2) : 0,
        ];
    }

    /**
     * Récupère les meilleurs clients (par montant dépensé)
     */
    public function getTopCustomers(int $companyId, int $limit = 10): array
    {
        return Customer::forCompany($companyId)
            ->withCount('payments')
            ->withSum('payments as total_spent', 'amount')
            ->whereHas('payments', function ($query) {
                $query->where('status', 'success');
            })
            ->orderBy('total_spent', 'desc')
            ->limit($limit)
            ->get()
            ->toArray();
    }
}
