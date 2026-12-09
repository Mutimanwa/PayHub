<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    /**
     * Crée les rôles et permissions par défaut
     */
    public function run(): void
    {
        // =====================================================
        // 1. Création des permissions
        // =====================================================

        $permissions = [];

        foreach (PermissionEnum::cases() as $permission) {
            $permissions[] = Permission::firstOrCreate(
                ['name' => $permission->value],
                [
                    'name' => $permission->value,
                    'description' => $permission->label(),
                ]
            );
        }

        // =====================================================
        // 2. Création des rôles
        // =====================================================

        // Rôle Super Admin
        $superAdmin = Role::firstOrCreate(
            ['name' => 'super_admin'],
            [
                'name' => 'super_admin',
                'description' => 'Administrateur super avec tous les droits',
            ]
        );
        $superAdmin->permissions()->sync(Permission::pluck('id'));

        // Rôle Admin
        $admin = Role::firstOrCreate(
            ['name' => 'admin'],
            [
                'name' => 'admin',
                'description' => 'Administrateur de la plateforme',
            ]
        );
        $adminPermissions = Permission::whereIn('name', [
            PermissionEnum::VIEW_DASHBOARD->value,
            PermissionEnum::VIEW_COMPANIES->value,
            PermissionEnum::CREATE_COMPANY->value,
            PermissionEnum::UPDATE_COMPANY->value,
            PermissionEnum::VIEW_USERS->value,
            PermissionEnum::CREATE_USER->value,
            PermissionEnum::UPDATE_USER->value,
            PermissionEnum::VIEW_ROLES->value,
            PermissionEnum::VIEW_PAYMENTS->value,
            PermissionEnum::VIEW_PROVIDERS->value,
            PermissionEnum::VIEW_REPORTS->value,
            PermissionEnum::VIEW_AUDIT_LOGS->value,
        ])->pluck('id');
        $admin->permissions()->sync($adminPermissions);

        // Rôle Merchant Owner (propriétaire d'entreprise créé à l'onboarding) :
        // toutes les permissions métier de SON entreprise, aucun pouvoir plateforme
        // (ni gestion des providers/rôles globaux, ni suspension/suppression d'entreprise).
        $merchantOwner = Role::firstOrCreate(
            ['name' => 'merchant_owner'],
            [
                'name' => 'merchant_owner',
                'description' => 'Propriétaire d\'entreprise marchande',
            ]
        );
        $platformOnlyPermissions = [
            PermissionEnum::CREATE_COMPANY->value,
            PermissionEnum::DELETE_COMPANY->value,
            PermissionEnum::SUSPEND_COMPANY->value,
            PermissionEnum::CREATE_PROVIDER->value,
            PermissionEnum::UPDATE_PROVIDER->value,
            PermissionEnum::DELETE_PROVIDER->value,
            PermissionEnum::CREATE_ROLE->value,
            PermissionEnum::UPDATE_ROLE->value,
            PermissionEnum::DELETE_ROLE->value,
            PermissionEnum::ASSIGN_PERMISSIONS->value,
            PermissionEnum::VIEW_SYSTEM_LOGS->value,
            PermissionEnum::CONFIGURE_SYSTEM->value,
            PermissionEnum::MANAGE_BACKUP->value,
        ];
        $merchantOwner->permissions()->sync(
            Permission::whereNotIn('name', $platformOnlyPermissions)->pluck('id')
        );

        // Rôle Manager
        $manager = Role::firstOrCreate(
            ['name' => 'manager'],
            [
                'name' => 'manager',
                'description' => 'Gestionnaire d\'entreprise',
            ]
        );
        $managerPermissions = Permission::whereIn('name', [
            PermissionEnum::VIEW_DASHBOARD->value,
            PermissionEnum::VIEW_PAYMENTS->value,
            PermissionEnum::CREATE_PAYMENT->value,
            PermissionEnum::CANCEL_PAYMENT->value,
            PermissionEnum::REFUND_PAYMENT->value,
            PermissionEnum::VIEW_REPORTS->value,
            PermissionEnum::VIEW_API_KEYS->value,
            PermissionEnum::CREATE_API_KEY->value,
            PermissionEnum::VIEW_WEBHOOKS->value,
            PermissionEnum::VIEW_USERS->value,
        ])->pluck('id');
        $manager->permissions()->sync($managerPermissions);

        // Rôle Developer
        $developer = Role::firstOrCreate(
            ['name' => 'developer'],
            [
                'name' => 'developer',
                'description' => 'Développeur intégrant l\'API',
            ]
        );
        $developerPermissions = Permission::whereIn('name', [
            PermissionEnum::VIEW_DASHBOARD->value,
            PermissionEnum::VIEW_PAYMENTS->value,
            PermissionEnum::CREATE_PAYMENT->value,
            PermissionEnum::VIEW_API_KEYS->value,
            PermissionEnum::CREATE_API_KEY->value,
            PermissionEnum::VIEW_WEBHOOKS->value,
            PermissionEnum::CREATE_WEBHOOK->value,
            PermissionEnum::VIEW_REPORTS->value,
        ])->pluck('id');
        $developer->permissions()->sync($developerPermissions);

        // Rôle Viewer
        $viewer = Role::firstOrCreate(
            ['name' => 'viewer'],
            [
                'name' => 'viewer',
                'description' => 'Lecteur - consultation uniquement',
            ]
        );
        $viewerPermissions = Permission::whereIn('name', [
            PermissionEnum::VIEW_DASHBOARD->value,
            PermissionEnum::VIEW_PAYMENTS->value,
            PermissionEnum::VIEW_REPORTS->value,
        ])->pluck('id');
        $viewer->permissions()->sync($viewerPermissions);

        // Rôle Comptable (rapports, remboursements et audit en lecture)
        $accountant = Role::firstOrCreate(
            ['name' => 'accountant'],
            [
                'name' => 'accountant',
                'description' => 'Comptable d\'entreprise',
            ]
        );
        $accountant->permissions()->sync(
            Permission::whereIn('name', [
                PermissionEnum::VIEW_DASHBOARD->value,
                PermissionEnum::VIEW_PAYMENTS->value,
                PermissionEnum::EXPORT_PAYMENTS->value,
                PermissionEnum::REFUND_PAYMENT->value,
                PermissionEnum::VIEW_REPORTS->value,
                PermissionEnum::GENERATE_REPORTS->value,
                PermissionEnum::EXPORT_REPORTS->value,
                PermissionEnum::VIEW_AUDIT_LOGS->value,
            ])->pluck('id')
        );

        // Filet de sécurité : un rôle marchand ne doit jamais hériter des pouvoirs plateforme.
        Role::whereNotIn('name', ['super_admin'])->each(function (Role $role) use ($platformOnlyPermissions): void {
            $platformIds = Permission::whereIn('name', array_diff($platformOnlyPermissions, [
                PermissionEnum::CREATE_COMPANY->value,
            ]))->pluck('id');

            if ($role->name !== 'admin') {
                $role->permissions()->detach($platformIds);
            }
        });

        $this->command?->info('Rôles et permissions créés avec succès.');
    }
}
