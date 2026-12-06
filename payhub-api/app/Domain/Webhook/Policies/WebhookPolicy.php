<?php

namespace App\Domain\Webhook\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class WebhookPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_WEBHOOKS->value);
    }

    public function view(User $user, MerchantWebhookEndpoint $webhook): bool
    {

        if ($user->belongsToCompany($webhook->company_id)) {
            return $user->hasPermission(PermissionEnum::VIEW_WEBHOOKS->value);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::CREATE_WEBHOOK->value);
    }

    public function update(User $user, MerchantWebhookEndpoint $webhook): bool
    {
        if (! $user->belongsToCompany($webhook->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::UPDATE_WEBHOOK->value);
    }

    public function delete(User $user, MerchantWebhookEndpoint $webhook): bool
    {
        if (! $user->belongsToCompany($webhook->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::DELETE_WEBHOOK->value);
    }

    public function retry(User $user, MerchantWebhookEndpoint $webhook): bool
    {
        if (! $user->belongsToCompany($webhook->company_id)) {
            return false;
        }

        return $user->hasPermission(PermissionEnum::RETRY_WEBHOOK->value);
    }
}
