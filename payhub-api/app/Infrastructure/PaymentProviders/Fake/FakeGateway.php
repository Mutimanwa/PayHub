<?php

declare(strict_types=1);

namespace App\Infrastructure\PaymentProviders\Fake;

use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Refund\Models\Refund;
use App\Domain\Webhook\Services\WebhookVerification\HmacSha256WebhookVerifier;
use App\Infrastructure\PaymentProviders\AbstractGateway;
use App\Infrastructure\PaymentProviders\Support\SecretRedactor;
use App\Shared\DTO\InitiationResult;
use App\Shared\DTO\ProviderStatusResult;
use App\Shared\DTO\RefundResult;
use App\Shared\DTO\WebhookEventData;
use App\Shared\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Simulateur PSP de bout en bout (aucun appel réseau externe).
 *
 * Permet de tester sans dépendance partenaire :
 *  - redirection hébergée (`payment_url`) et instruction USSD (`ussd_code`) ;
 *  - confirmation / échec / expiration via webhook HMAC-SHA256 horodaté ;
 *  - délai de confirmation (`delay_seconds`) et réconciliation par `fetchStatus()` ;
 *  - remboursements partiels puis totaux (synchrones ou asynchrones).
 *
 * Réservé à `local` / `testing` (ou staging hors production). En production,
 * bloqué sauf `PAYHUB_ALLOW_FAKE_IN_PRODUCTION=true` explicite.
 */
class FakeGateway extends AbstractGateway
{
    public function slug(): string
    {
        return 'fake';
    }

    public function initiate(Payment $payment, CompanyProvider $config): InitiationResult
    {
        $this->assertAllowed();
        $this->assertOutsideTransaction();

        $startedAt = hrtime(true);
        $txnId = 'fake_txn_'.Str::lower(Str::random(20));
        $simulation = $this->simulationOptions($payment, $config);

        if (($simulation['outcome'] ?? null) === 'timeout') {
            $this->logSimulated($config, (int) $payment->id, 'initiate', ['reference' => $payment->reference], ['error' => 'Simulated timeout'], null, $startedAt);

            throw new PaymentProviderException(
                message: 'Timeout simulé du fournisseur fake.',
                providerSlug: $this->slug(),
                indeterminate: true,
            );
        }

        $baseUrl = rtrim((string) config('payhub.providers.fake.checkout_base_url', 'https://sandbox.payhub.test/pay'), '/');
        $paymentUrl = $baseUrl.'/'.rawurlencode((string) $payment->reference).'?txn='.rawurlencode($txnId);
        $ussdPrefix = (string) ($config->getCredential('ussd_prefix') ?: config('payhub.providers.fake.ussd_prefix', '*144*1*'));
        $ussdCode = $ussdPrefix.$payment->amount.'#';

        $delaySeconds = max(0, (int) ($simulation['delay_seconds'] ?? 0));

        $status = match ($simulation['outcome'] ?? 'pending') {
            'failed', 'failure' => $delaySeconds > 0 ? InitiationResult::STATUS_PENDING : InitiationResult::STATUS_FAILED,
            'succeeded', 'success' => $delaySeconds > 0 ? InitiationResult::STATUS_PENDING : InitiationResult::STATUS_SUCCEEDED,
            'processing' => InitiationResult::STATUS_PROCESSING,
            default => InitiationResult::STATUS_PENDING,
        };

        $providerData = [
            'simulated' => true,
            'fake_outcome' => $simulation['outcome'] ?? 'pending',
            'fake_not_before' => $delaySeconds > 0 ? now()->addSeconds($delaySeconds)->toIso8601String() : null,
        ];

        $result = new InitiationResult(
            providerTransactionId: $txnId,
            status: $status,
            paymentUrl: $paymentUrl,
            ussdCode: $ussdCode,
            instructions: sprintf(
                'Composez %s ou ouvrez l\'URL hébergée pour confirmer %d %s (réf. %s).',
                $ussdCode,
                (int) $payment->amount,
                (string) $payment->currency,
                (string) $payment->reference
            ),
            failureReason: $status === InitiationResult::STATUS_FAILED ? 'Paiement refusé (simulation).' : null,
            providerData: $providerData,
        );

        $this->logSimulated(
            $config,
            (int) $payment->id,
            'initiate',
            ['reference' => $payment->reference, 'amount' => (int) $payment->amount, 'currency' => (string) $payment->currency],
            ['provider_transaction_id' => $txnId, 'status' => $status, 'payment_url' => $paymentUrl],
            $status === InitiationResult::STATUS_FAILED ? 422 : 200,
            $startedAt,
        );

        return $result;
    }

