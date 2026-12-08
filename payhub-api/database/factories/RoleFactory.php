<?php

namespace Database\Factories;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'name' => 'role_'.Str::lower(Str::random(10)),
            'description' => $this->faker->sentence(),
        ];
    }

    /**
     * Rôle marchand disposant des permissions courantes d'exploitation.
     */
    public function merchant(): static
    {
        return $this->afterCreating(function (Role $role) {
            $allowed = [
                PermissionEnum::VIEW_DASHBOARD,
                PermissionEnum::VIEW_COMPANIES,
                PermissionEnum::UPDATE_COMPANY,
                PermissionEnum::VIEW_USERS,
                PermissionEnum::VIEW_PAYMENTS,
                PermissionEnum::CREATE_PAYMENT,
                PermissionEnum::CANCEL_PAYMENT,
                PermissionEnum::REFUND_PAYMENT,
                PermissionEnum::VIEW_API_KEYS,
                PermissionEnum::CREATE_API_KEY,
                PermissionEnum::REVOKE_API_KEY,
                PermissionEnum::ROTATE_API_KEY,
                PermissionEnum::VIEW_PROVIDERS,
                PermissionEnum::CONFIGURE_PROVIDER,
                PermissionEnum::VIEW_WEBHOOKS,
                PermissionEnum::CREATE_WEBHOOK,
                PermissionEnum::VIEW_REPORTS,
                PermissionEnum::VIEW_NOTIFICATIONS,
            ];

            $permissionIds = collect($allowed)->map(
                fn (PermissionEnum $permission) => Permission::firstOrCreate(
                    ['name' => $permission->value],
                    ['description' => $permission->label()]
                )->id
            );

            $role->permissions()->syncWithoutDetaching($permissionIds->all());
        });
    }

    /**
     * Rôle avec des permissions explicites.
     */
    public function withPermissions(array $permissionNames): static
    {
        return $this->afterCreating(function (Role $role) use ($permissionNames) {
            $permissionIds = collect($permissionNames)->map(
                fn ($name) => Permission::firstOrCreate(
                    ['name' => $name instanceof PermissionEnum ? $name->value : $name]
                )->id
            );

            $role->permissions()->sync($permissionIds->all());
        });
    }
}
