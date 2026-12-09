<?php

/**
 * Service de gestion des entreprises
 * Gère la création, la mise à jour et la gestion des entreprises
 */

namespace App\Domain\Merchant\Services;

use App\Domain\Merchant\Events\CompanySuspended;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Repositories\CompanyRepository;
use App\Domain\Merchant\Repositories\CompanySettingRepository;
use App\Shared\Enums\CompanyStatus;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;

class CompanyService
{
    public function __construct(
        private readonly CompanyRepository $companyRepository,
        private readonly CompanySettingRepository $settingRepository
    ) {}

    /**
     * Crée une nouvelle entreprise
     */
    public function createCompany(array $data): Company
    {
        // Vérifier que l'email n'est pas déjà utilisé
        if ($this->companyRepository->emailExists($data['email'])) {
            throw ValidationException::withMessages([
                'email' => ['Cet email est déjà utilisé par une autre entreprise.'],
            ]);
        }

        // Définir le statut par défaut
        $data['status'] = $data['status'] ?? CompanyStatus::PENDING->value;

        // Créer l'entreprise
        $company = $this->companyRepository->create($data);

        // Initialiser les ressources internes dans le contexte de la NOUVELLE entreprise,
        // même si l'appelant était un administrateur positionné sur un autre tenant.
        app(TenantContext::class)->runForCompany($company, function () use ($company, $data): void {
            $this->settingRepository->updateOrCreate($company->id, [
                'timezone' => $data['timezone'] ?? config('app.timezone'),
                'currency' => $data['default_currency'] ?? 'EUR',
                'language' => $data['language'] ?? config('app.locale'),
                'notifications_enabled' => true,
            ]);

            $this->createDefaultWallet($company);
        });

        return $company;
    }

    /**
     * Crée le wallet par défaut pour une entreprise
     */
    private function createDefaultWallet(Company $company): void
    {
        $company->wallets()->create([
            'currency' => $company->default_currency ?? 'EUR',
            'balance' => 0,
            'ledger_balance' => 0,
            'frozen_amount' => 0,
            'status' => 'active',
        ]);
    }

    /**
     * Met à jour une entreprise
     */
    public function updateCompany(Company $company, array $data): Company
    {
        // Vérifier que l'email n'est pas déjà utilisé
        if (isset($data['email']) && $this->companyRepository->emailExists($data['email'], $company->id)) {
            throw ValidationException::withMessages([
                'email' => ['Cet email est déjà utilisé par une autre entreprise.'],
            ]);
        }

        return $this->companyRepository->update($company, $data);
    }

    /**
     * Active une entreprise
     */
    public function activateCompany(Company $company): void
    {
        if ($company->isBlocking()) {
            throw ValidationException::withMessages([
                'status' => ['Impossible d\'activer une entreprise suspendue ou inactive.'],
            ]);
        }

        $company->activate();
    }

    /**
     * Suspend une entreprise
     */
    public function suspendCompany(Company $company, ?string $reason = null): void
    {
        if (! $company->isActive()) {
            throw ValidationException::withMessages([
                'status' => ['Seules les entreprises actives peuvent être suspendues.'],
            ]);
        }

        $company->suspend();

        CompanySuspended::dispatch((int) $company->id, $reason);
    }

    /**
     * Réactive une entreprise suspendue
     */
    public function reactivateCompany(Company $company): void
    {
        if (! $company->isSuspended()) {
            throw ValidationException::withMessages([
                'status' => ['Seules les entreprises suspendues peuvent être réactivées.'],
            ]);
        }

        $company->activate();
    }

    /**
     * Récupère une entreprise avec ses relations
     */
    public function getCompanyWithRelations(int $id): Company
    {
        return Company::with([
            'settings',
            'users',
            'apiKeys' => function ($query) {
                $query->where('status', 'active');
            },
            'wallets',
            'companyProviders' => function ($query) {
                $query->where('status', 'active')->with('provider');
            },
        ])->findOrFail($id);
    }

    /**
     * Récupère les statistiques d'une entreprise
     */
    public function getCompanyStats(int $companyId): array
    {
        $company = Company::findOrFail($companyId);

        return $this->companyRepository->getStats($company);
    }

    /**
     * Supprime une entreprise (soft delete)
     */
    public function deleteCompany(Company $company): bool
    {
        // TODO: Vérifier que l'entreprise n'a pas de transactions en cours
        // TODO: Envoyer une notification aux utilisateurs
        // TODO: Journaliser l'action

        return $this->companyRepository->delete($company);
    }

    /**
     * Restaure une entreprise supprimée
     */
    public function restoreCompany(int $companyId): Company
    {
        $company = Company::withTrashed()->findOrFail($companyId);
        $company->restore();

        return $company;
    }

    /**
     * Recherche des entreprises
     */
    public function searchCompanies(string $search, int $perPage = 15)
    {
        return Company::search($search)
            ->with('settings')
            ->paginate($perPage);
    }
}
