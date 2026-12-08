<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Shared\Enums\UserStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $superAdminRole = Role::firstOrCreate(
            ['name' => 'super_admin'],
            ['description' => 'Super administrateur de la plateforme']
        );
        $superAdminRole->permissions()->sync(Permission::pluck('id'));

        $email = config('payhub.seeders.superadmin_email');
        $password = config('payhub.seeders.superadmin_password');

        if (app()->environment(['local', 'testing'])) {
            $email = $email ?: 'admin@payhub.local';
            $password = $password ?: 'ChangeMe!LocalOnly2026';
        }

        // En production/staging : aucun compte privilégié créé sans identifiants explicites.
        if (! $email || ! $password) {
            $this->command?->warn('SuperAdminSeeder ignoré : définir PAYHUB_SUPERADMIN_EMAIL et PAYHUB_SUPERADMIN_PASSWORD.');

            return;
        }

        if (! app()->environment(['local', 'testing']) && strlen($password) < 14) {
            throw new \RuntimeException('PAYHUB_SUPERADMIN_PASSWORD doit contenir au moins 14 caractères hors environnement local.');
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'uuid' => (string) Str::uuid(),
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'password' => Hash::make($password),
                'status' => UserStatus::ACTIVE->value,
                'role_id' => $superAdminRole->id,
                'company_id' => null,
                'email_verified_at' => now(),
            ]
        );

        $this->command?->info("Super administrateur provisionné : {$email}");
    }
}
