<?php

namespace App\Domain\Wallet\Policies;

use App\Domain\Identity\Models\User;
use App\Domain\Wallet\Models\Wallet;
use Illuminate\Auth\Access\HandlesAuthorization;

class WalletPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return true; // Tout utilisateur authentifié peut voir son portefeuille
    }

    public function view(User $user, Wallet $wallet): bool
    {
        if ($user->role?->name === 'super_admin') {
            return true;
        }

        return $user->company_id === $wallet->company_id;
    }

    public function create(User $user): bool
    {
        // Seul le super admin ou l'admin peuvent créer des wallets
        return in_array($user->role?->name, ['super_admin', 'admin']);
    }

    public function update(User $user, Wallet $wallet): bool
    {
        if ($user->company_id !== $wallet->company_id) {
            return false;
        }

        return in_array($user->role?->name, ['super_admin', 'admin']);
    }

    public function freeze(User $user, Wallet $wallet): bool
    {
        if ($user->company_id !== $wallet->company_id) {
            return false;
        }

        return in_array($user->role?->name, ['super_admin', 'admin']);
    }

    public function unfreeze(User $user, Wallet $wallet): bool
    {
        return $this->freeze($user, $wallet);
    }
}
