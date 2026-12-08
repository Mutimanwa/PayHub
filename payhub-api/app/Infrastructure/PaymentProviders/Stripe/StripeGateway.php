<?php

declare(strict_types=1);

namespace App\Infrastructure\PaymentProviders\Stripe;

use App\Core\Exceptions\InvalidWebhookSignatureException;
use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Refund\Models\Refund;
use App\Domain\Webhook\Services\WebhookVerification\StripeWebhookVerifier;
use App\Infrastructure\PaymentProviders\AbstractGateway;
use App\Infrastructure\PaymentProviders\Support\SecretRedactor;
use App\Shared\DTO\InitiationResult;
use App\Shared\DTO\ProviderStatusResult;
use App\Shared\DTO\RefundResult;
use App\Shared\DTO\WebhookEventData;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Driver Stripe via HTTP REST natif (zéro SDK externe requis).
 *
 * - Par défaut : Stripe Checkout Session hébergée (aucune donnée carte ne transite par PayHub → SAQ A).
 * - Option `flow=payment_intent` : PaymentIntent + `client_secret` pour Payment Element côté marchand.
 * - Webhooks : `Stripe-Signature: t=…,v1=…` HMAC-SHA256, tolérance ±300 s.
 * - Toutes les écritures POST portent une `Idempotency-Key` déterministe (`payment.uuid` / `refund.uuid`).
 */
class StripeGateway extends AbstractGateway
{
    public function slug(): string
    {
        return 'stripe';
    }

    public function initiate(Payment $payment, CompanyProvider $config): InitiationResult
    {
        $flow = $payment->metadata['flow'] ?? $config->getCredential('flow', 'checkout');

        return $flow === 'payment_intent'
            ? $this->initiatePaymentIntent($payment, $config)
            : $this->initiateCheckoutSession($payment, $config);
    }

    public function parseAndVerifyWebhook(Request $request): WebhookEventData
    {
        $rawPayload = $request->getContent();
        $tolerance = max(30, (int) config('payhub.webhooks.incoming_tolerance_seconds', 300));
        $verifier = new StripeWebhookVerifier($tolerance);

        if (! $verifier->hasSignature($request)) {
            throw new InvalidWebhookSignatureException('En-tête Stripe-Signature manquant.');
        }

        $secrets = [];
        $attached = $request->attributes->get('payhub_webhook_company_provider');
        if ($attached instanceof CompanyProvider) {
            $secret = $attached->getCredential('webhook_secret');
            if (is_string($secret) && $secret !== '') {
                $secrets[] = $secret;
            }
        } else {
            // Rotation de secret / multi-endpoints Stripe : vérifier contre les secrets actifs Stripe.
            $candidates = CompanyProvider::withoutTenancy()
                ->whereHas('provider', fn ($query) => $query->where('slug', 'stripe'))
                ->where('status', 'active')
                ->get();

            foreach ($candidates as $candidate) {
                $secret = $candidate->getCredential('webhook_secret');
                if (is_string($secret) && $secret !== '') {
                    $secrets[] = $secret;
                }
            }
        }

        $verified = false;
        foreach ($secrets as $secret) {
            if ($verifier->verify($request, $rawPayload, $secret)) {
                $verified = true;
                break;
            }
        }

        if (! $verified) {
            throw new InvalidWebhookSignatureException('Signature Stripe-Signature invalide ou horodatage hors tolérance.');
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload) || ! isset($payload['id'], $payload['type'])) {
            throw new InvalidWebhookSignatureException('Charge utile webhook Stripe malformée.');
        }