    public function parseAndVerifyWebhook(Request $request): WebhookEventData
    {
        $this->assertAllowed();

        $rawPayload = $request->getContent();
        $decoded = json_decode($rawPayload, true);
        $payload = is_array($decoded) ? $decoded : [];

        $unsignedAllowed = $request->attributes->get('payhub_webhook_unsigned_fake') === true;

        if (! $unsignedAllowed) {
            $config = $this->resolveRequestConfig($request);
            $secret = $config?->getCredential('webhook_secret');
            $tolerance = max(30, (int) config('payhub.webhooks.incoming_tolerance_seconds', 300));
            $verifier = new HmacSha256WebhookVerifier($tolerance);

            if (! is_string($secret) || $secret === '' || ! $verifier->verify($request, $rawPayload, $secret)) {
                throw new InvalidWebhookSignatureException('Signature HMAC-SHA256 du webhook fake absente, expirée ou invalide.');
            }
        }

        $event = (string) ($payload['event'] ?? $payload['type'] ?? '');

        if ($event === '') {
            throw new InvalidWebhookSignatureException('Type d\'événement manquant dans le webhook fake.');
        }

        $company = $request->attributes->get('payhub_webhook_company');
        $declaredCompanyId = $payload['company_id'] ?? $payload['payload']['company_id'] ?? null;
        if ($company instanceof Company && $declaredCompanyId !== null && (int) $declaredCompanyId !== (int) $company->id) {
            throw new InvalidWebhookSignatureException('company_id du webhook incohérent avec le signataire.');
        }

        $created = $payload['created_at'] ?? null;
        $base = WebhookEventData::fromGenericPayload($rawPayload, $payload, $event);

        return new WebhookEventData(
            eventId: $base->eventId,
            type: $base->type,
            paymentId: $base->paymentId,
            paymentReference: $base->paymentReference,
            providerTransactionId: $base->providerTransactionId,
            amount: $base->amount,
            amountRefunded: $base->amountRefunded,
            currency: isset($payload['currency']) && is_string($payload['currency'])
                ? strtoupper($payload['currency'])
                : $base->currency,
            failureReason: $base->failureReason,
            providerRefundId: isset($payload['refund_id']) && is_string($payload['refund_id'])
                ? $payload['refund_id']
                : $base->providerRefundId,
            refundReference: isset($payload['refund_reference']) && is_string($payload['refund_reference'])
                ? $payload['refund_reference']
                : null,
            payload: $payload,
            occurredAt: is_string($created) ? CarbonImmutable::parse($created) : CarbonImmutable::now(),
        );
    }

