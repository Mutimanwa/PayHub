<?php

use App\Application\Http\Controllers\Api\V1\AdminDashboardController;
use App\Application\Http\Controllers\Api\V1\ApiKeyController;
use App\Application\Http\Controllers\Api\V1\AuditController;
use App\Application\Http\Controllers\Api\V1\AuthController;
use App\Application\Http\Controllers\Api\V1\CheckoutController;
use App\Application\Http\Controllers\Api\V1\CompanyController;
use App\Application\Http\Controllers\Api\V1\CompanyProviderController;
use App\Application\Http\Controllers\Api\V1\CompanySettingController;
use App\Application\Http\Controllers\Api\V1\CustomerController;
use App\Application\Http\Controllers\Api\V1\DeveloperController;
use App\Application\Http\Controllers\Api\V1\FeeController;
use App\Application\Http\Controllers\Api\V1\FraudController;
use App\Application\Http\Controllers\Api\V1\LedgerController;
use App\Application\Http\Controllers\Api\V1\NotificationController;
use App\Application\Http\Controllers\Api\V1\PaymentController;
use App\Application\Http\Controllers\Api\V1\PaymentIntentController;
use App\Application\Http\Controllers\Api\V1\PayoutController;
use App\Application\Http\Controllers\Api\V1\ProviderController;
use App\Application\Http\Controllers\Api\V1\RefundController;
use App\Application\Http\Controllers\Api\V1\ReportingController;
use App\Application\Http\Controllers\Api\V1\RolePermissionController;
use App\Application\Http\Controllers\Api\V1\SessionController;
use App\Application\Http\Controllers\Api\V1\SubscriptionController;
use App\Application\Http\Controllers\Api\V1\WalletController;
use App\Application\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes V1
|--------------------------------------------------------------------------
|
| Toutes les routes sont versionnées en /api/v1
| L'authentification se fait via Sanctum (Bearer Token)
|
*/

