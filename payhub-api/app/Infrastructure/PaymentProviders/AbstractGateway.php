<?php

declare(strict_types=1);

namespace App\Infrastructure\PaymentProviders;

use App\Core\Contracts\PaymentGatewayInterface;
use App\Core\Exceptions\PaymentProviderException;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\ProviderLog;
use App\Infrastructure\PaymentProviders\Support\SecretRedactor;
use App\Shared\Database\Transactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

abstract class AbstractGateway implements PaymentGatewayInterface
{
    /**
     * Interdit tout appel externe pendant qu'une transaction SQL est ouverte.
     * Une attente réseau de 15 s sous verrou FOR UPDATE provoquerait des deadlocks et du pool exhaustion.
     */
    protected function assertOutsideTransaction(): void
    {
        Transactions::assertNoneOpen(sprintf('Appel PSP « %s »', $this->slug()));
    }

    /**
     * @param  array<string, string>  $headers
     */
    protected function http(array $headers = []): PendingRequest
    {
        $this->assertOutsideTransaction();

        return Http::connectTimeout(5)
            ->timeout(max(1, (int) config('payhub.providers.timeout', 15)))
            ->acceptJson()
            ->withHeaders($headers);
    }

    /**
     * Exécute un appel HTTP PSP hors transaction, journalise dans `provider_logs`
     * (secrets masqués) et convertit les erreurs transport / HTTP en PaymentProviderException.
     *
     * @param  array<string, mixed>  $requestContext
     */
    protected function performRequest(
        callable $callback,
        CompanyProvider $config,
        ?int $paymentId,
        string $operation,
        array $requestContext = [],
    ): Response {
        $this->assertOutsideTransaction();

        $knownSecrets = SecretRedactor::knownSecrets($config);
        $startedAt = hrtime(true);
        $response = null;
        $exception = null;

        try {
            /** @var Response $response */
            $response = $callback();
        } catch (ConnectionException $e) {
            $exception = new PaymentProviderException(
                message: SecretRedactor::text('Connexion au PSP impossible ou expirée : '.$e->getMessage(), $knownSecrets),
                providerSlug: $this->slug(),
                httpCode: null,
                indeterminate: true,
                previous: $e,
            );
        } catch (PaymentProviderException $e) {
            $exception = $e;
        }

        $durationMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

        $body = $response?->body() ?? '';
        $decoded = $response?->json();
        $responseLog = is_array($decoded) ? $decoded : ['raw' => SecretRedactor::truncate($body)];

        $this->writeProviderLog(
            config: $config,
            paymentId: $paymentId,
            httpCode: $response?->status() ?? $exception?->httpCode,
            durationMs: $durationMs,
            request: array_merge(['operation' => $operation], $requestContext),
            response: $exception !== null && $response === null
                ? ['error' => $exception->getMessage(), 'indeterminate' => $exception->isIndeterminate()]
                : $responseLog,
            knownSecrets: $knownSecrets,
        );

        if ($exception !== null) {
            throw $exception;
        }

        if ($response === null) {
            throw new PaymentProviderException('Réponse PSP absente.', $this->slug(), indeterminate: true);
        }

        if (! $response->successful()) {
            $error = is_array($decoded) ? ($decoded['error'] ?? $decoded) : null;
            $rawMessage = is_array($error)
                ? (string) ($error['message'] ?? $error['detail'] ?? json_encode($error))
                : (is_string($error) ? $error : $response->reason());

            throw new PaymentProviderException(
                message: SecretRedactor::text(sprintf('PSP %s HTTP %d : %s', $this->slug(), $response->status(), $rawMessage), $knownSecrets),
                providerSlug: $this->slug(),
                httpCode: $response->status(),
                // 4xx = rejet définitif ; 408/409/429/5xx = potentiellement accepté côté PSP → à réconcilier.
                indeterminate: $response->serverError() || in_array($response->status(), [408, 409, 429], true),
                providerCode: is_array($error) && isset($error['code']) && is_string($error['code']) ? $error['code'] : null,
            );
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     * @param  list<string>  $knownSecrets
     */
    protected function writeProviderLog(
        CompanyProvider $config,
        ?int $paymentId,
        ?int $httpCode,
        int $durationMs,
        array $request,
        array $response,
        array $knownSecrets = [],
    ): void {
        try {
            ProviderLog::withoutTenancy()->create([
                'provider_id' => $config->provider_id,
                'payment_id' => $paymentId,
                'operation' => substr((string) ($request['operation'] ?? 'http'), 0, 50),
                'request' => SecretRedactor::data($request, $knownSecrets),
                'response' => SecretRedactor::data($response, $knownSecrets),
                'http_code' => $httpCode,
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            // La télémétrie ne doit jamais faire échouer une opération financière déjà aboutie côté PSP.
            Log::warning('Impossible d\'enregistrer provider_logs', [
                'provider' => $this->slug(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
