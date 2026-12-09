<?php

/**
 * Repository pour les notifications
 */

namespace App\Domain\Notification\Repositories;

use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Models\NotificationTemplate;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class NotificationRepository
{
    // ==================== Notifications ====================

    /**
     * Crée une nouvelle notification
     */
    public function create(array $data): Notification
    {
        return Notification::create($data);
    }

    /**
     * Trouve une notification par son ID
     */
    public function findById(int $id): ?Notification
    {
        return Notification::find($id);
    }

    /**
     * Récupère les notifications d'une entreprise
     */
    public function getByCompanyId(int $companyId, int $perPage = 15): LengthAwarePaginator
    {
        return Notification::where('company_id', $companyId)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Récupère les notifications en attente
     */
    public function getPendingNotifications(): Collection
    {
        return Notification::pending()
            ->orderBy('created_at', 'asc')
            ->limit(100)
            ->get();
    }

    /**
     * Récupère les notifications à relancer
     */
    public function getRetryableNotifications(): Collection
    {
        return Notification::retryable()
            ->orderBy('next_retry_at', 'asc')
            ->limit(100)
            ->get();
    }

    /**
     * Met à jour une notification
     */
    public function update(Notification $notification, array $data): Notification
    {
        $notification->fill($data);
        $notification->save();

        return $notification;
    }

    /**
     * Supprime une notification
     */
    public function delete(Notification $notification): bool
    {
        return $notification->delete();
    }

    /**
     * Supprime les notifications de plus de X jours
     */
    public function deleteOlderThan(int $days): int
    {
        return Notification::where('created_at', '<', now()->subDays($days))
            ->delete();
    }

    // ==================== Templates ====================

    /**
     * Crée un template de notification
     */
    public function createTemplate(array $data): NotificationTemplate
    {
        return NotificationTemplate::create($data);
    }

    /**
     * Trouve un template par son ID
     */
    public function findTemplateById(int $id): ?NotificationTemplate
    {
        return NotificationTemplate::find($id);
    }

    /**
     * Récupère les templates d'une entreprise
     */
    public function getTemplatesByCompanyId(int $companyId): Collection
    {
        return NotificationTemplate::where('company_id', $companyId)
            ->get();
    }

    /**
     * Récupère un template par type et canal
     */
    public function getTemplateByTypeAndChannel(int $companyId, string $type, string $channel): ?NotificationTemplate
    {
        return NotificationTemplate::where('company_id', $companyId)
            ->where('type', $type)
            ->where('channel', $channel)
            ->first();
    }

    /**
     * Récupère le template par défaut pour un type et canal
     */
    public function getDefaultTemplate(string $type, string $channel): ?NotificationTemplate
    {
        return NotificationTemplate::whereNull('company_id')
            ->where('type', $type)
            ->where('channel', $channel)
            ->where('is_default', true)
            ->first();
    }

    /**
     * Met à jour un template
     */
    public function updateTemplate(NotificationTemplate $template, array $data): NotificationTemplate
    {
        $template->fill($data);
        $template->save();

        return $template;
    }

    /**
     * Supprime un template
     */
    public function deleteTemplate(NotificationTemplate $template): bool
    {
        return $template->delete();
    }
}
