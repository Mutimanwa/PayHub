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
            $reset = ProviderWebhook::withoutTenancy()
                ->whereKey((int) $webhook->id)
                ->where('status', (string) $webhook->status)
                ->update(['status' => 'received', 'updated_at' => now()]);

            if ($reset > 0) {
                ProcessProviderWebhook::dispatch((int) $webhook->id);
            }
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
