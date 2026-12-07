<?php

declare(strict_types=1);

namespace App\Application\Jobs;

use App\Domain\Notification\Models\Notification;
use App\Shared\Enums\NotificationChannel;
use App\Shared\Enums\NotificationStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Envoie une notification email persistée sur la queue `notifications`.
 * CAS `pending|retry → sent` : un seul worker remet le message au transport SMTP/API.
 */
class SendEmailNotification implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly int $notificationId)
    {
        $this->onQueue('notifications');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        /** @var Notification|null $existing */
        $existing = Notification::withoutTenancy()->find($this->notificationId);
        if ($existing === null || $existing->channel !== NotificationChannel::EMAIL) {
            return;
        }

        $claimed = Notification::withoutTenancy()
            ->whereKey($this->notificationId)
            ->whereIn('status', [NotificationStatus::PENDING->value, NotificationStatus::RETRY->value])
            ->update([
                'status' => NotificationStatus::SENT->value,
                'attempts' => DB::raw('attempts + 1'),
                'sent_at' => now(),
                'next_retry_at' => null,
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return;
        }

        /** @var Notification $notification */
        $notification = $existing->refresh();

        try {
            Mail::raw((string) $notification->message, function ($message) use ($notification): void {
                $message->to((string) $notification->recipient)
                    ->subject((string) ($notification->subject ?? 'Notification PayHub'));
            });

            $notification->markAsDelivered();
        } catch (Throwable $e) {
            $willRetry = (int) $notification->attempts < max(1, (int) $notification->max_attempts);

            if ($willRetry) {
                $delays = $this->backoff();
                $delay = $delays[min(max(0, (int) $notification->attempts - 1), count($delays) - 1)];

                $notification->update([
                    'status' => NotificationStatus::RETRY->value,
                    'error_message' => mb_substr($e->getMessage(), 0, 1000),
                    'next_retry_at' => now()->addSeconds($delay),
                ]);

                if ($this->job !== null) {
                    $this->release($delay);
                }
            } else {
                $notification->markAsFailed(mb_substr($e->getMessage(), 0, 1000));

                Log::error('Notification email définitivement échouée', [
                    'notification_id' => $notification->id,
                    'company_id' => $notification->company_id,
                    'type' => $notification->type?->value,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
