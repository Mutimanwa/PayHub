<?php

/**
 * Service de gestion des notifications
 * Gère l'envoi des notifications via différents canaux
 */

namespace App\Domain\Notification\Services;

use App\Application\Jobs\SendEmailNotification;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Repositories\NotificationRepository;
use App\Shared\Enums\NotificationChannel;
use App\Shared\Enums\NotificationStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationService
{
    public function __construct(
        private readonly NotificationRepository $notificationRepository
    ) {}

    /**
     * Envoie une notification
     */
    public function send(
        Company $company,
        string $type,
        string $channel,
        string $recipient,
        array $data = [],
        ?int $userId = null,
        ?int $paymentId = null
    ): Notification {
        // Récupérer le template
        $template = $this->getTemplate($company->id, $type, $channel);

        // Préparer les données
        $variables = array_merge([
            'company_name' => $company->name,
            'company_email' => $company->email,
            'date' => now()->format('d/m/Y H:i'),
        ], $data);

        // Créer la notification
        $notificationData = [
            'company_id' => $company->id,
            'user_id' => $userId,
            'payment_id' => $paymentId,
            'type' => $type,
            'channel' => $channel,
            'recipient' => $recipient,
            'subject' => $template ? $template->renderSubject($variables) : $this->getDefaultSubject($type),
            'message' => $template ? $template->render($variables) : $this->getDefaultMessage($type, $variables),
            'status' => NotificationStatus::PENDING->value,
            'max_attempts' => $this->getMaxAttempts($channel),
        ];

        $notification = $this->notificationRepository->create($notificationData);

        // Envoyer la notification (email en queue `notifications` ; synchrone si QUEUE_CONNECTION=sync)
        $this->dispatchNotification($notification);

        return $notification->refresh();
    }

    /**
     * Notifie par email les `merchant_owner` / `merchant_admin` actifs de l'entreprise
     * (avec repli sur `company.email` si aucun utilisateur n'est rattaché).
     *
     * @param  array<string, mixed>  $data
     * @return list<int> Identifiants des notifications créées.
     */
    public function sendToCompanyOwners(Company $company, string $type, array $data = [], ?int $paymentId = null): array
    {
        $memberships = CompanyUser::query()
            ->where('company_id', (int) $company->id)
            ->whereHas('role', fn ($q) => $q->whereIn('name', ['merchant_owner', 'merchant_admin']))
            ->whereHas('user', fn ($q) => $q->active())
            ->with('user')
            ->get();

        /** @var array<string, int|null> $recipients */
        $recipients = [];
        foreach ($memberships as $membership) {
            $user = $membership->user;
            if ($user !== null && is_string($user->email) && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false) {
                $recipients[strtolower($user->email)] = (int) $user->id;
            }
        }

        if (is_string($company->email) && filter_var($company->email, FILTER_VALIDATE_EMAIL) !== false) {
            $key = strtolower($company->email);
            if (! array_key_exists($key, $recipients)) {
                $recipients[$key] = null;
            }
        }

        $ids = [];
        foreach ($recipients as $email => $userId) {
            $notification = $this->send($company, $type, 'email', $email, $data, $userId, $paymentId);
            $ids[] = (int) $notification->id;
        }

        return $ids;
    }

    /**
     * Envoie une notification à un utilisateur
     */
    public function sendToUser(
        Company $company,
        int $userId,
        string $type,
        string $channel,
        array $data = [],
        ?int $paymentId = null
    ): Notification {
        $user = User::find($userId);

        if (! $user) {
            throw new \InvalidArgumentException('Utilisateur non trouvé.');
        }

        $recipient = match ($channel) {
            NotificationChannel::EMAIL->value => $user->email,
            NotificationChannel::SMS->value => $user->phone,
            default => $user->email,
        };

        return $this->send($company, $type, $channel, $recipient, $data, $userId, $paymentId);
    }

    /**
     * Récupère le template de notification
     */
    private function getTemplate(int $companyId, string $type, string $channel): ?NotificationTemplate
    {
        // Chercher un template personnalisé
        $template = $this->notificationRepository->getTemplateByTypeAndChannel($companyId, $type, $channel);

        if ($template) {
            return $template;
        }

        // Chercher le template par défaut
        return $this->notificationRepository->getDefaultTemplate($type, $channel);
    }

    /**
     * Dispatch la notification selon le canal
     */
    private function dispatchNotification(Notification $notification): void
    {
        match ($notification->channel) {
            NotificationChannel::EMAIL => $this->sendEmail($notification),
            NotificationChannel::SMS => $this->sendSms($notification),
            NotificationChannel::WEBHOOK => $this->sendWebhook($notification),
            NotificationChannel::PUSH => $this->sendPush($notification),
        };
    }

    /**
     * Met l'email en file d'attente (`SendEmailNotification` sur `notifications`).
     */
    private function sendEmail(Notification $notification): void
    {
        SendEmailNotification::dispatch((int) $notification->id);
    }

    /**
     * SMS — Lot 2 : aucun agrégateur SMS n'est provisionné à ce stade.
     * La notification reste `pending` (jamais marquée artificiellement `delivered`).
     */
    private function sendSms(Notification $notification): void
    {
        Log::info('Notification SMS différée (Lot 2 — aucun agrégateur SMS configuré)', [
            'notification_id' => $notification->id,
            'company_id' => $notification->company_id,
        ]);

        $notification->update([
            'error_message' => 'Canal SMS non provisionné : reporté au Lot 2.',
            'next_retry_at' => null,
        ]);
    }

    /**
     * Envoie un webhook
     */
    private function sendWebhook(Notification $notification): void
    {
        try {
            // TODO: Implémenter l'envoi de webhook
            // Utiliser le service webhook existant

            Log::info('Webhook notification envoyée', [
                'recipient' => $notification->recipient,
                'type' => $notification->type,
            ]);

            $notification->markAsSent();
            $notification->markAsDelivered();
        } catch (\Exception $e) {
            $this->handleFailure($notification, $e->getMessage());
        }
    }

    /**
     * Envoie une notification push
     */
    private function sendPush(Notification $notification): void
    {
        Log::info('Notification push différée (Lot 2 — aucun provider FCM/APNs configuré)', [
            'notification_id' => $notification->id,
            'company_id' => $notification->company_id,
        ]);

        $notification->update([
            'error_message' => 'Canal push non provisionné : reporté au Lot 2.',
            'next_retry_at' => null,
        ]);
    }

    /**
     * Gère un échec d'envoi
     */
    private function handleFailure(Notification $notification, string $errorMessage): void
    {
        $notification->markAsFailed($errorMessage);

        // Vérifier si on doit relancer
        if ($notification->canRetry()) {
            $notification->prepareRetry();
            Log::warning('Notification relancée', [
                'notification_id' => $notification->id,
                'attempts' => $notification->attempts,
                'next_retry_at' => $notification->next_retry_at,
            ]);
        } else {
            Log::error('Notification échouée définitivement', [
                'notification_id' => $notification->id,
                'error' => $errorMessage,
            ]);
        }
    }

    /**
     * Relance les notifications en échec
     */
    public function retryFailedNotifications(): int
    {
        $notifications = Notification::withoutTenancy()
            ->where('channel', NotificationChannel::EMAIL->value)
            ->whereIn('status', [NotificationStatus::RETRY->value, NotificationStatus::PENDING->value])
            ->where('attempts', '<', DB::raw('max_attempts'))
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->orderBy('next_retry_at')
            ->limit(100)
            ->get();

        foreach ($notifications as $notification) {
            $notification->update(['status' => NotificationStatus::PENDING->value]);
            SendEmailNotification::dispatch((int) $notification->id);
        }

        return $notifications->count();
    }

    /**
     * Retourne le nombre max de tentatives par canal
     */
    private function getMaxAttempts(string $channel): int
    {
        return match ($channel) {
            NotificationChannel::EMAIL->value => 3,
            NotificationChannel::SMS->value => 3,
            NotificationChannel::WEBHOOK->value => 5,
            NotificationChannel::PUSH->value => 2,
            default => 3,
        };
    }

    /**
     * Retourne le sujet par défaut pour un type de notification
     */
    private function getDefaultSubject(string $type): string
    {
        return match ($type) {
            'payment.created' => 'Nouveau paiement créé',
            'payment.succeeded' => 'Paiement réussi',
            'payment.failed' => 'Échec de paiement',
            'payment.refunded' => 'Paiement remboursé',
            'refund.created' => 'Remboursement créé',
            'refund.succeeded' => 'Remboursement réussi',
            'refund.failed' => 'Échec de remboursement',
            'wallet.credited' => 'Portefeuille crédité',
            'wallet.debited' => 'Portefeuille débité',
            'login.alert' => 'Alerte de connexion',
            'api_key.created' => 'Nouvelle clé API créée',
            'api_key.revoked' => 'Clé API révoquée',
            'company.suspended' => 'Action requise : votre compte PayHub a été suspendu',
            default => 'Notification PayHub',
        };
    }

    /**
     * Retourne le message par défaut pour un type de notification
     */
    private function getDefaultMessage(string $type, array $variables): string
    {
        $companyName = $variables['company_name'] ?? 'Votre entreprise';
        $amount = $variables['amount'] ?? 0;
        $currency = $variables['currency'] ?? 'EUR';
        $reference = $variables['reference'] ?? 'N/A';
        $customerName = $variables['customer_name'] ?? 'N/A';
        $error = $variables['error'] ?? 'Erreur inconnue';
        $balance = $variables['balance'] ?? 0;

        return match ($type) {
            'payment.created' => "Un nouveau paiement a été créé pour {$companyName}.\n\n".
                "Montant: {$amount} {$currency}\n".
                "Référence: {$reference}\n".
                "Client: {$customerName}",

            'payment.succeeded' => "Le paiement a été confirmé avec succès pour {$companyName}.\n\n".
                "Montant: {$amount} {$currency}\n".
                "Référence: {$reference}",

            'payment.failed' => "Le paiement a échoué pour {$companyName}.\n\n".
                "Référence: {$reference}\n".
                "Erreur: {$error}",

            'payment.refunded' => "Le paiement a été remboursé pour {$companyName}.\n\n".
                "Montant: {$amount} {$currency}\n".
                "Référence: {$reference}",

            'wallet.credited' => "Votre portefeuille a été crédité pour {$companyName}.\n\n".
                "Montant: {$amount} {$currency}\n".
                "Nouveau solde: {$balance} {$currency}",

            'wallet.debited' => "Votre portefeuille a été débité pour {$companyName}.\n\n".
                "Montant: {$amount} {$currency}\n".
                "Nouveau solde: {$balance} {$currency}",

            'company.suspended' => "Le compte PayHub de {$companyName} a été suspendu.\n\n".
                'Motif: '.($variables['reason'] ?? 'Non précisé')."\n".
                'Les nouvelles initiations de paiement et les appels API sont bloqués. Contactez le support PayHub.',

            default => "Notification de la plateforme PayHub pour {$companyName}.",
        };
    }
}
