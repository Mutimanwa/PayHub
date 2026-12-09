<?php

declare(strict_types=1);

namespace App\Application\Http\Views;

/**
 * Correspondance statut métier → ton visuel + libellé français, partagée entre
 * les composants Blade rendus côté serveur (`x-console.status`) et la console.
 *
 * Les libellés renvoyés par l'API (`status_label`, `status`) restent prioritaires ;
 * ce mapping ne sert qu'aux statuts affichés avant chargement ou dans les filtres.
 */
final class StatusTone
{
    /** @var array<string, string> */
    private const TONES = [
        'success' => 'emerald',
        'succeeded' => 'emerald',
        'active' => 'emerald',
        'delivered' => 'emerald',
        'sent' => 'emerald',
        'paid' => 'emerald',
        'posted' => 'emerald',
        'available' => 'emerald',
        'pending' => 'amber',
        'processing' => 'sky',
        'validating' => 'sky',
        'created' => 'slate',
        'draft' => 'slate',
        'retry' => 'amber',
        'failed' => 'rose',
        'cancelled' => 'slate',
        'expired' => 'slate',
        'revoked' => 'rose',
        'refunded' => 'violet',
        'partially_refunded' => 'violet',
        'suspended' => 'rose',
        'inactive' => 'slate',
        'blocked' => 'rose',
        'frozen' => 'sky',
        'void' => 'slate',
    ];

    /** @var array<string, string> */
    private const LABELS = [
        'created' => 'Créé',
        'validating' => 'Validation',
        'pending' => 'En attente',
        'processing' => 'En cours',
        'success' => 'Réussi',
        'succeeded' => 'Réussi',
        'failed' => 'Échoué',
        'cancelled' => 'Annulé',
        'expired' => 'Expiré',
        'refunded' => 'Remboursé',
        'partially_refunded' => 'Partiellement remboursé',
        'active' => 'Actif',
        'inactive' => 'Inactif',
        'suspended' => 'Suspendu',
        'revoked' => 'Révoqué',
        'delivered' => 'Livré',
        'sent' => 'Envoyé',
        'retry' => 'Nouvelle tentative',
        'paid' => 'Payée',
        'draft' => 'Brouillon',
        'blocked' => 'Bloqué',
        'frozen' => 'Gelé',
        'posted' => 'Validée',
        'void' => 'Annulée',
        'available' => 'Disponible',
    ];

    public static function for(string $status): string
    {
        return self::TONES[strtolower($status)] ?? 'slate';
    }

    public static function label(string $status): string
    {
        return self::LABELS[strtolower($status)] ?? ($status !== '' ? ucfirst($status) : '—');
    }
}