        $type = (string) $payload['type'];
        $object = is_array($payload['data']['object'] ?? null) ? $payload['data']['object'] : [];
        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];

        $paymentId = $metadata['payment_id'] ?? null;
        $paymentReference = $metadata['payment_reference']
            ?? $metadata['reference']
            ?? $object['client_reference_id']
            ?? null;

        $providerTxnId = match (true) {
            str_starts_with($type, 'checkout.session.') => $this->stringOrNull($object['payment_intent'] ?? null)
                ?? $this->stringOrNull($object['id'] ?? null),
            $type === 'charge.refunded' => $this->stringOrNull($object['payment_intent'] ?? null)
                ?? $this->stringOrNull($object['id'] ?? null),
            default => $this->stringOrNull($object['id'] ?? null),
        };

        $amount = $object['amount_total'] ?? $object['amount'] ?? null;
        $amountRefunded = $object['amount_refunded'] ?? null;
        $currency = $object['currency'] ?? null;
        $lastError = is_array($object['last_payment_error'] ?? null) ? $object['last_payment_error'] : [];
        $reason = $lastError['message'] ?? null;

        $providerRefundId = $this->stringOrNull($object['refund_id'] ?? null);
        $latestRefund = $object['latest_refund'] ?? null;
        if ($providerRefundId === null && is_string($latestRefund)) {
            $providerRefundId = $latestRefund;
        }
        if ($providerRefundId === null && isset($object['refunds']['data'][0]['id'])) {
            $providerRefundId = $this->stringOrNull($object['refunds']['data'][0]['id']);
        }

        $created = $payload['created'] ?? null;

        return new WebhookEventData(
            eventId: substr((string) $payload['id'], 0, 191),
            type: WebhookEventData::normalizeType($type),
            paymentId: is_numeric($paymentId) && (int) $paymentId > 0 ? (int) $paymentId : null,
            paymentReference: is_string($paymentReference) && $paymentReference !== '' ? $paymentReference : null,
            providerTransactionId: $providerTxnId,
            amount: is_numeric($amount) ? (int) $amount : null,
            amountRefunded: is_numeric($amountRefunded) ? (int) $amountRefunded : null,
            currency: is_string($currency) && $currency !== '' ? strtoupper($currency) : null,
            failureReason: is_string($reason) && $reason !== '' ? $reason : null,
            providerRefundId: $providerRefundId,
            refundReference: null,
            payload: $payload,
            occurredAt: is_numeric($created) ? CarbonImmutable::createFromTimestampUTC((int) $created) : CarbonImmutable::now(),
        );
    }

    public function fetchStatus(Payment $payment, CompanyProvider $config): ProviderStatusResult
    {
        $txnId = (string) ($payment->provider_transaction_id ?? '');
        if ($txnId === '') {
            throw new PaymentProviderException('Aucun identifiant de transaction Stripe à réconcilier.', $this->slug(), 422);
        }

        if (str_starts_with($txnId, 'cs_')) {
            $response = $this->get("/checkout/sessions/{$txnId}", $payment, $config, 'fetch_checkout_session');
            $data = (array) $response->json();
            $paymentIntentId = $this->stringOrNull($data['payment_intent'] ?? null);
            $paid = ($data['payment_status'] ?? null) === 'paid';
            $expired = ($data['status'] ?? null) === 'expired';

            $status = match (true) {
                $paid => 'succeeded',
                $expired => 'expired',
                default => 'pending',
            };

            return new ProviderStatusResult(
                status: $status,
                providerTransactionId: $paymentIntentId ?? $txnId,
                amount: isset($data['amount_total']) && is_numeric($data['amount_total']) ? (int) $data['amount_total'] : null,
                amountRefunded: null,
                currency: isset($data['currency']) && is_string($data['currency']) ? strtoupper($data['currency']) : null,
                providerData: array_filter([
                    'checkout_session_id' => $txnId,
                    'payment_intent_id' => $paymentIntentId,
                ]),
            );
        }

        if (str_starts_with($txnId, 'pi_')) {
            $response = $this->get("/payment_intents/{$txnId}", $payment, $config, 'fetch_payment_intent');
            $data = (array) $response->json();
            $stripeStatus = (string) ($data['status'] ?? '');

            $status = match ($stripeStatus) {
                'succeeded' => 'succeeded',
                'canceled' => 'cancelled',
                'processing' => 'processing',
                default => 'pending',
            };

            $lastError = is_array($data['last_payment_error'] ?? null) ? $data['last_payment_error'] : [];

            return new ProviderStatusResult(
                status: $status,
                providerTransactionId: $txnId,
                amount: isset($data['amount_received']) && (int) $data['amount_received'] > 0
                    ? (int) $data['amount_received']
                    : (isset($data['amount']) && is_numeric($data['amount']) ? (int) $data['amount'] : null),
                amountRefunded: null,
                currency: isset($data['currency']) && is_string($data['currency']) ? strtoupper($data['currency']) : null,
                failureReason: isset($lastError['message']) && is_string($lastError['message']) ? $lastError['message'] : null,
                providerData: ['payment_intent_id' => $txnId],
            );
        }

        throw new PaymentProviderException(
            "Type d'identifiant Stripe non réconciliable par fetchStatus : {$txnId}",
            $this->slug(),
            422,
        );
    }

    public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult
    {
        $chargeTarget = $this->resolveRefundableTarget($payment, $config);

        $form = [
            'payment_intent' => $chargeTarget,
            'amount' => (int) $refund->amount,
            'metadata[refund_id]' => (string) $refund->id,
            'metadata[refund_reference]' => (string) $refund->reference,
            'metadata[payment_id]' => (string) $payment->id,
        ];

        $reason = $this->mapRefundReason($refund->reason !== null ? (string) $refund->reason : null);
        if ($reason !== null) {
            $form['reason'] = $reason;
        }

        $idempotencyKey = 'refund-'.$refund->uuid;
        $client = $this->authenticatedClient($config, ['Idempotency-Key' => $idempotencyKey])->asForm();
        $url = $this->baseUrl().'/refunds';

        $response = $this->performRequest(
            callback: fn (): Response => $client->post($url, $form),
            config: $config,
            paymentId: (int) $payment->id,
            operation: 'create_refund',
            requestContext: [
                'method' => 'POST',
                'url' => $url,
                'headers' => SecretRedactor::headers($client->getOptions()['headers'] ?? []),
                'form' => $form,
                'idempotency_key' => $idempotencyKey,
            ],
        );

        $data = (array) $response->json();
        $stripeStatus = (string) ($data['status'] ?? 'pending');

        $status = match ($stripeStatus) {
            'succeeded' => RefundResult::STATUS_SUCCEEDED,
            'failed', 'canceled' => RefundResult::STATUS_FAILED,
            default => RefundResult::STATUS_PENDING,
        };

        $failureReason = is_array($data['failure_reason'] ?? null)
            ? json_encode($data['failure_reason'])
            : ($this->stringOrNull($data['failure_reason'] ?? null));

        return new RefundResult(
            providerRefundId: (string) ($data['id'] ?? ''),
            status: $status,
            amount: isset($data['amount']) && is_numeric($data['amount']) ? (int) $data['amount'] : (int) $refund->amount,
            currency: isset($data['currency']) && is_string($data['currency']) ? strtoupper($data['currency']) : (string) $payment->currency,
            failureReason: $failureReason,
            providerData: [
                'payment_intent_id' => $chargeTarget,
            ],
        );
    }

    public function healthCheck(CompanyProvider $config): bool
    {
        $this->assertOutsideTransaction();

        try {
            $client = $this->authenticatedClient($config)->connectTimeout(5)->timeout(5);
            $url = $this->baseUrl().'/balance';
            $startedAt = hrtime(true);
            $response = $client->get($url);

            $this->writeProviderLog(
                config: $config,
                paymentId: null,
                httpCode: $response->status(),
                durationMs: (int) round((hrtime(true) - $startedAt) / 1_000_000),
                request: ['operation' => 'health_check', 'method' => 'GET', 'url' => $url],
                response: ['healthy' => $response->successful()],
                knownSecrets: SecretRedactor::knownSecrets($config),
            );

            return $response->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function initiateCheckoutSession(Payment $payment, CompanyProvider $config): InitiationResult
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $expiresAt = $payment->expires_at?->copy() ?? now()->addMinutes(30);
        // Stripe exige une expiration de Checkout Session entre 30 minutes et 24 heures.
        $stripeExpiresAt = $expiresAt->copy()
            ->max(now()->addMinutes(30)->addSeconds(5))
            ->min(now()->addHours(24));

        $form = [
            'mode' => 'payment',
            'client_reference_id' => (string) $payment->reference,
            'line_items[0][quantity]' => 1,
            'line_items[0][price_data][currency]' => strtolower((string) $payment->currency),
            'line_items[0][price_data][unit_amount]' => (int) $payment->amount,
            'line_items[0][price_data][product_data][name]' => 'Paiement '.$payment->reference,
            'success_url' => (string) ($payment->redirect_url ?: $appUrl.'/checkout/return?status=success&session_id={CHECKOUT_SESSION_ID}'),
            'cancel_url' => (string) ($payment->callback_url ?: $appUrl.'/checkout/return?status=cancelled'),
            'expires_at' => $stripeExpiresAt->getTimestamp(),
            'metadata[payment_id]' => (string) $payment->id,
            'metadata[payment_reference]' => (string) $payment->reference,
            'metadata[company_id]' => (string) $payment->company_id,
            'payment_intent_data[metadata][payment_id]' => (string) $payment->id,
            'payment_intent_data[metadata][payment_reference]' => (string) $payment->reference,
            'payment_intent_data[metadata][company_id]' => (string) $payment->company_id,
        ];

        if (is_string($payment->customer_email) && filter_var($payment->customer_email, FILTER_VALIDATE_EMAIL)) {
            $form['customer_email'] = $payment->customer_email;
        }

        $idempotencyKey = 'initiate-'.$payment->uuid;
        $client = $this->authenticatedClient($config, ['Idempotency-Key' => $idempotencyKey])->asForm();
        $url = $this->baseUrl().'/checkout/sessions';

        $response = $this->performRequest(
            callback: fn (): Response => $client->post($url, $form),
            config: $config,
            paymentId: (int) $payment->id,
            operation: 'create_checkout_session',
            requestContext: [
                'method' => 'POST',
                'url' => $url,
                'headers' => SecretRedactor::headers($client->getOptions()['headers'] ?? []),
                'form' => $form,
                'idempotency_key' => $idempotencyKey,
            ],
        );

        $data = (array) $response->json();
        $sessionId = (string) ($data['id'] ?? '');
        $paymentIntentId = $this->stringOrNull($data['payment_intent'] ?? null);

        return new InitiationResult(
            providerTransactionId: $sessionId,
            status: InitiationResult::STATUS_PENDING,
            paymentUrl: $this->stringOrNull($data['url'] ?? null),
            instructions: 'Redirigez le client vers payment_url pour régler par carte sur la page hébergée Stripe.',
            providerData: array_filter([
                'flow' => 'checkout',
                'checkout_session_id' => $sessionId,
                'payment_intent_id' => $paymentIntentId,
            ]),
        );
    }

    private function initiatePaymentIntent(Payment $payment, CompanyProvider $config): InitiationResult
    {
        $form = [
            'amount' => (int) $payment->amount,
            'currency' => strtolower((string) $payment->currency),
            'automatic_payment_methods[enabled]' => 'true',
            'description' => 'Paiement '.$payment->reference,
            'metadata[payment_id]' => (string) $payment->id,
            'metadata[payment_reference]' => (string) $payment->reference,
            'metadata[company_id]' => (string) $payment->company_id,
        ];

        if (is_string($payment->customer_email) && filter_var($payment->customer_email, FILTER_VALIDATE_EMAIL)) {
            $form['receipt_email'] = $payment->customer_email;
        }

        $idempotencyKey = 'initiate-'.$payment->uuid;
        $client = $this->authenticatedClient($config, ['Idempotency-Key' => $idempotencyKey])->asForm();
        $url = $this->baseUrl().'/payment_intents';

        $response = $this->performRequest(
            callback: fn (): Response => $client->post($url, $form),
            config: $config,
            paymentId: (int) $payment->id,
            operation: 'create_payment_intent',
            requestContext: [
                'method' => 'POST',
                'url' => $url,
                'headers' => SecretRedactor::headers($client->getOptions()['headers'] ?? []),
                'form' => $form,
                'idempotency_key' => $idempotencyKey,
            ],
        );

        $data = (array) $response->json();
        $intentId = (string) ($data['id'] ?? '');
        $stripeStatus = (string) ($data['status'] ?? 'requires_payment_method');

        return new InitiationResult(
            providerTransactionId: $intentId,
            status: $stripeStatus === 'succeeded' ? InitiationResult::STATUS_SUCCEEDED : InitiationResult::STATUS_PROCESSING,
            clientSecret: $this->stringOrNull($data['client_secret'] ?? null),
            instructions: 'Confirmez le PaymentIntent côté client avec Stripe.js et le client_secret fourni.',
            providerData: [
                'flow' => 'payment_intent',
                'payment_intent_id' => $intentId,
            ],
        );
    }

    private function resolveRefundableTarget(Payment $payment, CompanyProvider $config): string
    {
        $knownIntent = $payment->metadata['_provider']['payment_intent_id'] ?? null;
        if (is_string($knownIntent) && str_starts_with($knownIntent, 'pi_')) {
            return $knownIntent;
        }

        $txnId = (string) ($payment->provider_transaction_id ?? '');
        if (str_starts_with($txnId, 'pi_')) {
            return $txnId;
        }

        if (str_starts_with($txnId, 'cs_')) {
            $status = $this->fetchStatus($payment, $config);
            if ($status->providerTransactionId !== null && str_starts_with($status->providerTransactionId, 'pi_')) {
                return $status->providerTransactionId;
            }

            throw new PaymentProviderException(
                'La session Stripe ne possède pas encore de PaymentIntent encaissé à rembourser.',
                $this->slug(),
                422,
            );
        }

        throw new PaymentProviderException(
            'Identifiant Stripe non remboursable : '.$txnId,
            $this->slug(),
            422,
        );
    }

    private function get(string $path, Payment $payment, CompanyProvider $config, string $operation): Response
    {
        $client = $this->authenticatedClient($config);
        $url = $this->baseUrl().$path;

        return $this->performRequest(
            callback: fn (): Response => $client->get($url),
            config: $config,
            paymentId: (int) $payment->id,
            operation: $operation,
            requestContext: [
                'method' => 'GET',
                'url' => $url,
                'headers' => SecretRedactor::headers($client->getOptions()['headers'] ?? []),
            ],
        );
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function authenticatedClient(CompanyProvider $config, array $headers = []): PendingRequest
    {
        $apiKey = $config->getCredential('api_key') ?: $config->getCredential('secret_key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw ValidationException::withMessages([
                'credentials.api_key' => ['Clé secrète Stripe manquante (api_key dans CompanyProvider/ProviderCredential).'],
            ]);
        }

        $isSandbox = (string) $config->mode === 'sandbox';
        if ($isSandbox && str_starts_with($apiKey, 'sk_live_')) {
            throw ValidationException::withMessages([
                'credentials.api_key' => ['Clé Stripe LIVE refusée sur une configuration sandbox.'],
            ]);
        }
        if (! $isSandbox && str_starts_with($apiKey, 'sk_test_')) {
            throw ValidationException::withMessages([
                'credentials.api_key' => ['Clé Stripe TEST refusée sur une configuration live.'],
            ]);
        }

        return $this->http(array_merge([
            'Authorization' => 'Bearer '.$apiKey,
            'Stripe-Version' => '2024-06-20',
        ], $headers));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('payhub.providers.stripe.base_url', 'https://api.stripe.com/v1'), '/');
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function mapRefundReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $normalized = strtolower($reason);
        if (in_array($normalized, ['duplicate', 'fraudulent', 'requested_by_customer'], true)) {
            return $normalized;
        }

        if (str_contains($normalized, 'doublon') || str_contains($normalized, 'duplicate')) {
            return 'duplicate';
        }
        if (str_contains($normalized, 'fraude') || str_contains($normalized, 'fraud')) {
            return 'fraudulent';
        }

        return 'requested_by_customer';
    }
}
