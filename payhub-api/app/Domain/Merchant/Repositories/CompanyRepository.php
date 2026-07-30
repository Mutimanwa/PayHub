<?php

/**
 * Repository pour les entreprises
 * Gère l'accès aux données des entreprises
 */
namespace App\Domain\Merchant\Repositories;

use App\Domain\Merchant\Models\Company;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CompanyRepository
{
    /**
     * Crée une nouvelle entreprise
     */
    public function create(array $data): Company
    {
        return Company::create($data);
    }

    /**
     * Trouve une entreprise par son ID
     */
    public function findById(int $id): ?Company
    {
        return Company::find($id);
    }

    /**
     * Trouve une entreprise par son UUID
     */
    public function findByUuid(string $uuid): ?Company
    {
        return Company::where('uuid', $uuid)->first();
    }

    /**
     * Trouve une entreprise par son email
     */
    public function findByEmail(string $email): ?Company
    {
        return Company::where('email', $email)->first();
    }

    /**
     * Liste toutes les entreprises avec pagination
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Company::with('settings')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Liste les entreprises actives
     */
    public function getActiveCompanies(): Collection
    {
        return Company::active()->get();
    }

    /**
     * Liste les entreprises par pays
     */
    public function getByCountry(string $country): Collection
    {
        return Company::byCountry($country)->get();
    }

    /**
     * Met à jour une entreprise
     */
    public function update(Company $company, array $data): Company
    {
        $company->fill($data);
        $company->save();

        return $company;
    }

    /**
     * Supprime une entreprise
     */
    public function delete(Company $company): bool
    {
        return $company->delete();
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function getStats(Company $company): array
    {
        $totalPayments = $company->payments()->count();
        $successfulPayments = $company->payments()
            ->where('status', 'success')
            ->count();
        $totalAmount = $company->payments()
            ->where('status', 'success')
            ->sum('amount');

        return [
            'total_payments' => $totalPayments,
            'successful_payments' => $successfulPayments,
            'success_rate' => $totalPayments > 0 
                ? round(($successfulPayments / $totalPayments) * 100, 2) 
                : 0,
            'total_revenue' => $totalAmount,
            'users_count' => $company->users()->count(),
            'api_keys_count' => $company->apiKeys()->count(),
        ];
    }

    /**
     * Vérifie si l'email est déjà utilisé
     */
    public function emailExists(string $email, ?int $excludeCompanyId = null): bool
    {
        $query = Company::where('email', $email);

        if ($excludeCompanyId) {
            $query->where('id', '!=', $excludeCompanyId);
        }

        return $query->exists();
    }
}