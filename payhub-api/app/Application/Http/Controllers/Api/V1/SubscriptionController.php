<?php

/**
 * Contrôleur de gestion des abonnements
 */

namespace App\Application\Http\Controllers\Api\V1;

use App\Application\Http\Controllers\Controller;
use App\Domain\Merchant\Models\Company;
use App\Domain\Subscription\Models\Subscription;
use App\Domain\Subscription\Models\SubscriptionInvoice;
use App\Domain\Subscription\Repositories\SubscriptionRepository;
use App\Domain\Subscription\Services\SubscriptionService;
use App\Shared\Enums\SubscriptionInterval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function __construct(
        private readonly SubscriptionService $subscriptionService,
        private readonly SubscriptionRepository $subscriptionRepository
    ) {}

    // ==================== Abonnements ====================

    /**
     * Liste les abonnements d'une entreprise
     */
    public function index(int $companyId, Request $request): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $perPage = $request->input('per_page', 15);

        $subscriptions = $this->subscriptionRepository->getByCompanyId($companyId, $perPage);

        return response()->json([
            'success' => true,
            'data' => $subscriptions->map(function ($subscription) {
                return [
                    'id' => $subscription->id,
                    'customer_id' => $subscription->customer_id,
                    'plan_id' => $subscription->plan_id,
                    'plan_name' => $subscription->plan_name,
                    'amount' => $subscription->amount,
                    'currency' => $subscription->currency,
                    'interval' => $subscription->interval_label,
                    'status' => $subscription->status_label,
                    'is_active' => $subscription->isActive(),
                    'starts_at' => $subscription->starts_at,
                    'expires_at' => $subscription->expires_at,
                    'created_at' => $subscription->created_at,
                ];
            }),
            'meta' => [
                'current_page' => $subscriptions->currentPage(),
                'last_page' => $subscriptions->lastPage(),
                'per_page' => $subscriptions->perPage(),
                'total' => $subscriptions->total(),
            ],
        ]);
    }

    /**
     * Crée un abonnement
     */
    public function store(Request $request, int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);

        $validated = $request->validate([
            'customer_id' => ['required', 'string', 'max:255'],
            'plan_id' => ['required', 'string', 'max:255'],
            'plan_name' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'size:3'],
            'interval' => ['required', 'string', Rule::in(array_column(SubscriptionInterval::cases(), 'value'))],
            'interval_count' => ['nullable', 'integer', 'min:1'],
            'trial_days' => ['nullable', 'integer', 'min:0'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'metadata' => ['nullable', 'array'],
        ]);

        $subscription = $this->subscriptionService->createSubscription($company, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Abonnement créé avec succès.',
            'data' => $subscription,
        ], 201);
    }

    /**
     * Affiche les détails d'un abonnement
     */
    public function show(int $companyId, int $subscriptionId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $subscription = Subscription::where('company_id', $companyId)
            ->with(['initialPayment', 'invoices'])
            ->findOrFail($subscriptionId);

        return response()->json([
            'success' => true,
            'data' => [
                'subscription' => $subscription,
                'invoices' => $subscription->invoices,
            ],
        ]);
    }

    /**
     * Annule un abonnement
     */
    public function cancel(Request $request, int $companyId, int $subscriptionId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $subscription = Subscription::where('company_id', $companyId)
            ->findOrFail($subscriptionId);

        $this->subscriptionService->cancelSubscription(
            $subscription,
            $request->input('reason')
        );

        return response()->json([
            'success' => true,
            'message' => 'Abonnement annulé avec succès.',
            'data' => $subscription,
        ]);
    }

    /**
     * Récupère les statistiques des abonnements
     */
    public function stats(int $companyId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $stats = $this->subscriptionService->getStats($companyId);

        return response()->json([
            'success' => true,
            'data' => $stats,
        ]);
    }

    // ==================== Factures ====================

    /**
     * Liste les factures d'un abonnement
     */
    public function invoices(int $companyId, int $subscriptionId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $subscription = Subscription::where('company_id', $companyId)
            ->findOrFail($subscriptionId);

        $invoices = $this->subscriptionRepository->getInvoicesBySubscriptionId($subscriptionId);

        return response()->json([
            'success' => true,
            'data' => $invoices,
        ]);
    }

    /**
     * Affiche les détails d'une facture
     */
    public function showInvoice(int $companyId, int $subscriptionId, int $invoiceId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $subscription = Subscription::where('company_id', $companyId)
            ->findOrFail($subscriptionId);

        $invoice = SubscriptionInvoice::where('subscription_id', $subscriptionId)
            ->with('payment')
            ->findOrFail($invoiceId);

        return response()->json([
            'success' => true,
            'data' => $invoice,
        ]);
    }

    /**
     * Paye une facture
     */
    public function payInvoice(Request $request, int $companyId, int $subscriptionId, int $invoiceId): JsonResponse
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('view', $company);
        $subscription = Subscription::where('company_id', $companyId)
            ->findOrFail($subscriptionId);

        $invoice = SubscriptionInvoice::where('subscription_id', $subscriptionId)
            ->findOrFail($invoiceId);

        $result = $this->subscriptionService->processInvoicePayment($invoice, $request->all());

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Facture payée avec succès.',
            'data' => [
                'payment' => $result['payment'],
                'invoice' => $result['invoice'],
            ],
        ]);
    }
}
