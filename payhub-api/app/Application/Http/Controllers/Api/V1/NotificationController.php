<?php

/**
 * Contrôleur de gestion des notifications
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Application\Http\Requests\Notification\CreateNotificationRequest;
use App\Application\Http\Requests\Notification\CreateTemplateRequest;
use App\Application\Http\Resources\NotificationResource;
use App\Application\Http\Resources\NotificationTemplateResource;
use App\Domain\Merchant\Models\Company;
use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Repositories\NotificationRepository;
use App\Domain\Notification\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly NotificationRepository $notificationRepository
    ) {}

    // ==================== Notifications ====================

    /**
     * Liste les notifications d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $perPage = $request->input('per_page', 15);

        $notifications = $this->notificationRepository->getByCompanyId($companyId, $perPage);

        return response()->json([
            'success' => true,
            'data' => NotificationResource::collection($notifications),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    /**
     * Envoie une notification
     */
    public function store(CreateNotificationRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $notification = $this->notificationService->send(
            $company,
            $request->input('type'),
            $request->input('channel'),
            $request->input('recipient'),
            $request->input('data', []),
            $request->input('user_id'),
            $request->input('payment_id')
        );

        return response()->json([
            'success' => true,
            'message' => 'Notification envoyée avec succès.',
            'data' => new NotificationResource($notification),
        ], 201);
    }

    /**
     * Affiche les détails d'une notification
     */
    public function show(int $companyId, int $notificationId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $notification = Notification::where('company_id', $companyId)
            ->findOrFail($notificationId);

        return response()->json([
            'success' => true,
            'data' => new NotificationResource($notification),
        ]);
    }

    /**
     * Relance une notification échouée
     */
    public function retry(int $companyId, int $notificationId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $notification = Notification::where('company_id', $companyId)
            ->findOrFail($notificationId);

        if (! $notification->canRetry()) {
            return response()->json([
                'success' => false,
                'message' => 'Cette notification ne peut pas être relancée.',
            ], 422);
        }

        $notification->prepareRetry();
        // TODO: Déclencher l'envoi

        return response()->json([
            'success' => true,
            'message' => 'Notification relancée avec succès.',
            'data' => new NotificationResource($notification),
        ]);
    }

    // ==================== Templates ====================

    /**
     * Liste les templates d'une entreprise
     */
    public function indexTemplates(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $templates = $this->notificationRepository->getTemplatesByCompanyId($companyId);

        return response()->json([
            'success' => true,
            'data' => NotificationTemplateResource::collection($templates),
        ]);
    }

    /**
     * Crée un template de notification
     */
    public function storeTemplate(CreateTemplateRequest $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $data = $request->validated();
        $data['company_id'] = $companyId;

        $template = $this->notificationRepository->createTemplate($data);

        return response()->json([
            'success' => true,
            'message' => 'Template créé avec succès.',
            'data' => new NotificationTemplateResource($template),
        ], 201);
    }

    /**
     * Met à jour un template
     */
    public function updateTemplate(CreateTemplateRequest $request, int $companyId, int $templateId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $template = NotificationTemplate::where('company_id', $companyId)
            ->findOrFail($templateId);

        $template = $this->notificationRepository->updateTemplate($template, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Template mis à jour avec succès.',
            'data' => new NotificationTemplateResource($template),
        ]);
    }

    /**
     * Supprime un template
     */
    public function destroyTemplate(int $companyId, int $templateId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $template = NotificationTemplate::where('company_id', $companyId)
            ->findOrFail($templateId);

        $this->notificationRepository->deleteTemplate($template);

        return response()->json([
            'success' => true,
            'message' => 'Template supprimé avec succès.',
        ]);
    }
}
