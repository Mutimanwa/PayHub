<?php

/**
 * Contrat de vérification cryptographique d'un webhook entrant de PSP.
 * Chaque driver PSP (HMAC générique, Stripe, Wave, PayDunya, MTN…) implémente
 * son propre format d'en-tête et de charge signée, avec contrôle anti-rejeu.
 */

namespace App\Domain\Webhook\Contracts;

use Illuminate\Http\Request;

interface ProviderWebhookVerifier
{
    /**
     * Vérifie la signature ET la fenêtre de tolérance temporelle (anti-rejeu).
     */
    public function verify(Request $request, string $rawPayload, string $secret): bool;

    /**
     * Indique si les en-têtes de signature attendus par ce driver sont présents.
     */
    public function hasSignature(Request $request): bool;
}
