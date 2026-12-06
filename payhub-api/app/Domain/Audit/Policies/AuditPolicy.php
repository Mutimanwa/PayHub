<?php

namespace App\Domain\Audit\Policies;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Shared\Enums\PermissionEnum;
use Illuminate\Auth\Access\HandlesAuthorization;

class AuditPolicy
{
    use HandlesAuthorization;

    public function before(User $user, string $ability): ?bool
    {
        return $user->isPlatformAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::VIEW_AUDIT_LOGS->value);
    }

    public function view(User $user, AuditLog $log): bool
    {

        if ($user->belongsToCompany($log->company_id)) {
            return $user->hasPermission(PermissionEnum::VIEW_AUDIT_LOGS->value);
        }

        return false;
    }

    public function export(User $user): bool
    {
        return $user->hasPermission(PermissionEnum::EXPORT_AUDIT_LOGS->value);
    }
}
