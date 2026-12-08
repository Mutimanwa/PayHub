<?php

declare(strict_types=1);

namespace App\Application\Jobs;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Exceptions\PaymentAmountMismatchException;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Services\WebhookService;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Traite de manière asynchrone et idempotente un webhook PSP préalablement vérifié
 * et persisté dans `provider_webhooks`.
 *
 * - CAS `received|failed → processing` : un seul worker traite l'événement ;
 * - Exécution dans le `TenantContext` de l'entreprise authentifiée par le secret HMAC ;
 * - Erreurs métier définitives (double capture, sous-paiement, incohérence) → `failed`
 *   immédiat + alerte (aucune boucle de retry) ;
 * - Erreurs transitoires (deadlock, coupure DB…) → remise en `received` + `release(backoff)`.
 */
class ProcessProviderWebhook implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 45;

    public function __construct(public readonly int $webhookId)
    {
        $this->onQueue((string) config('payhub.webhooks.queue', 'webhooks'));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 60, 300, 900];
    }

    public function handle(WebhookService $webhookService, TenantContext $tenantContext): void
    {
        $claimed = ProviderWebhook::withoutTenancy()
            ->whereKey($this->webhookId)
            ->whereIn('status', ['received', 'failed'])
            ->update([
                'status' => 'processing',
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return;
        }

        /** @var ProviderWebhook|null $webhook */
        $webhook = ProviderWebhook::withoutTenancy()->find($this->webhookId);
        if ($webhook === null) {
            return;
        }

        try {
            $company = $webhook->company_id !== null
                ? Company::withoutTenancy()->findOrFail((int) $webhook->company_id)
                : null;

            $work = fn () => $webhookService->handleStoredWebhook($webhook);

            if ($company instanceof Company) {
                try {
                    $tenantContext->runForCompany($company, $work);
                } finally {
                    $tenantContext->clear();
                }
            } else {
                $work();
            }

            $webhook->markAsProcessed();
        } catch (Throwable $e) {
            if ($this->isDefinitiveFailure($e)) {
                $webhook->markAsFailed($e->getMessage());

                Log::critical('Webhook PSP rejeté (erreur définitive de cohérence)', [
                    'webhook_id' => $webhook->id,
                    'provider_id' => $webhook->provider_id,
                    'payment_id' => $webhook->payment_id,
                    'event' => $webhook->event,
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);

                return;
            }

            $willRetry = (int) $webhook->attempts < $this->tries;
            $webhook->recordAttemptError($e->getMessage(), $willRetry);

            Log::warning('Échec transitoire du traitement d\'un webhook PSP', [
                'webhook_id' => $webhook->id,
                'attempt' => (int) $webhook->attempts,
                'will_retry' => $willRetry,
                'error' => $e->getMessage(),
            ]);

            if ($willRetry && $this->job !== null) {
                $delays = $this->backoff();
                $index = min(max(0, (int) $webhook->attempts - 1), count($delays) - 1);
                $this->release($delays[$index]);
            }
        }
    }

    private function isDefinitiveFailure(Throwable $e): bool
    {
        return $e instanceof PaymentAmountMismatchException
            || $e instanceof ConflictHttpException
            || $e instanceof InvalidArgumentException
            || $e instanceof ModelNotFoundException;
    }
}
