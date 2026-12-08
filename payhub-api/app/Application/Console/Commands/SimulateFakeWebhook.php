<?php

declare(strict_types=1);

namespace App\Application\Console\Commands;

use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Services\ProviderManager;
use App\Domain\Webhook\Services\WebhookService;
use App\Infrastructure\PaymentProviders\Fake\FakeGateway;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderBag;

/**
 * Déclenche un webhook signé du simulateur `fake` pour un paiement sandbox.
 *
 * Réservé à `local` / `testing` (ou `PAYHUB_ALLOW_FAKE_IN_PRODUCTION=true` explicite).
 * - Par défaut : vérifie la signature HMAC via `FakeGateway::parseAndVerifyWebhook` puis
 *   ingère via `WebhookService::ingestProviderWebhook` + `ProcessProviderWebhook` (aucun serveur web requis).
 * - Avec `--http` : envoie une vraie requête POST sur `/api/v1/webhooks/provider/{provider}`.
 */
class SimulateFakeWebhook extends Command
{
    protected $signature = 'payhub:simulate-webhook
        {payment : ID numérique, UUID ou référence du paiement}
        {--status=success : success|failed|expired|refunded}
        {--amount= : Montant cumulé remboursé en unités mineures (pour --status=refunded)}
        {--event-id= : Identifiant externe d\'événement (pour tester l\'idempotence de rejeu)}
        {--invalid-signature : Signe volontairement avec un mauvais secret (doit être rejeté)}
        {--http : Envoie une vraie requête HTTP vers APP_URL au lieu du traitement en processus}';

    protected $description = 'Simule un webhook PSP signé (driver fake) : succès, échec, expiration ou remboursement';

    public function handle(
        ProviderManager $providerManager,
        WebhookService $webhookService,
        TenantContext $tenantContext,
    ): int {
        if (! app()->environment(['local', 'testing'])
            && config('payhub.providers.fake.allow_in_production') !== true) {
            $this->error('Commande réservée aux environnements local/testing (ou PAYHUB_ALLOW_FAKE_IN_PRODUCTION=true).');

            return self::FAILURE;
        }

        $statusOption = strtolower((string) $this->option('status'));
        $event = match ($statusOption) {
            'success', 'succeeded' => 'payment.succeeded',
            'failed', 'failure' => 'payment.failed',
            'expired' => 'payment.expired',
            'refunded', 'refund' => 'payment.refunded',
            default => null,
        };

        if ($event === null) {
            $this->error("Statut « {$statusOption} » invalide. Valeurs acceptées : success, failed, expired, refunded.");

            return self::INVALID;
        }

        $identifier = (string) $this->argument('payment');
        $query = Payment::withoutTenancy();
        $payment = ctype_digit($identifier)
            ? $query->find((int) $identifier)
            : $query->where('uuid', $identifier)->orWhere('reference', $identifier)->first();

        if ($payment === null) {
            $this->error("Paiement « {$identifier} » introuvable.");

            return self::FAILURE;
        }

        try {
            [$gateway, $config] = $providerManager->gatewayAndConfigForPayment($payment);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $gateway instanceof FakeGateway) {
            $this->error('Ce paiement n\'utilise pas le driver « fake » : simulation refusée.');

            return self::FAILURE;
        }

        $secret = $config->getCredential('webhook_secret');
        if (! is_string($secret) || $secret === '') {
            $this->error('Aucun webhook_secret configuré sur ce fournisseur fake.');

            return self::FAILURE;
        }

        $overrides = [];
        if (is_string($this->option('event-id')) && $this->option('event-id') !== '') {
            $overrides['event_id'] = (string) $this->option('event-id');
        }
        if ($event === 'payment.failed') {
            $overrides['error_message'] = 'Échec simulé via payhub:simulate-webhook';
        }
        if ($event === 'payment.refunded') {
            $amountOption = $this->option('amount');
            $cumulative = $amountOption !== null && ctype_digit((string) $amountOption)
                ? (int) $amountOption
                : (int) $payment->amount;
            $overrides['amount_refunded'] = $cumulative;
            $overrides['refund_id'] = 'fake_re_cli_'.Str::lower(Str::random(12));
        }

        $signed = FakeGateway::buildSignedWebhook(
            $payment,
            $event,
            $secret,
            overrides: $overrides,
            validSignature: ! $this->option('invalid-signature'),
        );

        /** @var array<string, mixed> $payload */
        $payload = $signed['payload'];
        $raw = (string) $signed['raw'];
        /** @var array<string, string> $headers */
        $headers = $signed['headers'];
        $provider = $config->provider;
        $company = Company::withoutTenancy()->findOrFail((int) $payment->company_id);

        if ($this->option('http')) {
            $url = route('webhooks.provider', ['provider' => $provider->slug]);
            $response = Http::withHeaders($headers)
                ->withBody($raw, 'application/json')
                ->timeout(10)
                ->post($url);

            $this->info("HTTP {$response->status()} → {$url}");
            $this->line($response->body());

            return $response->successful() ? self::SUCCESS : self::FAILURE;
        }

        // Mode en processus : rejoue la vérification cryptographique réelle du driver puis l'ingestion.
        $request = Request::create(
            '/api/v1/webhooks/provider/'.$provider->slug,
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: $raw,
        );
        $request->headers = new HeaderBag($headers);
        $request->attributes->set('payhub_webhook_company', $company);
        $request->attributes->set('payhub_webhook_company_provider', $config);
        $request->attributes->set('payhub_webhook_verified', true);

        try {
            $normalized = $gateway->parseAndVerifyWebhook($request);
        } catch (InvalidWebhookSignatureException $e) {
            $this->warn('Webhook rejeté (401 équivalent) : '.$e->getMessage());

            return self::FAILURE;
        }

        try {
            $result = $tenantContext->runForCompany($company, fn (): array => $webhookService->ingestProviderWebhook(
                $company,
                $provider,
                $payment,
                $normalized->type,
                $payload,
                $raw,
                signatureVerified: true,
                normalized: $normalized,
            ));
        } finally {
            $tenantContext->clear();
        }

        $freshPayment = $payment->refresh();

        $this->info(sprintf(
            'Webhook %s #%d %s — statut file: %s | paiement %s : %s',
            $event,
            (int) $result['webhook']->id,
            $result['duplicate'] ? '(doublon idempotent)' : 'accepté',
            (string) $result['webhook']->status,
            $freshPayment->reference,
            $freshPayment->status->value,
        ));

        return self::SUCCESS;
    }
}
