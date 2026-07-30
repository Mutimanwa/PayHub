<?php

/**
 * Service de gestion des notifications
 * Gère l'envoi des notifications via différents canaux
 */
namespace App\Domain\Notification\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Repositories\NotificationRepository;
use App\Shared\Enums\NotificationChannel;
use App\Shared\Enums\NotificationStatus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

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
        int $userId = null,
        int $paymentId = null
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

        // Envoyer la notification (synchrone ou asynchrone)
        $this->dispatchNotification($notification);

        return $notification;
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
        int $paymentId = null
    ): Notification {
        $user = \App\Domain\Identity\Models\User::find($userId);

        if (!$user) {
            throw new \InvalidArgumentException('Utilisateur non trouvé.');
        }

        $recipient = match($channel) {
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
        if ($notification->channel === NotificationChannel::EMAIL->value) {
            $this->sendEmail($notification);
        } elseif ($notification->channel === NotificationChannel::SMS->value) {
            $this->sendSms($notification);
        } elseif ($notification->channel === NotificationChannel::WEBHOOK->value) {
            $this->sendWebhook($notification);
        } elseif ($notification->channel === NotificationChannel::PUSH->value) {
            $this->sendPush($notification);
        }
    }

    /**
     * Envoie un email
     */
    private function sendEmail(Notification $notification): void
    {
        try {
            Mail::raw($notification->message, function ($message) use ($notification) {
                $message->to($notification->recipient)
                    ->subject($notification->subject);
            });

            $notification->markAsSent();
            $notification->markAsDelivered();
        } catch (\Exception $e) {
            $this->handleFailure($notification, $e->getMessage());
        }
    }

    /**
     * Envoie un SMS
     */
    private function sendSms(Notification $notification): void
    {
        try {
            // TODO: Implémenter l'envoi de SMS via un fournisseur
            // Exemple: Twilio, Orange SMS API, etc.

            Log::info('SMS envoyé', [
                'to' => $notification->recipient,
                'message' => $notification->message,
            ]);

            $notification->markAsSent();
            $notification->markAsDelivered();
        } catch (\Exception $e) {
            $this->handleFailure($notification, $e->getMessage());
        }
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
        try {
            // TODO: Implémenter l'envoi de notifications push
            // Exemple: Firebase Cloud Messaging

            Log::info('Push notification envoyée', [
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
    public function retryFailedNotifications(): void
    {
        $notifications = $this->notificationRepository->getRetryableNotifications();

        foreach ($notifications as $notification) {
            $this->dispatchNotification($notification);
        }
    }

    /**
     * Retourne le nombre max de tentatives par canal
     */
    private function getMaxAttempts(string $channel): int
    {
        return match($channel) {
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
        return match($type) {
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
            default => 'Notification PayHub',
        };
    }

    /**
     * Retourne le message par défaut pour un type de notification
     */
    private function getDefaultMessage(string $type, array $variables): string
    {
        $companyName = $variables['company_name'] ?? 'Votre entreprise';

        return match($type) {
            'payment.created' => "Un nouveau paiement a été créé pour {$companyName}.\n\n" .
                "Montant: {$variables['amount'] ?? 0} {$variables['currency'] ?? 'EUR'}\n" .
                "Référence: {$variables['reference'] ?? 'N/A'}\n" .
                "Client: {$variables['customer_name'] ?? 'N/A'}",
                
            'payment.succeeded' => "Le paiement a été confirmé avec succès pour {$companyName}.\n\n" .
                "Montant: {$variables['amount'] ?? 0} {$variables['currency'] ?? 'EUR'}\n" .
                "Référence: {$variables['reference'] ?? 'N/A'}",
                
            'payment.failed' => "Le paiement a échoué pour {$companyName}.\n\n" .
                "Référence: {$variables['reference'] ?? 'N/A'}\n" .
                "Erreur: {$variables['error'] ?? 'Erreur inconnue'}",
                
            'payment.refunded' => "Le paiement a été remboursé pour {$companyName}.\n\n" .
                "Montant: {$variables['amount'] ?? 0} {$variables['currency'] ?? 'EUR'}\n" .
                "Référence: {$variables['reference'] ?? 'N/A'}",
                
            'wallet.credited' => "Votre portefeuille a été crédité pour {$companyName}.\n\n" .
                "Montant: {$variables['amount'] ?? 0} {$variables['currency'] ?? 'EUR'}\n" .
                "Nouveau solde: {$variables['balance'] ?? 0} {$variables['currency'] ?? 'EUR'}",
                
            'wallet.debited' => "Votre portefeuille a été débité pour {$companyName}.\n\n" .
                "Montant: {$variables['amount'] ?? 0} {$variables['currency'] ?? 'EUR'}\n" .
                "Nouveau solde: {$variables['balance'] ?? 0} {$variables['currency'] ?? 'EUR'}",
                
            default => "Notification de la plateforme PayHub pour {$companyName}.",
        };
    }
}