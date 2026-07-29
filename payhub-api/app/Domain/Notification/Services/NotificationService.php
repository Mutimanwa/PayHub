<?php

namespace App\Domain\Notification\Services;

use App\Domain\Notification\Models\Notification;

class NotificationService
{
    public function createNotification(array $data): Notification
    {
        return Notification::create($data);
    }

    public function listNotifications(int $companyId)
    {
        return Notification::query()->where('company_id', $companyId)->get();
    }
}
