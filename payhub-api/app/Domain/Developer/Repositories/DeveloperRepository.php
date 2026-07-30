<?php

/**
 * Repository pour les applications développeur
 */
namespace App\Domain\Developer\Repositories;

use App\Domain\Developer\Models\DeveloperApp;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class DeveloperRepository
{
    /**
     * Crée une nouvelle application
     */
    public function create(array $data): DeveloperApp
    {
        return DeveloperApp::create($data);
    }

    /**
     * Trouve une application par son ID
     */
    public function findById(int $id): ?DeveloperApp
    {
        return DeveloperApp::find($id);
    }

    /**
     * Récupère les applications d'une entreprise
     */
    public function getByCompanyId(int $companyId): Collection
    {
        return DeveloperApp::forCompany($companyId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Récupère les applications actives d'une entreprise
     */
    public function getActiveByCompanyId(int $companyId): Collection
    {
        return DeveloperApp::forCompany($companyId)
            ->active()
            ->get();
    }

    /**
     * Met à jour une application
     */
    public function update(DeveloperApp $app, array $data): DeveloperApp
    {
        $app->fill($data);
        $app->save();

        return $app;
    }

    /**
     * Supprime une application
     */
    public function delete(DeveloperApp $app): bool
    {
        return $app->delete();
    }

    /**
     * Récupère les statistiques des applications
     */
    public function getStats(int $companyId): array
    {
        $total = DeveloperApp::forCompany($companyId)->count();
        $active = DeveloperApp::forCompany($companyId)->active()->count();
        $inactive = DeveloperApp::forCompany($companyId)
            ->where('status', 'inactive')
            ->count();

        return [
            'total_apps' => $total,
            'active_apps' => $active,
            'inactive_apps' => $inactive,
        ];
    }
}