Route::prefix('v1')->group(function () {

    // =====================================================
    // ROUTES PUBLIQUES (Sans authentification)
    // =====================================================

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [SessionController::class, 'login']);
        Route::post('/password/reset', [AuthController::class, 'resetPassword']);
        Route::post('/password/forgot', [AuthController::class, 'forgotPassword']);
    });

    // Webhooks fournisseurs (publics)
    Route::post('/webhooks/provider/{provider}', [WebhookController::class, 'handleProviderWebhook']);

    // Documentation publique
    Route::get('/docs', [DeveloperController::class, 'docs']);
    Route::get('/sdks', [DeveloperController::class, 'sdks']);

    // =====================================================
    // ROUTES PROTÉGÉES (Authentification requise)
    // =====================================================

    Route::middleware('auth:sanctum')->group(function () {

        // =====================================================
        // 1. AUTHENTIFICATION
        // =====================================================

        Route::prefix('auth')->group(function () {
            Route::post('/logout', [SessionController::class, 'logout']);
            Route::post('/refresh', [SessionController::class, 'refresh']);
            Route::get('/me', [SessionController::class, 'me']);
            Route::post('/2fa/enable', [SessionController::class, 'enableTwoFactor']);
            Route::post('/2fa/disable', [SessionController::class, 'disableTwoFactor']);
            Route::post('/password/change', [AuthController::class, 'changePassword']);
        });

        // =====================================================
        // 2. RÔLES & PERMISSIONS
        // =====================================================

        Route::prefix('roles-permissions')->group(function () {
            // Rôles
            Route::get('/roles', [RolePermissionController::class, 'indexRoles']);
            Route::post('/roles', [RolePermissionController::class, 'createRole']);
            Route::get('/roles/{id}', [RolePermissionController::class, 'showRole']);
            Route::put('/roles/{id}', [RolePermissionController::class, 'updateRole']);
            Route::delete('/roles/{id}', [RolePermissionController::class, 'deleteRole']);

            // Permissions
            Route::get('/permissions', [RolePermissionController::class, 'indexPermissions']);
            Route::post('/permissions', [RolePermissionController::class, 'createPermission']);
            Route::get('/permissions/{id}', [RolePermissionController::class, 'showPermission']);
            Route::delete('/permissions/{id}', [RolePermissionController::class, 'deletePermission']);

            // Assignations
            Route::post('/assign', [RolePermissionController::class, 'assignPermission']);
            Route::post('/revoke', [RolePermissionController::class, 'revokePermission']);
            Route::post('/roles/{id}/sync', [RolePermissionController::class, 'syncPermissions']);
        });

        // =====================================================
        // 3. ENTREPRISES (Merchant)
        // =====================================================

        Route::prefix('companies')->group(function () {
            Route::get('/', [CompanyController::class, 'index']);
            Route::post('/', [CompanyController::class, 'store']);
            Route::get('/{company}', [CompanyController::class, 'show']);
            Route::put('/{company}', [CompanyController::class, 'update']);
            Route::delete('/{company}', [CompanyController::class, 'destroy']);
            Route::post('/{company}/restore', [CompanyController::class, 'restore']);
            Route::post('/{company}/activate', [CompanyController::class, 'activate']);
            Route::post('/{company}/suspend', [CompanyController::class, 'suspend']);
            Route::post('/{company}/reactivate', [CompanyController::class, 'reactivate']);
            Route::get('/{company}/stats', [CompanyController::class, 'stats']);

            // Paramètres d'entreprise
            Route::get('/{company}/settings', [CompanySettingController::class, 'show']);
            Route::put('/{company}/settings', [CompanySettingController::class, 'update']);
            Route::post('/{company}/settings/notifications', [CompanySettingController::class, 'toggleNotifications']);
        });

        // =====================================================
        // 4. UTILISATEURS
        // =====================================================

        Route::prefix('users')->group(function () {
            Route::get('/', [AuthController::class, 'index']);
            Route::post('/', [AuthController::class, 'store']);
            Route::get('/{user}', [AuthController::class, 'show']);
            Route::put('/{user}', [AuthController::class, 'update']);
            Route::delete('/{user}', [AuthController::class, 'destroy']);
            Route::post('/{user}/block', [AuthController::class, 'block']);
            Route::post('/{user}/unblock', [AuthController::class, 'unblock']);
        });

        // =====================================================
        // 5. CLIÉS API
        // =====================================================

        Route::prefix('api-keys')->group(function () {
            Route::get('/company/{company}', [ApiKeyController::class, 'index']);
            Route::post('/', [ApiKeyController::class, 'store']);
            Route::delete('/{id}', [ApiKeyController::class, 'destroy']);
            Route::post('/{id}/rotate', [ApiKeyController::class, 'rotate']);
        });

        // =====================================================
        // 6. FOURNISSEURS (Providers)
        // =====================================================

        Route::prefix('providers')->group(function () {
            Route::get('/', [ProviderController::class, 'index']);
            Route::post('/', [ProviderController::class, 'store']);
            Route::get('/{provider}', [ProviderController::class, 'show']);
            Route::put('/{provider}', [ProviderController::class, 'update']);
            Route::delete('/{provider}', [ProviderController::class, 'destroy']);
            Route::post('/{provider}/activate', [ProviderController::class, 'activate']);
            Route::post('/{provider}/deactivate', [ProviderController::class, 'deactivate']);
            Route::get('/{provider}/stats', [ProviderController::class, 'stats']);
            Route::get('/available/company/{company}', [ProviderController::class, 'availableForCompany']);
        });

        // Configuration fournisseurs par entreprise
        Route::prefix('company/{company}/providers')->group(function () {
            Route::get('/', [CompanyProviderController::class, 'index']);
            Route::post('/', [CompanyProviderController::class, 'store']);
            Route::get('/{provider}', [CompanyProviderController::class, 'show']);
            Route::put('/{provider}', [CompanyProviderController::class, 'update']);
            Route::delete('/{provider}', [CompanyProviderController::class, 'destroy']);
            Route::post('/default', [CompanyProviderController::class, 'setDefault']);
            Route::post('/{provider}/health', [CompanyProviderController::class, 'checkHealth']);
        });

        // =====================================================
        // 7. PAIEMENTS
        // =====================================================

        Route::prefix('payments')->group(function () {
            Route::get('/', [PaymentController::class, 'index']);
            Route::post('/', [PaymentController::class, 'store']);
            Route::get('/{payment}', [PaymentController::class, 'show']);
            Route::get('/{payment}/status', [PaymentController::class, 'status']);
            Route::post('/{payment}/cancel', [PaymentController::class, 'cancel']);
            Route::post('/{payment}/process', [PaymentController::class, 'process']);
            Route::get('/stats', [PaymentController::class, 'stats']);
        });

        // =====================================================
        // 8. INTENTIONS DE PAIEMENT
        // =====================================================

        Route::prefix('payment-intents')->group(function () {
            Route::get('/company/{company}', [PaymentIntentController::class, 'index']);
            Route::post('/', [PaymentIntentController::class, 'store']);
            Route::get('/{uuid}', [PaymentIntentController::class, 'show']);
            Route::post('/{uuid}/confirm', [PaymentIntentController::class, 'confirm']);
            Route::post('/{uuid}/cancel', [PaymentIntentController::class, 'cancel']);
            Route::get('/stats/company/{company}', [PaymentIntentController::class, 'stats']);
        });

        // =====================================================
        // 9. SESSIONS DE CHECKOUT
        // =====================================================

        Route::prefix('checkout')->group(function () {
            Route::get('/company/{company}', [CheckoutController::class, 'index']);
            Route::post('/company/{company}', [CheckoutController::class, 'store']);
            Route::get('/{token}', [CheckoutController::class, 'show']);
            Route::post('/{token}/process', [CheckoutController::class, 'process']);
            Route::post('/{token}/cancel', [CheckoutController::class, 'cancel']);
            Route::get('/stats/company/{company}', [CheckoutController::class, 'stats']);
        });

        // =====================================================
        // 10. REMBOURSEMENTS
        // =====================================================

        Route::prefix('refunds')->group(function () {
            // Remboursements d'un paiement
            Route::get('/payment/{payment}', [RefundController::class, 'index']);
            Route::post('/payment/{payment}', [RefundController::class, 'store']);
            Route::get('/payment/{payment}/{refund}', [RefundController::class, 'show']);
            Route::post('/payment/{payment}/{refund}/process', [RefundController::class, 'process']);
            Route::post('/payment/{payment}/{refund}/cancel', [RefundController::class, 'cancel']);

            // Remboursements d'une entreprise
            Route::get('/company/{company}', [RefundController::class, 'companyRefunds']);
            Route::get('/company/{company}/stats', [RefundController::class, 'stats']);
            Route::get('/company/{company}/monthly', [RefundController::class, 'monthlyStats']);
        });

        // =====================================================
        // 11. RETRAITS (Payouts)
        // =====================================================

        Route::prefix('payouts')->group(function () {
            Route::get('/company/{company}', [PayoutController::class, 'index']);
            Route::post('/company/{company}', [PayoutController::class, 'store']);
            Route::get('/company/{company}/{payout}', [PayoutController::class, 'show']);
            Route::post('/company/{company}/{payout}/process', [PayoutController::class, 'process']);
            Route::post('/company/{company}/{payout}/cancel', [PayoutController::class, 'cancel']);
            Route::get('/company/{company}/stats', [PayoutController::class, 'stats']);
            Route::get('/company/{company}/monthly', [PayoutController::class, 'monthlyStats']);
        });

        // =====================================================
        // 12. WALLET & LEDGER
        // =====================================================

        Route::prefix('wallet')->group(function () {
            Route::get('/company/{company}', [WalletController::class, 'index']);
            Route::post('/company/{company}', [WalletController::class, 'store']);
            Route::get('/company/{company}/{currency}', [WalletController::class, 'show']);
            Route::get('/company/{company}/{currency}/transactions', [WalletController::class, 'transactions']);
            Route::post('/company/{company}/{currency}/freeze', [WalletController::class, 'freeze']);
            Route::post('/company/{company}/{currency}/unfreeze', [WalletController::class, 'unfreeze']);
            Route::get('/company/{company}/stats', [WalletController::class, 'stats']);
        });

        Route::prefix('ledger')->group(function () {
            Route::get('/company/{company}', [LedgerController::class, 'index']);
            Route::post('/company/{company}', [LedgerController::class, 'store']);
            Route::get('/company/{company}/{entry}', [LedgerController::class, 'show']);
            Route::post('/company/{company}/{entry}/post', [LedgerController::class, 'post']);
            Route::post('/company/{company}/{entry}/void', [LedgerController::class, 'void']);
            Route::get('/company/{company}/balance', [LedgerController::class, 'balance']);
        });

        // =====================================================
        // 13. CLIENTS
        // =====================================================

        Route::prefix('customers')->group(function () {
            Route::get('/company/{company}', [CustomerController::class, 'index']);
            Route::post('/company/{company}', [CustomerController::class, 'store']);
            Route::get('/company/{company}/{customer}', [CustomerController::class, 'show']);
            Route::put('/company/{company}/{customer}', [CustomerController::class, 'update']);
            Route::post('/company/{company}/{customer}/activate', [CustomerController::class, 'activate']);
            Route::post('/company/{company}/{customer}/deactivate', [CustomerController::class, 'deactivate']);
            Route::post('/company/{company}/{customer}/block', [CustomerController::class, 'block']);
            Route::get('/company/{company}/stats', [CustomerController::class, 'stats']);
            Route::get('/company/{company}/top', [CustomerController::class, 'top']);
        });

        // =====================================================
        // 14. ABONNEMENTS
        // =====================================================

        Route::prefix('subscriptions')->group(function () {
            Route::get('/company/{company}', [SubscriptionController::class, 'index']);
            Route::post('/company/{company}', [SubscriptionController::class, 'store']);
            Route::get('/company/{company}/{subscription}', [SubscriptionController::class, 'show']);
            Route::post('/company/{company}/{subscription}/cancel', [SubscriptionController::class, 'cancel']);
            Route::get('/company/{company}/stats', [SubscriptionController::class, 'stats']);

            // Factures
            Route::get('/company/{company}/{subscription}/invoices', [SubscriptionController::class, 'invoices']);
            Route::get('/company/{company}/{subscription}/invoices/{invoice}', [SubscriptionController::class, 'showInvoice']);
            Route::post('/company/{company}/{subscription}/invoices/{invoice}/pay', [SubscriptionController::class, 'payInvoice']);
        });

        // =====================================================
        // 15. WEBHOOKS
        // =====================================================

        Route::prefix('webhooks')->group(function () {
            // Endpoints
            Route::get('/endpoints/company/{company}', [WebhookController::class, 'indexEndpoints']);
            Route::post('/endpoints/company/{company}', [WebhookController::class, 'storeEndpoint']);
            Route::put('/endpoints/company/{company}/{endpoint}', [WebhookController::class, 'updateEndpoint']);
            Route::delete('/endpoints/company/{company}/{endpoint}', [WebhookController::class, 'destroyEndpoint']);
            Route::post('/endpoints/company/{company}/{endpoint}/activate', [WebhookController::class, 'activateEndpoint']);
            Route::post('/endpoints/company/{company}/{endpoint}/deactivate', [WebhookController::class, 'deactivateEndpoint']);

            // Livraisons
            Route::get('/deliveries/company/{company}', [WebhookController::class, 'indexDeliveries']);
            Route::post('/deliveries/company/{company}/{delivery}/retry', [WebhookController::class, 'retryDelivery']);
        });

        // =====================================================
        // 16. NOTIFICATIONS
        // =====================================================

        Route::prefix('notifications')->group(function () {
            Route::get('/company/{company}', [NotificationController::class, 'index']);
            Route::post('/company/{company}', [NotificationController::class, 'store']);
            Route::get('/company/{company}/{notification}', [NotificationController::class, 'show']);
            Route::post('/company/{company}/{notification}/retry', [NotificationController::class, 'retry']);

            // Templates
            Route::get('/templates/company/{company}', [NotificationController::class, 'indexTemplates']);
            Route::post('/templates/company/{company}', [NotificationController::class, 'storeTemplate']);
            Route::put('/templates/company/{company}/{template}', [NotificationController::class, 'updateTemplate']);
            Route::delete('/templates/company/{company}/{template}', [NotificationController::class, 'destroyTemplate']);
        });

        // =====================================================
        // 17. FRAUDE
        // =====================================================

        Route::prefix('fraud')->group(function () {
            // Règles
            Route::get('/rules/company/{company}', [FraudController::class, 'indexRules']);
            Route::post('/rules/company/{company}', [FraudController::class, 'storeRule']);
            Route::put('/rules/company/{company}/{rule}', [FraudController::class, 'updateRule']);
            Route::delete('/rules/company/{company}/{rule}', [FraudController::class, 'destroyRule']);
            Route::post('/rules/company/{company}/{rule}/activate', [FraudController::class, 'activateRule']);
            Route::post('/rules/company/{company}/{rule}/deactivate', [FraudController::class, 'deactivateRule']);

            // Alertes
            Route::get('/alerts/company/{company}', [FraudController::class, 'indexAlerts']);
            Route::get('/alerts/company/{company}/{alert}', [FraudController::class, 'showAlert']);
            Route::post('/alerts/company/{company}/{alert}/review', [FraudController::class, 'reviewAlert']);

            // Statistiques
            Route::get('/stats/company/{company}', [FraudController::class, 'stats']);
        });

        // =====================================================
        // 18. RAPPORTS
        // =====================================================

        Route::prefix('reports')->group(function () {
            Route::post('/generate/company/{company}', [ReportingController::class, 'generate']);
            Route::get('/dashboard/company/{company}', [ReportingController::class, 'dashboard']);
            Route::get('/daily/company/{company}', [ReportingController::class, 'dailySummaries']);
            Route::post('/daily/company/{company}/generate', [ReportingController::class, 'generateSummaries']);
            Route::post('/cache/company/{company}/clean', [ReportingController::class, 'cleanCache']);
        });

        // =====================================================
        // 19. FRAIS
        // =====================================================

        Route::prefix('fees')->group(function () {
            Route::post('/calculate', [FeeController::class, 'calculate']);
            Route::get('/company/{company}', [FeeController::class, 'index']);
            Route::post('/company/{company}', [FeeController::class, 'store']);
            Route::put('/company/{company}/{fee}', [FeeController::class, 'update']);
            Route::delete('/company/{company}/{fee}', [FeeController::class, 'destroy']);
            Route::post('/company/{company}/{fee}/activate', [FeeController::class, 'activate']);
            Route::post('/company/{company}/{fee}/deactivate', [FeeController::class, 'deactivate']);
            Route::get('/default', [FeeController::class, 'defaultRules']);
        });

        // =====================================================
        // 20. AUDIT
        // =====================================================

        Route::prefix('audit')->group(function () {
            Route::get('/company/{company}', [AuditController::class, 'index']);
            Route::get('/company/{company}/{log}', [AuditController::class, 'show']);
            Route::get('/company/{company}/critical', [AuditController::class, 'critical']);
            Route::get('/company/{company}/stats', [AuditController::class, 'stats']);
            Route::get('/company/{company}/period', [AuditController::class, 'byPeriod']);
            Route::post('/company/{company}/export', [AuditController::class, 'export']);
        });

        // =====================================================
        // 21. TABLEAU DE BORD ADMINISTRATEUR
        // =====================================================

        Route::prefix('admin')->group(function () {
            Route::get('/dashboard', [AdminDashboardController::class, 'index']);
            Route::get('/dashboard/metrics', [AdminDashboardController::class, 'metrics']);
            Route::get('/dashboard/charts', [AdminDashboardController::class, 'charts']);
            Route::get('/dashboard/activity', [AdminDashboardController::class, 'activity']);
            Route::get('/dashboard/performance', [AdminDashboardController::class, 'performance']);
            Route::get('/dashboard/system', [AdminDashboardController::class, 'systemStatus']);
            Route::get('/dashboard/alerts', [AdminDashboardController::class, 'alerts']);
            Route::get('/dashboard/top-companies', [AdminDashboardController::class, 'topCompanies']);
        });

        // =====================================================
        // 22. PORTAIL DÉVELOPPEUR
        // =====================================================

        Route::prefix('developer')->group(function () {
            // Applications
            Route::get('/apps/company/{company}', [DeveloperController::class, 'indexApps']);
            Route::post('/apps/company/{company}', [DeveloperController::class, 'storeApp']);
            Route::put('/apps/company/{company}/{app}', [DeveloperController::class, 'updateApp']);
            Route::delete('/apps/company/{company}/{app}', [DeveloperController::class, 'destroyApp']);
            Route::post('/apps/company/{company}/{app}/activate', [DeveloperController::class, 'activateApp']);
            Route::post('/apps/company/{company}/{app}/deactivate', [DeveloperController::class, 'deactivateApp']);

            // Documentation & SDK
            Route::get('/docs', [DeveloperController::class, 'docs']);
            Route::get('/sdks', [DeveloperController::class, 'sdks']);

            // Statistiques
            Route::get('/stats/company/{company}', [DeveloperController::class, 'stats']);
        });
    });
});