    public function fetchStatus(Payment $payment, CompanyProvider $config): ProviderStatusResult
    {
        $this->assertAllowed();
        $this->assertOutsideTransaction();

        $startedAt = hrtime(true);
        $simulation = $this->simulationOptions($payment, $config);
        $outcome = (string) ($simulation['outcome'] ?? 'pending');

        if (isset($simulation['not_before'])) {
            $notBefore = CarbonImmutable::parse((string) $simulation['not_before']);
            if ($notBefore->isFuture()) {
                $outcome = 'pending';
            }
        }

        $status = match ($outcome) {
            'succeeded', 'success' => 'succeeded',
            'failed', 'failure' => 'failed',
            'expired' => 'expired',
            'cancelled', 'canceled' => 'cancelled',
            'processing' => 'processing',
            default => 'pending',
        };

        $refunded = $payment->metadata['_provider']['fake_amount_refunded'] ?? null;
        $result = new ProviderStatusResult(
            status: $status,
            providerTransactionId: $payment->provider_transaction_id !== null ? (string) $payment->provider_transaction_id : null,
            amount: (int) $payment->amount,
            amountRefunded: is_numeric($refunded) ? (int) $refunded : null,
            currency: (string) $payment->currency,
            failureReason: $status === 'failed' ? 'Paiement refusé lors de la réconciliation (simulation).' : null,
        );

        $this->logSimulated(
            $config,
            (int) $payment->id,
            'fetch_status',
            ['provider_transaction_id' => $payment->provider_transaction_id],
            ['status' => $status],
            200,
            $startedAt,
        );

        return $result;
    }

    public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult
    {
        $this->assertAllowed();
        $this->assertOutsideTransaction();

        $startedAt = hrtime(true);

        // REFUND_PENDING est inclus : createRefund verrouille le paiement dans cet état avant l'appel PSP.
        $refundableStates = [
            PaymentStatus::SUCCESS,
            PaymentStatus::REFUNDED,
            PaymentStatus::REFUND_PENDING,
        ];

        if ($payment->provider_transaction_id === null || ! in_array($payment->status, $refundableStates, true)) {
            $this->logSimulated($config, (int) $payment->id, 'refund', ['refund' => $refund->reference], ['error' => 'Payment not refundable'], 422, $startedAt);

            throw new PaymentProviderException(
                message: 'Le paiement n\'a pas été encaissé auprès du fournisseur fake : remboursement impossible.',
                providerSlug: $this->slug(),
                httpCode: 422,
                indeterminate: false,
            );
        }

        $simulation = (array) ($payment->metadata['fake_simulation'] ?? []);
        $outcome = (string) ($simulation['refund_outcome'] ?? 'succeeded');
        $refundId = 'fake_re_'.Str::lower(Str::random(18));

        $status = match ($outcome) {
            'failed', 'failure' => RefundResult::STATUS_FAILED,
            'pending', 'processing', 'async' => RefundResult::STATUS_PENDING,
            default => RefundResult::STATUS_SUCCEEDED,
        };

        $alreadyRefunded = (int) ($payment->metadata['_provider']['fake_amount_refunded'] ?? 0);
        $cumulative = $status === RefundResult::STATUS_SUCCEEDED
            ? min((int) $payment->amount, $alreadyRefunded + (int) $refund->amount)
            : $alreadyRefunded;

        $result = new RefundResult(
            providerRefundId: $refundId,
            status: $status,
            amount: (int) $refund->amount,
            currency: (string) $payment->currency,
            failureReason: $status === RefundResult::STATUS_FAILED ? 'Remboursement refusé (simulation).' : null,
            providerData: [
                'fake_amount_refunded' => $cumulative,
                'payment_provider_data' => $status === RefundResult::STATUS_SUCCEEDED
                    ? ['fake_amount_refunded' => $cumulative]
                    : [],
            ],
        );

        $this->logSimulated(
            $config,
            (int) $payment->id,
            'refund',
            ['refund_reference' => $refund->reference, 'amount' => (int) $refund->amount],
            ['provider_refund_id' => $refundId, 'status' => $status, 'amount_refunded' => $cumulative],
            $status === RefundResult::STATUS_FAILED ? 422 : 200,
            $startedAt,
        );

        return $result;
    }

    public function healthCheck(CompanyProvider $config): bool
    {
        $this->assertOutsideTransaction();

        try {
            $this->assertAllowed();
            $this->assertOutsideTransaction();
        } catch (\Throwable) {
            return false;
        }

        return ! (bool) $config->getCredential('simulate_down', false);
    }

