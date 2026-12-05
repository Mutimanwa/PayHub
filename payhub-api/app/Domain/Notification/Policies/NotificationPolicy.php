<?php

namespace App\Domain\Notification\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Notification\Models\Notification;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class NotificationPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_NOTIFICATIONS->value);
    }

    public function view(User $user, Notification $notification): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $notification->company_id
            && ($user->id === $notification->user_id || $user->hasPermission(PermissionEnum::VIEW_NOTIFICATIONS->value));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::SEND_NOTIFICATIONS->value);
    }
}
