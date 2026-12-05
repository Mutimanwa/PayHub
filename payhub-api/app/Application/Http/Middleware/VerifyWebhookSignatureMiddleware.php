<?php

/**
 * Middleware pour vérifier les signatures des webhooks
 */

namespace App\Application\Http\Middleware;

use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Webhook\Services\WebhookService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VerifyWebhookSignatureMiddleware
{
    public function __construct(
        private readonly WebhookService $webhookService
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $providerSlug): mixed
    {
        // Récupérer la signature
        $signature = $request->header('X-Webhook-Signature');

        if (! $signature) {
            return response()->json([
                'success' => false,
                'message' => 'Signature de webhook requise',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Récupérer le payload
        $payload = $request->getContent();

        // Récupérer le fournisseur
        $provider = Provider::where('slug', $providerSlug)->first();

        if (! $provider) {
            return response()->json([
                'success' => false,
                'message' => 'Fournisseur non trouvé',
            ], Response::HTTP_NOT_FOUND);
        }

        // Récupérer la configuration du fournisseur pour l'entreprise
        $companyId = $request->input('company_id') ?? $request->input('merchant_id');

        if (! $companyId) {
            // Essayer de récupérer depuis la route
            $companyId = $request->route('company') ?? $request->route('companyId');
        }

        $companyProvider = CompanyProvider::where('company_id', $companyId)
            ->where('provider_id', $provider->id)
            ->first();

        if (! $companyProvider) {
            return response()->json([
                'success' => false,
                'message' => 'Fournisseur non configuré pour cette entreprise',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Vérifier la signature
        $secret = $companyProvider->credentials['webhook_secret'] ?? null;

        if (! $secret) {
            // Si aucun secret n'est configuré, accepter la requête (à utiliser avec précaution)
            return $next($request);
        }

        $isValid = $this->webhookService->verifyProviderWebhookSignature(
            $payload,
            $signature,
            $secret
        );

        if (! $isValid) {
            return response()->json([
                'success' => false,
                'message' => 'Signature de webhook invalide',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
