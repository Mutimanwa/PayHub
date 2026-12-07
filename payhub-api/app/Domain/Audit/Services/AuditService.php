<?php

/**
 * Service de journalisation d'audit
 * Gère la création et la consultation des logs d'audit
 */

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Repositories\AuditRepository;
use App\Domain\Identity\Models\User;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Http\Request;

class AuditService
{
    public function __construct(
        private readonly AuditRepository $auditRepository
    ) {}

    /**
     * Crée un log d'audit
     */
    public function log(
        string $action,
        string $resourceType,
        ?int $resourceId = null,
        ?int $companyId = null,
        ?int $userId = null,
        ?array $payload = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): AuditLog {
        $data = [
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'company_id' => $companyId,
            'user_id' => $userId,
            'payload' => $payload,
            'ip_address' => $ipAddress ?? request()->ip(),
            'user_agent' => $userAgent ?? request()->userAgent(),
        ];

        return $this->auditRepository->create($data);
    }

    /**
     * Log une action avec le contexte de la requête
     */
    public function logWithRequest(
        string $action,
        string $resourceType,
        ?int $resourceId = null,
        ?int $companyId = null,
        ?int $userId = null,
        ?array $payload = null,
        ?Request $request = null
    ): AuditLog {
        $request = $request ?? request();

        return $this->log(
            $action,
            $resourceType,
            $resourceId,
            $companyId,
            $userId,
            $payload,
            $request->ip(),
            $request->userAgent()
        );
    }

    /**
     * Log une action utilisateur
     */
    public function logUserAction(
        User $user,
        string $action,
        string $resourceType,
        ?int $resourceId = null,
        ?array $payload = null
    ): AuditLog {
        return $this->logWithRequest(
            $action,
            $resourceType,
            $resourceId,
            app(TenantContext::class)->companyId() ?? $user->company_id,
            $user->id,
            $payload
        );
    }

    /**
     * Log une connexion réussie
     */
    public function logLogin(User $user, ?Request $request = null): AuditLog
    {
        return $this->logWithRequest(
            AuditAction::LOGIN->value,
            AuditResourceType::USER->value,
            $user->id,
            app(TenantContext::class)->companyId() ?? $user->company_id,
            $user->id,
            ['email' => $user->email],
            $request
        );
    }

    /**
     * Log une tentative de connexion échouée
     */
    public function logLoginFailed(string $email, ?Request $request = null): AuditLog
    {
        return $this->logWithRequest(
            AuditAction::LOGIN_FAILED->value,
            AuditResourceType::USER->value,
            null,
            null,
            null,
            ['email' => $email],
            $request
        );
    }

    /**
     * Log une déconnexion
     */
    public function logLogout(User $user, ?Request $request = null): AuditLog
    {
        return $this->logWithRequest(
            AuditAction::LOGOUT->value,
            AuditResourceType::USER->value,
            $user->id,
            app(TenantContext::class)->companyId() ?? $user->company_id,
            $user->id,
            ['email' => $user->email],
            $request
        );
    }

    /**
     * Log la création d'un paiement
     */
    public function logPaymentCreated(
        int $paymentId,
        int $companyId,
        ?int $userId = null,
        ?array $data = null
    ): AuditLog {
        return $this->log(
            AuditAction::PAYMENT_CREATED->value,
            AuditResourceType::PAYMENT->value,
            $paymentId,
            $companyId,
            $userId,
            $data
        );
    }

    /**
     * Log la confirmation d'un paiement
     */
    public function logPaymentConfirmed(
        int $paymentId,
        int $companyId,
        ?int $userId = null,
        ?array $data = null
    ): AuditLog {
        return $this->log(
            AuditAction::PAYMENT_CONFIRMED->value,
            AuditResourceType::PAYMENT->value,
            $paymentId,
            $companyId,
            $userId,
            $data
        );
    }

    /**
     * Log l'échec d'un paiement
     */
    public function logPaymentFailed(
        int $paymentId,
        int $companyId,
        ?int $userId = null,
        ?string $error = null
    ): AuditLog {
        return $this->log(
            AuditAction::PAYMENT_FAILED->value,
            AuditResourceType::PAYMENT->value,
            $paymentId,
            $companyId,
            $userId,
            ['error' => $error]
        );
    }

    /**
     * Log la création d'une clé API
     */
    public function logApiKeyCreated(
        int $apiKeyId,
        int $companyId,
        int $userId,
        string $apiKeyName
    ): AuditLog {
        return $this->log(
            AuditAction::API_KEY_CREATED->value,
            AuditResourceType::API_KEY->value,
            $apiKeyId,
            $companyId,
            $userId,
            ['name' => $apiKeyName]
        );
    }

    /**
     * Log la révocation d'une clé API
     */
    public function logApiKeyRevoked(
        int $apiKeyId,
        int $companyId,
        int $userId,
        string $apiKeyName
    ): AuditLog {
        return $this->log(
            AuditAction::API_KEY_REVOKED->value,
            AuditResourceType::API_KEY->value,
            $apiKeyId,
            $companyId,
            $userId,
            ['name' => $apiKeyName]
        );
    }

    /**
     * Récupère les logs d'une entreprise
     */
    public function getLogsForCompany(int $companyId, int $perPage = 15)
    {
        return $this->auditRepository->getByCompanyId($companyId, $perPage);
    }

    /**
     * Récupère les logs d'un utilisateur
     */
    public function getLogsForUser(int $userId, int $perPage = 15)
    {
        return $this->auditRepository->getByUserId($userId, $perPage);
    }

    /**
     * Récupère les logs d'une ressource
     */
    public function getLogsForResource(string $resourceType, int $resourceId, int $perPage = 15)
    {
        return $this->auditRepository->getByResource($resourceType, $resourceId, $perPage);
    }

    /**
     * Récupère les logs critiques
     */
    public function getCriticalLogs(int $perPage = 15)
    {
        return $this->auditRepository->getCriticalLogs($perPage);
    }

    /**
     * Recherche des logs
     */
    public function searchLogs(string $search, ?int $companyId = null, int $perPage = 15)
    {
        return $this->auditRepository->search($search, $companyId, $perPage);
    }

    /**
     * Récupère les statistiques d'audit
     */
    public function getStats(?int $companyId = null): array
    {
        return $this->auditRepository->getStats($companyId);
    }

    /**
     * Nettoie les logs anciens
     */
    public function cleanupOldLogs(int $days = 90): int
    {
        return $this->auditRepository->deleteOlderThan($days);
    }
}
