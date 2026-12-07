<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Shared\Enums\UserStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $superAdminRole = Role::where('name', 'super_admin')->first();
        $adminRole = Role::where('name', 'admin')->first();
        $managerRole = Role::where('name', 'manager')->first();
        $developerRole = Role::where('name', 'developer')->first();
        $company = Company::where('email', 'company@payhub.com')->first();
        $password = Hash::make((string) config('payhub.seeders.demo_password', 'password123'));

        if (! $adminRole || ! $managerRole || ! $developerRole) {
            return;
        }

        // Admin
        User::firstOrCreate(
            ['email' => 'admin@company.com'],
            [
                'uuid' => (string) Str::uuid(),
                'first_name' => 'Admin',
                'last_name' => 'Company',
                'email' => 'admin@company.com',
                'phone' => '+1234567891',
                'password' => $password,
                'status' => UserStatus::ACTIVE->value,
                'role_id' => $adminRole->id,
                'company_id' => $company?->id,
                'email_verified_at' => now(),
            ]
        );

        // Manager
        User::firstOrCreate(
            ['email' => 'manager@company.com'],
            [
                'uuid' => (string) Str::uuid(),
                'first_name' => 'Manager',
                'last_name' => 'Company',
                'email' => 'manager@company.com',
                'phone' => '+1234567892',
                'password' => $password,
                'status' => UserStatus::ACTIVE->value,
                'role_id' => $managerRole->id,
                'company_id' => $company?->id,
                'email_verified_at' => now(),
            ]
        );

        // Developer
        User::firstOrCreate(
            ['email' => 'developer@company.com'],
            [
                'uuid' => (string) Str::uuid(),
                'first_name' => 'Dev',
                'last_name' => 'Company',
                'email' => 'developer@company.com',
                'phone' => '+1234567893',
                'password' => $password,
                'status' => UserStatus::ACTIVE->value,
                'role_id' => $developerRole->id,
                'company_id' => $company?->id,
                'email_verified_at' => now(),
            ]
        );

        // Utilisateurs supplémentaires pour test
        for ($i = 1; $i <= 10; $i++) {
            User::firstOrCreate(
                ['email' => "user{$i}@company.com"],
                [
                    'uuid' => (string) Str::uuid(),
                    'first_name' => "User {$i}",
                    'last_name' => 'Test',
                    'email' => "user{$i}@company.com",
                    'phone' => "+123456789{$i}",
                    'password' => $password,
                    'status' => UserStatus::ACTIVE->value,
                    'role_id' => $managerRole->id,
                    'company_id' => $company?->id,
                    'email_verified_at' => $i % 2 === 0 ? now() : null,
                ]
            );
        }

        User::whereNotNull('company_id')->get()->each(function (User $user) {
            CompanyUser::firstOrCreate(
                ['company_id' => $user->company_id, 'user_id' => $user->id],
                ['role_id' => $user->role_id, 'joined_at' => now()]
            );
        });

        $this->command?->info('Utilisateurs de démonstration créés avec succès.');
    }
}