    /**
     * Construit une charge utile de webhook fake et sa signature HMAC-SHA256 horodatée
     * (utilisée par `payhub:simulate-webhook` et les tests E2E).
     *
     * @param  array<string, mixed>  $overrides
     * @return array{payload: array<string, mixed>, raw: string, headers: array<string, string>}
     */
    public static function buildSignedWebhook(
        Payment $payment,
        string $event,
        string $secret,
        ?int $timestamp = null,
        array $overrides = [],
        bool $validSignature = true,
    ): array {
        $payload = array_merge([
            'event_id' => 'fake_evt_'.Str::lower(Str::random(18)),
            'event' => $event,
            'company_id' => (int) $payment->company_id,
            'payment_id' => (int) $payment->id,
            'payment_reference' => (string) $payment->reference,
            'transaction_id' => (string) ($payment->provider_transaction_id ?? 'fake_txn_'.Str::lower(Str::random(20))),
            'amount' => (int) $payment->amount,
            'currency' => (string) $payment->currency,
            'created_at' => now()->toIso8601String(),
        ], $overrides);

        $raw = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return array_merge(['payload' => $payload, 'raw' => $raw], [
            'headers' => self::signRawPayload($raw, $secret, $timestamp, $validSignature),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function signRawPayload(string $raw, string $secret, ?int $timestamp = null, bool $validSignature = true): array
    {
        $ts = (string) ($timestamp ?? now()->getTimestamp());
        $signature = hash_hmac('sha256', $ts.'.'.$raw, $validSignature ? $secret : strrev($secret).'invalid');

        return [
            'Content-Type' => 'application/json',
            'X-Webhook-Timestamp' => $ts,
            'X-Webhook-Signature' => 'sha256='.$signature,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function simulationOptions(Payment $payment, CompanyProvider $config): array
    {
        $metadata = is_array($payment->metadata) ? $payment->metadata : [];
        $providerData = is_array($metadata['_provider'] ?? null) ? $metadata['_provider'] : [];
        $simulation = is_array($metadata['fake_simulation'] ?? null) ? $metadata['fake_simulation'] : [];

        $outcome = $simulation['outcome']
            ?? $providerData['fake_outcome']
            ?? $config->getCredential('simulate_outcome')
            ?? 'pending';

        $delaySeconds = $simulation['delay_seconds'] ?? $config->getCredential('simulate_delay_seconds', 0);
        $notBefore = $simulation['not_before'] ?? $providerData['fake_not_before'] ?? null;

        return [
            'outcome' => $outcome,
            'delay_seconds' => (int) $delaySeconds,
            'not_before' => is_string($notBefore) && $notBefore !== '' ? $notBefore : null,
        ];
    }

    private function assertAllowed(): void
    {
        if (app()->environment('production') && config('payhub.providers.fake.allow_in_production') !== true) {
            throw new PaymentProviderException(
                message: 'Le fournisseur « fake » est réservé aux environnements sandbox (local/testing/staging).',
                providerSlug: $this->slug(),
                httpCode: 403,
                indeterminate: false,
            );
        }
    }

    private function resolveRequestConfig(Request $request): ?CompanyProvider
    {
        $attached = $request->attributes->get('payhub_webhook_company_provider');
        if ($attached instanceof CompanyProvider) {
            return $attached;
        }

        $company = $request->attributes->get('payhub_webhook_company');
        $provider = $request->attributes->get('payhub_webhook_provider');

        if (! $company instanceof Company || ! $provider instanceof Provider) {
            return null;
        }

        return CompanyProvider::withoutTenancy()
            ->where('company_id', (int) $company->id)
            ->where('provider_id', (int) $provider->id)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     */
    private function logSimulated(
        CompanyProvider $config,
        int $paymentId,
        string $operation,
        array $request,
        array $response,
        ?int $httpCode,
        int $startedAt,
    ): void {
        $this->writeProviderLog(
            config: $config,
            paymentId: $paymentId,
            httpCode: $httpCode,
            durationMs: max(1, (int) round((hrtime(true) - $startedAt) / 1_000_000)),
            request: array_merge(['operation' => $operation, 'simulated' => true], $request),
            response: $response,
            knownSecrets: SecretRedactor::knownSecrets($config),
        );
    }
}
