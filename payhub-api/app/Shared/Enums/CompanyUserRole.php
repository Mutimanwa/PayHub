<?php

/**
 * Rôles spécifiques dans une entreprise
 */

namespace App\Shared\Enums;

enum CompanyUserRole: string
{
    case MERCHANT_OWNER = 'merchant_owner';
    case OWNER = 'owner';
    case ADMIN = 'admin';
    case MANAGER = 'manager';
    case DEVELOPER = 'developer';
    case ACCOUNTANT = 'accountant';
    case VIEWER = 'viewer';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::MERCHANT_OWNER, self::OWNER => 'Propriétaire',
            self::ADMIN => 'Administrateur',
            self::MANAGER => 'Gestionnaire',
            self::DEVELOPER => 'Développeur',
            self::ACCOUNTANT => 'Comptable',
            self::VIEWER => 'Lecteur',
        };
    }

    /**
     * Vérifie si le rôle a des droits d'administration
     */
    public function isAdmin(): bool
    {
        return in_array($this, [self::MERCHANT_OWNER, self::OWNER, self::ADMIN], true);
    }

    /**
     * Vérifie si le rôle peut gérer les paiements
     */
    public function canManagePayments(): bool
    {
        return ! in_array($this, [self::VIEWER]);
    }

    /**
     * Retourne la priorité du rôle (plus haut = plus de droits)
     */
    public function priority(): int
    {
        return match ($this) {
            self::MERCHANT_OWNER, self::OWNER => 100,
            self::ADMIN => 80,
            self::MANAGER => 60,
            self::DEVELOPER => 50,
            self::ACCOUNTANT => 40,
            self::VIEWER => 10,
        };
    }
}
