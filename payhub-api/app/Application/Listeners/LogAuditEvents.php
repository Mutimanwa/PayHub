<?php

/**
 * Listener pour journaliser les événements d'audit
 */

namespace App\Application\Listeners;

use App\Domain\Audit\Services\AuditService;
use App\Domain\Identity\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

class LogAuditEvents
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    /**
     * Journalise les événements d'authentification
     */
    public function handle($event): void
    {
        switch (true) {
            case $event instanceof Login:
                $this->handleLogin($event);
                break;
            case $event instanceof Logout:
                $this->handleLogout($event);
                break;
            case $event instanceof Failed:
                $this->handleFailedLogin($event);
                break;
        }
    }

    /**
     * Journalise une connexion
     */
    private function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->auditService->logLogin($event->user);
        }
    }

    /**
     * Journalise une déconnexion
     */
    private function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->auditService->logLogout($event->user);
        }
    }

    /**
     * Journalise une tentative de connexion échouée
     */
    private function handleFailedLogin(Failed $event): void
    {
        $this->auditService->logLoginFailed($event->credentials['email'] ?? 'unknown');
    }
}
