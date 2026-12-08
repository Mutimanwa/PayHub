<?php

/**
 * Vérifie les webhooks entrants des PSP (fail-closed).
 *
 * - Refuse par défaut (401) toute requête sans signature, avec timestamp hors
 *   fenêtre anti-rejeu, sans secret configuré ou avec signature invalide ;
 * - Ne fait JAMAIS confiance à company_id / provider_id du corps non signé :
 *   l'entreprise est authentifiée par la clé secrète qui valide le HMAC du corps brut,
 *   puis la cohérence paiement ↔ entreprise ↔ fournisseur est vérifiée ;
 * - Délègue le format de signature au vérificateur du driver PSP (M3-ready) ;
 * - Exécute la suite de la requête dans le TenantContext de l'entreprise vérifiée.
 */

namespace App\Application\Http\Middleware;

use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Core\Exceptions\UnsupportedGatewayException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Services\ProviderManager;
use App\Domain\Webhook\Services\WebhookVerification\ProviderWebhookVerifierResolver;
use App\Shared\DTO\WebhookEventData;
use App\Shared\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerifyWebhookSignatureMiddleware
{
    public function __construct(
        private readonly ProviderWebhookVerifierResolver $verifierResolver,
        private readonly TenantContext $tenantContext
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $routeProvider = $request->route('provider');
        $slug = $routeProvider instanceof Provider ? $routeProvider->slug : (string) $routeProvider;

        /** @var Provider|null $provider */
        $provider = Provider::where('slug', $slug)->first();

        if (! $provider) {
            return $this->unauthorized('Fournisseur de webhook inconnu.', JsonResponse::HTTP_NOT_FOUND);
        }

        $rawPayload = $request->getContent();
        $decoded = json_decode($rawPayload, true);
        $data = is_array($decoded) ? $decoded : [];

        $verifier = $this->verifierResolver->forProvider($provider, $request);

        if (! $verifier->hasSignature($request)) {
            // Exception explicite et désactivée par défaut : driver « fake » en local uniquement.
            $allowUnsignedFake = app()->environment('local')
                && $provider->slug === 'fake'
                && config('payhub.webhooks.allow_unsigned_fake', false) === true;

            if (! $allowUnsignedFake) {
                return $this->unauthorized('Signature de webhook requise (horodatage et signature).');
            }

            // Mode local explicite uniquement : résolution du tenant pour le simulateur « fake ».
            $payment = $this->resolveTargetPayment($data);
            $localCompanyId = $data['company_id'] ?? $data['payload']['company_id'] ?? $payment?->company_id;
            /** @var Company|null $localCompany */
            $localCompany = is_numeric($localCompanyId) ? Company::withoutTenancy()->find((int) $localCompanyId) : null;

            if (! $localCompany || $localCompany->status->isBlocking()) {
                return $this->unauthorized('Entreprise cible invalide ou inactive pour le simulateur.', JsonResponse::HTTP_FORBIDDEN);
            }

            if ($payment && (int) $payment->company_id !== (int) $localCompany->id) {
                return $this->unauthorized('Le paiement ciblé n\'appartient pas à cette entreprise.', JsonResponse::HTTP_FORBIDDEN);
            }

            $request->attributes->set('payhub_webhook_unsigned_fake', true);
            $request->attributes->set('payhub_webhook_provider', $provider);
            $request->attributes->set('payhub_webhook_company', $localCompany);
            $request->attributes->set('payhub_webhook_payment', $payment);
            $request->attributes->set('payhub_webhook_raw', $rawPayload);

            try {
                return $this->tenantContext->runForCompany($localCompany, fn () => $next($request));
            } finally {
                $this->tenantContext->clear();
            }
        }

        /** @var Collection<int, CompanyProvider> $candidates */
        $candidates = CompanyProvider::withoutTenancy()
            ->where('provider_id', $provider->id)
            ->where('status', 'active')
            ->get();

        // Priorise les configurations correspondant à l'environnement du paiement ciblé.
        $knownPayment = $this->resolveTargetPayment($data);
        if ($knownPayment !== null) {
            $env = $knownPayment->environment->value;
            $candidates = $candidates->sortByDesc(
                static fn (CompanyProvider $cp): int => $cp->mode === $env ? 1 : 0
            )->values();
        }

        $matched = null;
        foreach ($candidates as $candidate) {
            $secret = $candidate->getCredential('webhook_secret');
            if (! is_string($secret) || $secret === '') {
                continue;
            }

            if ($verifier->verify($request, $rawPayload, $secret)) {
                $matched = $candidate;
                break;
            }
        }

        if (! $matched) {
            return $this->unauthorized('Signature de webhook invalide, expirée ou secret non configuré.');
        }

        /** @var Company|null $company */
        $company = Company::withoutTenancy()->find($matched->company_id);
        if (! $company || $company->status->isBlocking()) {
            return $this->unauthorized('Entreprise destinataire suspendue ou inactive.', JsonResponse::HTTP_FORBIDDEN);
        }

        // Cohérence : un marchand B possédant son propre secret ne peut pas cibler
        // un paiement ou une entreprise A dans le corps signé.
        $declaredCompanyId = $data['company_id'] ?? $data['payload']['company_id'] ?? null;
        if ($declaredCompanyId !== null && (int) $declaredCompanyId !== (int) $company->id) {
            return $this->unauthorized('Incohérence entre l\'entreprise signataire et le company_id du webhook.', JsonResponse::HTTP_FORBIDDEN);
        }

        $payment = $this->resolveTargetPayment($data);

        if ($payment) {
            if ((int) $payment->company_id !== (int) $company->id) {
                return $this->unauthorized('Le paiement ciblé n\'appartient pas à l\'entreprise authentifiée.', JsonResponse::HTTP_FORBIDDEN);
            }

            if ($payment->provider_id !== null && (int) $payment->provider_id !== (int) $provider->id) {
                return $this->unauthorized('Le paiement ciblé n\'a pas été initié via ce fournisseur.', JsonResponse::HTTP_FORBIDDEN);
            }
        } elseif ($this->extractPaymentId($data) !== null || $this->extractPaymentReference($data) !== null) {
            return $this->unauthorized('Paiement ciblé introuvable.', JsonResponse::HTTP_NOT_FOUND);
        }

        $request->attributes->set('payhub_webhook_verified', true);
        $request->attributes->set('payhub_webhook_provider', $provider);
        $request->attributes->set('payhub_webhook_company', $company);
        $request->attributes->set('payhub_webhook_company_provider', $matched);
        $request->attributes->set('payhub_webhook_payment', $payment);
        $request->attributes->set('payhub_webhook_raw', $rawPayload);

        // Normalisation par le driver M3 lorsqu'il est enregistré (Fake, Stripe…).
        // Pour un PSP sans driver enregistré, repli sur le DTO générique (même extraction).
        try {
            $gateway = app(ProviderManager::class)->forProvider($provider);
        } catch (UnsupportedGatewayException) {
            $gateway = null;
        }

        try {
            $eventData = $gateway !== null
                ? $gateway->parseAndVerifyWebhook($request)
                : WebhookEventData::fromGenericPayload(
                    $rawPayload,
                    $data,
                    (string) ($data['event'] ?? $data['type'] ?? '')
                );
        } catch (InvalidWebhookSignatureException $e) {
            return $this->unauthorized($e->getMessage());
        }

        if ($eventData->type === '') {
            return $this->unauthorized('Type d\'événement webhook manquant.', JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $request->attributes->set('payhub_webhook_event_data', $eventData);

        try {
            return $this->tenantContext->runForCompany($company, fn () => $next($request));
        } finally {
            $this->tenantContext->clear();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveTargetPayment(array $data): ?Payment
    {
        if ($paymentId = $this->extractPaymentId($data)) {
            return Payment::withoutTenancy()->find($paymentId);
        }

        if ($reference = $this->extractPaymentReference($data)) {
            return Payment::withoutTenancy()->where('reference', $reference)->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractPaymentId(array $data): ?int
    {
        $value = $data['payment_id']
            ?? $data['payload']['payment_id']
            ?? $data['data']['object']['metadata']['payment_id']
            ?? null;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractPaymentReference(array $data): ?string
    {
        $value = $data['payment_reference']
            ?? $data['reference']
            ?? $data['payload']['payment_reference']
            ?? $data['payload']['reference']
            ?? $data['data']['object']['metadata']['payment_reference']
            ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function unauthorized(string $message, int $status = JsonResponse::HTTP_UNAUTHORIZED): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], $status);
    }
}
