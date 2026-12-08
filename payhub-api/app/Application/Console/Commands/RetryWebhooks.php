<?php

declare(strict_types=1);

namespace App\Application\Console\Commands;

use App\Application\Jobs\ProcessProviderWebhook;
use App\Domain\Notification\Services\NotificationService;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Domain\Webhook\Services\WebhookService;
use Illuminate\Console\Command;

/**
 * Filet de sécurité planifié :
 * - relance les livraisons marchand arrivées à maturité (`next_retry_at <= now`) ;
 * - ré-enfile les webhooks PSP entrants restés `received` ou bloqués en `processing` (crash worker) ;
 * - relance les notifications email arrivées à maturité.
 */
class RetryWebhooks extends Command
{
    protected $signature = 'payhub:retry-webhooks {--limit=100 : Taille maximale de chaque lot}';

    protected $description = 'Replanifie les webhooks marchand/PSP et notifications email en attente de retry';

    public function handle(WebhookService $webhookService, NotificationService $notificationService): int
    {
        $limit = min(1_000, max(1, (int) $this->option('limit')));

        $outgoing = $webhookService->retryFailedDeliveries();

        $stuckIncoming = ProviderWebhook::withoutTenancy()
            ->where(function ($q): void {
                $q->where(function ($received): void {
                    $received->where('status', 'received')
                        ->where('received_at', '<=', now()->subMinute());
                })->orWhere(function ($processing): void {
                    $processing->where('status', 'processing')
                        ->where('updated_at', '<=', now()->subMinutes(10));
                });
            })
            ->orderBy('received_at')
            ->limit($limit)
            ->get();

        foreach ($stuckIncoming as $webhook) {
            // Remise en file sans dépendre du nombre de lignes « modifiées » : MySQL ne
            // compte que les valeurs réellement changées (un webhook déjà `received` avec
            // le même `updated_at` renverrait 0) alors que SQLite compte les lignes
            // trouvées. Le job refait un CAS `received|failed → processing`, donc un
            // dispatch superflu reste sans effet métier (aucun double traitement).
            ProviderWebhook::withoutTenancy()
                ->whereKey((int) $webhook->id)
                ->whereIn('status', ['received', 'processing'])
                ->update([
                    'status' => 'received',
                    'processed_at' => null,
                    'updated_at' => now(),
                ]);

            ProcessProviderWebhook::dispatch((int) $webhook->id);
        }

        $emails = $notificationService->retryFailedNotifications();

        $this->info(sprintf(
            'Reprise planifiée : %d livraison(s) marchand, %d webhook(s) PSP, %d email(s).',
            $outgoing,
            $stuckIncoming->count(),
            $emails,
        ));

        return self::SUCCESS;
    }
}
