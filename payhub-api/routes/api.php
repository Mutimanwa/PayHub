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
use App\Application\Http\Controllers\Api\V1\UserController;
use App\Application\Http\Controllers\Api\V1\WalletController;
use App\Application\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes V1
|--------------------------------------------------------------------------
|
| Toutes les routes sont versionnées en /api/v1
| L'authentification se fait via Sanctum (Bearer Token) ou Clés API
|
*/

// Les identifiants de ressources sont numériques (évite les collisions avec /stats, /top…).
foreach ([
    'company', 'payment', 'refund', 'payout', 'subscription', 'invoice',
    'customer', 'endpoint', 'delivery', 'notification', 'template', 'rule',
    'alert', 'fee', 'log', 'app', 'entry', 'user', 'id',
] as $numericParameter) {
    Route::pattern($numericParameter, '[0-9]+');
}

Route::prefix('v1')->middleware(['verify.api.key', 'throttle:api'])->group(function () {

    // =====================================================
    // ROUTES PUBLIQUES (Sans authentification)
    // =====================================================

    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])
            ->name('auth.register')
            ->middleware('throttle:5,1'); // 5 tentatives par minute

        Route::post('/login', [SessionController::class, 'login'])
            ->name('auth.login')
            ->middleware('throttle:10,1'); // 10 tentatives par minute

        Route::post('/refresh', [SessionController::class, 'refresh'])
            ->name('auth.refresh')
            ->middleware('throttle:10,1');

        Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])
            ->name('auth.password.forgot')
            ->middleware('throttle:3,60'); // 3 tentatives par heure

        Route::post('/password/reset', [AuthController::class, 'resetPassword'])
            ->name('auth.password.reset')
            ->middleware('throttle:5,60');
    });

    // Webhooks fournisseurs (publics, signature obligatoire + anti-rejeu)
    Route::post('/webhooks/provider/{provider}', [WebhookController::class, 'handleProviderWebhook'])
        ->name('webhooks.provider')
        ->middleware(['throttle:webhooks', 'verify.webhook']);

    // Checkout hébergé public : accès par capability URL (token non devinable), throttlé par IP+token.
    Route::prefix('checkout')->middleware('throttle:checkout-public')->group(function () {
        Route::get('/{token}', [CheckoutController::class, 'show'])->name('checkout.public.show');
        Route::post('/{token}/process', [CheckoutController::class, 'process'])->name('checkout.public.process');
        Route::post('/{token}/cancel', [CheckoutController::class, 'cancel'])->name('checkout.public.cancel');
    });

    // Documentation publique
    Route::get('/docs', [DeveloperController::class, 'docs'])
        ->name('developer.docs');

    Route::get('/sdks', [DeveloperController::class, 'sdks'])
        ->name('developer.sdks');

    // =====================================================
    // ROUTES PROTÉGÉES (Authentification requise)
    // =====================================================

    // Gestion de session : réservée aux utilisateurs Sanctum (jamais aux clés API).
    // Les routes /auth/2fa/* sont désactivées en M1 tant que la vérification TOTP est un stub.
    Route::prefix('auth')->middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [SessionController::class, 'logout'])
            ->name('auth.logout');

        Route::get('/me', [SessionController::class, 'me'])
            ->name('auth.me');

        Route::post('/password/change', [AuthController::class, 'changePassword'])
            ->name('auth.password.change');
    });

    Route::middleware(['auth:sanctum,api-key', 'tenant'])->group(function () {

        // =====================================================
        // 2. RÔLES & PERMISSIONS
        // =====================================================

        Route::prefix('roles-permissions')->group(function () {
            // Rôles
            Route::get('/roles', [RolePermissionController::class, 'indexRoles'])
                ->name('roles.index')
                ->middleware('permission:view_roles');

            Route::post('/roles', [RolePermissionController::class, 'createRole'])
                ->name('roles.create')
                ->middleware(['platform', 'permission:create_role']);

            Route::get('/roles/{id}', [RolePermissionController::class, 'showRole'])
                ->name('roles.show')
                ->middleware('permission:view_roles');

            Route::put('/roles/{id}', [RolePermissionController::class, 'updateRole'])
                ->name('roles.update')
                ->middleware(['platform', 'permission:update_role']);

            Route::delete('/roles/{id}', [RolePermissionController::class, 'deleteRole'])
                ->name('roles.delete')
                ->middleware(['platform', 'permission:delete_role']);

            // Permissions
            Route::get('/permissions', [RolePermissionController::class, 'indexPermissions'])
                ->name('permissions.index')
                ->middleware('permission:view_roles');

            Route::post('/permissions', [RolePermissionController::class, 'createPermission'])
                ->name('permissions.create')
                ->middleware(['platform', 'permission:assign_permissions']);

            Route::get('/permissions/{id}', [RolePermissionController::class, 'showPermission'])
                ->name('permissions.show')
                ->middleware('permission:view_roles');

            Route::delete('/permissions/{id}', [RolePermissionController::class, 'deletePermission'])
                ->name('permissions.delete')
                ->middleware(['platform', 'permission:assign_permissions']);

            // Assignations
            Route::post('/assign', [RolePermissionController::class, 'assignPermission'])
                ->name('permissions.assign')
                ->middleware(['platform', 'permission:assign_permissions']);

            Route::post('/revoke', [RolePermissionController::class, 'revokePermission'])
                ->name('permissions.revoke')
                ->middleware(['platform', 'permission:assign_permissions']);

            Route::post('/roles/{id}/sync', [RolePermissionController::class, 'syncPermissions'])
                ->name('permissions.sync')
                ->middleware(['platform', 'permission:assign_permissions']);
        });

        // =====================================================
        // 3. ENTREPRISES (Merchant)
        // =====================================================

        Route::prefix('companies')->group(function () {
            Route::get('/', [CompanyController::class, 'index'])
                ->name('companies.index');

            Route::post('/', [CompanyController::class, 'store'])
                ->name('companies.store')
                ->middleware('permission:create_company');

            Route::get('/{company}', [CompanyController::class, 'show'])
                ->name('companies.show')
                ->middleware('permission:view_companies');

            Route::put('/{company}', [CompanyController::class, 'update'])
                ->name('companies.update')
                ->middleware('permission:update_company');

            Route::delete('/{company}', [CompanyController::class, 'destroy'])
                ->name('companies.destroy')
                ->middleware('permission:delete_company');

            Route::post('/{company}/restore', [CompanyController::class, 'restore'])
                ->name('companies.restore')
                ->middleware('permission:delete_company');

            Route::post('/{company}/activate', [CompanyController::class, 'activate'])
                ->name('companies.activate')
                ->middleware('permission:update_company');

            Route::post('/{company}/suspend', [CompanyController::class, 'suspend'])
                ->name('companies.suspend')
                ->middleware('permission:suspend_company');

            Route::post('/{company}/reactivate', [CompanyController::class, 'reactivate'])
                ->name('companies.reactivate')
                ->middleware('permission:update_company');

            Route::get('/{company}/stats', [CompanyController::class, 'stats'])
                ->name('companies.stats')
                ->middleware('permission:view_companies');

            // Paramètres d'entreprise
            Route::get('/{company}/settings', [CompanySettingController::class, 'show'])
                ->name('companies.settings.show')
                ->middleware('permission:update_company');

            Route::put('/{company}/settings', [CompanySettingController::class, 'update'])
                ->name('companies.settings.update')
                ->middleware('permission:update_company');

            Route::post('/{company}/invitations', [CompanyController::class, 'invite'])
                ->name('companies.invitations.store')
                ->middleware('permission:create_user');

            Route::post('/{company}/settings/notifications', [CompanySettingController::class, 'toggleNotifications'])
                ->name('companies.settings.notifications')
                ->middleware('permission:update_company');
        });

        // =====================================================
        // 4. UTILISATEURS
        // =====================================================

        Route::prefix('users')->group(function () {
            Route::get('/', [UserController::class, 'index'])
                ->name('users.index')
                ->middleware('permission:view_users');

            Route::post('/', [UserController::class, 'store'])
                ->name('users.store')
                ->middleware('permission:create_user');

            Route::get('/{user}', [UserController::class, 'show'])
                ->name('users.show')
                ->middleware('permission:view_users');

            Route::put('/{user}', [UserController::class, 'update'])
                ->name('users.update')
                ->middleware('permission:update_user');

            Route::delete('/{user}', [UserController::class, 'destroy'])
                ->name('users.destroy')
                ->middleware('permission:delete_user');

            Route::post('/{user}/block', [UserController::class, 'block'])
                ->name('users.block')
                ->middleware('permission:update_user');

            Route::post('/{user}/unblock', [UserController::class, 'unblock'])
                ->name('users.unblock')
                ->middleware('permission:update_user');
        });

        // =====================================================
        // 5. CLIÉS API
        // =====================================================

        Route::prefix('api-keys')->group(function () {
            Route::get('/company/{company}', [ApiKeyController::class, 'index'])
                ->name('api-keys.index')
                ->middleware('permission:view_api_keys');

            Route::post('/', [ApiKeyController::class, 'store'])
                ->name('api-keys.store')
                ->middleware('permission:create_api_key');

            Route::delete('/{id}', [ApiKeyController::class, 'destroy'])
                ->name('api-keys.destroy')
                ->middleware('permission:revoke_api_key');

            Route::post('/{id}/rotate', [ApiKeyController::class, 'rotate'])
                ->name('api-keys.rotate')
                ->middleware('permission:rotate_api_key');
        });

        // =====================================================
        // 6. FOURNISSEURS (Providers)
        // =====================================================

        Route::prefix('providers')->group(function () {
            Route::get('/', [ProviderController::class, 'index'])
                ->name('providers.index')
                ->middleware('permission:view_providers');

            Route::post('/', [ProviderController::class, 'store'])
                ->name('providers.store')
                ->middleware('permission:create_provider');

            Route::get('/available/company/{company}', [ProviderController::class, 'availableForCompany'])
                ->name('providers.available')
                ->middleware('permission:view_providers');

            Route::get('/{provider}', [ProviderController::class, 'show'])
                ->name('providers.show')
                ->whereNumber('provider')
                ->middleware('permission:view_providers');

            Route::put('/{provider}', [ProviderController::class, 'update'])
                ->name('providers.update')
                ->whereNumber('provider')
                ->middleware('permission:update_provider');

            Route::delete('/{provider}', [ProviderController::class, 'destroy'])
                ->name('providers.destroy')
                ->whereNumber('provider')
                ->middleware('permission:delete_provider');

            Route::post('/{provider}/activate', [ProviderController::class, 'activate'])
                ->name('providers.activate')
                ->whereNumber('provider')
                ->middleware('permission:update_provider');

            Route::post('/{provider}/deactivate', [ProviderController::class, 'deactivate'])
                ->name('providers.deactivate')
                ->whereNumber('provider')
                ->middleware('permission:update_provider');

            Route::get('/{provider}/stats', [ProviderController::class, 'stats'])
                ->name('providers.stats')
                ->whereNumber('provider')
                ->middleware('permission:view_providers');
        });

        // Configuration fournisseurs par entreprise
        Route::prefix('company/{company}/providers')->group(function () {
            Route::get('/', [CompanyProviderController::class, 'index'])
                ->name('company-providers.index')
                ->middleware('permission:view_providers');

            Route::post('/', [CompanyProviderController::class, 'store'])
                ->name('company-providers.store')
                ->middleware('permission:configure_provider');

            Route::get('/{provider}', [CompanyProviderController::class, 'show'])
                ->name('company-providers.show')
                ->whereNumber('provider')
                ->middleware('permission:view_providers');

            Route::put('/{provider}', [CompanyProviderController::class, 'update'])
                ->name('company-providers.update')
                ->whereNumber('provider')
                ->middleware('permission:configure_provider');

            Route::delete('/{provider}', [CompanyProviderController::class, 'destroy'])
                ->name('company-providers.destroy')
                ->whereNumber('provider')
                ->middleware('permission:configure_provider');

            Route::post('/default', [CompanyProviderController::class, 'setDefault'])
                ->name('company-providers.default')
                ->middleware('permission:configure_provider');

            Route::post('/{provider}/health', [CompanyProviderController::class, 'checkHealth'])
                ->name('company-providers.health')
                ->whereNumber('provider')
                ->middleware('permission:view_providers');
        });

        // =====================================================
        // 7. PAIEMENTS
        // =====================================================

        Route::prefix('payments')->group(function () {
            Route::get('/', [PaymentController::class, 'index'])
                ->name('payments.index')
                ->middleware('permission:view_payments');

            Route::post('/', [PaymentController::class, 'store'])
                ->name('payments.store')
                ->middleware('permission:create_payment');

            Route::get('/stats', [PaymentController::class, 'stats'])
                ->name('payments.stats')
                ->middleware('permission:view_payments');

            Route::get('/{payment}', [PaymentController::class, 'show'])
                ->name('payments.show')
                ->middleware('permission:view_payments');

            Route::get('/{payment}/status', [PaymentController::class, 'status'])
                ->name('payments.status')
                ->middleware('permission:view_payments');

            Route::post('/{payment}/cancel', [PaymentController::class, 'cancel'])
                ->name('payments.cancel')
                ->middleware('permission:cancel_payment');

            Route::post('/{payment}/process', [PaymentController::class, 'process'])
                ->name('payments.process')
                ->middleware('permission:create_payment');
        });

        // =====================================================
        // 8. INTENTIONS DE PAIEMENT
        // =====================================================

        Route::prefix('payment-intents')->group(function () {
            Route::get('/company/{company}', [PaymentIntentController::class, 'index'])
                ->name('payment-intents.index')
                ->middleware('permission:view_payments');

            Route::post('/', [PaymentIntentController::class, 'store'])
                ->name('payment-intents.store')
                ->middleware('permission:create_payment');

            Route::get('/stats/company/{company}', [PaymentIntentController::class, 'stats'])
                ->name('payment-intents.stats')
                ->middleware('permission:view_payments');

            Route::get('/{uuid}', [PaymentIntentController::class, 'show'])
                ->name('payment-intents.show')
                ->middleware('permission:view_payments');

            Route::post('/{uuid}/confirm', [PaymentIntentController::class, 'confirm'])
                ->name('payment-intents.confirm')
                ->middleware('permission:create_payment');

            Route::post('/{uuid}/cancel', [PaymentIntentController::class, 'cancel'])
                ->name('payment-intents.cancel')
                ->middleware('permission:cancel_payment');
        });

        // =====================================================
        // 9. SESSIONS DE CHECKOUT
        // =====================================================

        Route::prefix('checkout')->group(function () {
            Route::get('/company/{company}', [CheckoutController::class, 'index'])
                ->name('checkout.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [CheckoutController::class, 'store'])
                ->name('checkout.store')
                ->middleware('permission:create_payment');

            Route::get('/{token}', [CheckoutController::class, 'show'])
                ->name('checkout.show');

            Route::post('/{token}/process', [CheckoutController::class, 'process'])
                ->name('checkout.process');

            Route::post('/{token}/cancel', [CheckoutController::class, 'cancel'])
                ->name('checkout.cancel');

            Route::get('/stats/company/{company}', [CheckoutController::class, 'stats'])
                ->name('checkout.stats')
                ->middleware('permission:view_payments');
        });

        // =====================================================
        // 10. REMBOURSEMENTS
        // =====================================================

        Route::prefix('refunds')->group(function () {
            // Remboursements d'un paiement
            Route::get('/payment/{payment}', [RefundController::class, 'index'])
                ->name('refunds.index')
                ->middleware('permission:view_payments');

            Route::post('/payment/{payment}', [RefundController::class, 'store'])
                ->name('refunds.store')
                ->middleware('permission:refund_payment');

            Route::get('/payment/{payment}/{refund}', [RefundController::class, 'show'])
                ->name('refunds.show')
                ->middleware('permission:view_payments');

            Route::post('/payment/{payment}/{refund}/process', [RefundController::class, 'process'])
                ->name('refunds.process')
                ->middleware('permission:refund_payment');

            Route::post('/payment/{payment}/{refund}/cancel', [RefundController::class, 'cancel'])
                ->name('refunds.cancel')
                ->middleware('permission:refund_payment');

            // Remboursements d'une entreprise
            Route::get('/company/{company}', [RefundController::class, 'companyRefunds'])
                ->name('refunds.company')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/stats', [RefundController::class, 'stats'])
                ->name('refunds.stats')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/monthly', [RefundController::class, 'monthlyStats'])
                ->name('refunds.monthly')
                ->middleware('permission:view_payments');
        });

        // =====================================================
        // 11. RETRAITS (Payouts)
        // =====================================================

        Route::prefix('payouts')->group(function () {
            Route::get('/company/{company}', [PayoutController::class, 'index'])
                ->name('payouts.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [PayoutController::class, 'store'])
                ->name('payouts.store')
                ->middleware('permission:create_payment');

            Route::get('/company/{company}/{payout}', [PayoutController::class, 'show'])
                ->name('payouts.show')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}/{payout}/process', [PayoutController::class, 'process'])
                ->name('payouts.process')
                ->middleware('permission:create_payment');

            Route::post('/company/{company}/{payout}/cancel', [PayoutController::class, 'cancel'])
                ->name('payouts.cancel')
                ->middleware('permission:cancel_payment');

            Route::get('/company/{company}/stats', [PayoutController::class, 'stats'])
                ->name('payouts.stats')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/monthly', [PayoutController::class, 'monthlyStats'])
                ->name('payouts.monthly')
                ->middleware('permission:view_payments');
        });

        // =====================================================
        // 12. WALLET & LEDGER
        // =====================================================

        Route::prefix('wallet')->group(function () {
            Route::get('/company/{company}', [WalletController::class, 'index'])
                ->name('wallet.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [WalletController::class, 'store'])
                ->name('wallet.store')
                ->middleware('permission:create_payment');

            Route::get('/company/{company}/stats', [WalletController::class, 'stats'])
                ->name('wallet.stats')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/{currency}', [WalletController::class, 'show'])
                ->name('wallet.show')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/{currency}/transactions', [WalletController::class, 'transactions'])
                ->name('wallet.transactions')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}/{currency}/freeze', [WalletController::class, 'freeze'])
                ->name('wallet.freeze')
                ->middleware('permission:create_payment');

            Route::post('/company/{company}/{currency}/unfreeze', [WalletController::class, 'unfreeze'])
                ->name('wallet.unfreeze')
                ->middleware('permission:create_payment');
        });

        Route::prefix('ledger')->group(function () {
            Route::get('/company/{company}', [LedgerController::class, 'index'])
                ->name('ledger.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [LedgerController::class, 'store'])
                ->name('ledger.store')
                ->middleware('permission:create_payment');

            Route::get('/company/{company}/{entry}', [LedgerController::class, 'show'])
                ->name('ledger.show')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}/{entry}/post', [LedgerController::class, 'post'])
                ->name('ledger.post')
                ->middleware('permission:create_payment');

            Route::post('/company/{company}/{entry}/void', [LedgerController::class, 'void'])
                ->name('ledger.void')
                ->middleware('permission:create_payment');

            Route::get('/company/{company}/balance', [LedgerController::class, 'balance'])
                ->name('ledger.balance')
                ->middleware('permission:view_payments');
        });

        // =====================================================
        // 13. CLIENTS
        // =====================================================

        Route::prefix('customers')->group(function () {
            Route::get('/company/{company}', [CustomerController::class, 'index'])
                ->name('customers.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [CustomerController::class, 'store'])
                ->name('customers.store')
                ->middleware('permission:create_payment');

            Route::get('/company/{company}/stats', [CustomerController::class, 'stats'])
                ->name('customers.stats')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/top', [CustomerController::class, 'top'])
                ->name('customers.top')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/{customer}', [CustomerController::class, 'show'])
                ->name('customers.show')
                ->middleware('permission:view_payments');

            Route::put('/company/{company}/{customer}', [CustomerController::class, 'update'])
                ->name('customers.update')
                ->middleware('permission:create_payment');

            Route::post('/company/{company}/{customer}/activate', [CustomerController::class, 'activate'])
                ->name('customers.activate')
                ->middleware('permission:create_payment');

            Route::post('/company/{company}/{customer}/deactivate', [CustomerController::class, 'deactivate'])
                ->name('customers.deactivate')
                ->middleware('permission:create_payment');

            Route::post('/company/{company}/{customer}/block', [CustomerController::class, 'block'])
                ->name('customers.block')
                ->middleware('permission:create_payment');
        });

        // =====================================================
        // 14. ABONNEMENTS
        // =====================================================

        Route::prefix('subscriptions')->group(function () {
            Route::get('/company/{company}', [SubscriptionController::class, 'index'])
                ->name('subscriptions.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [SubscriptionController::class, 'store'])
                ->name('subscriptions.store')
                ->middleware('permission:create_payment');

            Route::get('/company/{company}/stats', [SubscriptionController::class, 'stats'])
                ->name('subscriptions.stats')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/{subscription}', [SubscriptionController::class, 'show'])
                ->name('subscriptions.show')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}/{subscription}/cancel', [SubscriptionController::class, 'cancel'])
                ->name('subscriptions.cancel')
                ->middleware('permission:cancel_payment');

            // Factures
            Route::get('/company/{company}/{subscription}/invoices', [SubscriptionController::class, 'invoices'])
                ->name('subscriptions.invoices')
                ->middleware('permission:view_payments');

            Route::get('/company/{company}/{subscription}/invoices/{invoice}', [SubscriptionController::class, 'showInvoice'])
                ->name('subscriptions.invoice')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}/{subscription}/invoices/{invoice}/pay', [SubscriptionController::class, 'payInvoice'])
                ->name('subscriptions.pay')
                ->middleware('permission:create_payment');
        });

        // =====================================================
        // 15. WEBHOOKS
        // =====================================================

        Route::prefix('webhooks')->group(function () {
            // Endpoints
            Route::get('/endpoints/company/{company}', [WebhookController::class, 'indexEndpoints'])
                ->name('webhooks.endpoints.index')
                ->middleware('permission:view_webhooks');

            Route::post('/endpoints/company/{company}', [WebhookController::class, 'storeEndpoint'])
                ->name('webhooks.endpoints.store')
                ->middleware('permission:create_webhook');

            Route::put('/endpoints/company/{company}/{endpoint}', [WebhookController::class, 'updateEndpoint'])
                ->name('webhooks.endpoints.update')
                ->middleware('permission:update_webhook');

            Route::delete('/endpoints/company/{company}/{endpoint}', [WebhookController::class, 'destroyEndpoint'])
                ->name('webhooks.endpoints.destroy')
                ->middleware('permission:delete_webhook');

            Route::post('/endpoints/company/{company}/{endpoint}/activate', [WebhookController::class, 'activateEndpoint'])
                ->name('webhooks.endpoints.activate')
                ->middleware('permission:update_webhook');

            Route::post('/endpoints/company/{company}/{endpoint}/deactivate', [WebhookController::class, 'deactivateEndpoint'])
                ->name('webhooks.endpoints.deactivate')
                ->middleware('permission:update_webhook');

            // Livraisons
            Route::get('/deliveries/company/{company}', [WebhookController::class, 'indexDeliveries'])
                ->name('webhooks.deliveries.index')
                ->middleware('permission:view_webhooks');

            Route::post('/deliveries/{delivery}/retry', [WebhookController::class, 'retryDeliveryById'])
                ->where('delivery', '[A-Za-z0-9\-]+')
                ->name('webhooks.deliveries.retry.by_id')
                ->middleware('permission:retry_webhook');

            Route::post('/deliveries/company/{company}/{delivery}/retry', [WebhookController::class, 'retryDelivery'])
                ->name('webhooks.deliveries.retry')
                ->middleware('permission:retry_webhook');
        });

        // =====================================================
        // 16. NOTIFICATIONS
        // =====================================================

        Route::prefix('notifications')->group(function () {
            Route::get('/company/{company}', [NotificationController::class, 'index'])
                ->name('notifications.index')
                ->middleware('permission:view_notifications');

            Route::post('/company/{company}', [NotificationController::class, 'store'])
                ->name('notifications.store')
                ->middleware('permission:send_notifications');

            Route::get('/company/{company}/{notification}', [NotificationController::class, 'show'])
                ->name('notifications.show')
                ->middleware('permission:view_notifications');

            Route::post('/company/{company}/{notification}/retry', [NotificationController::class, 'retry'])
                ->name('notifications.retry')
                ->middleware('permission:send_notifications');

            // Templates
            Route::get('/templates/company/{company}', [NotificationController::class, 'indexTemplates'])
                ->name('notifications.templates.index')
                ->middleware('permission:view_notifications');

            Route::post('/templates/company/{company}', [NotificationController::class, 'storeTemplate'])
                ->name('notifications.templates.store')
                ->middleware('permission:send_notifications');

            Route::put('/templates/company/{company}/{template}', [NotificationController::class, 'updateTemplate'])
                ->name('notifications.templates.update')
                ->middleware('permission:send_notifications');

            Route::delete('/templates/company/{company}/{template}', [NotificationController::class, 'destroyTemplate'])
                ->name('notifications.templates.destroy')
                ->middleware('permission:send_notifications');
        });

        // =====================================================
        // 17. FRAUDE
        // =====================================================

        Route::prefix('fraud')->group(function () {
            // Règles
            Route::get('/rules/company/{company}', [FraudController::class, 'indexRules'])
                ->name('fraud.rules.index')
                ->middleware('permission:view_payments');

            Route::post('/rules/company/{company}', [FraudController::class, 'storeRule'])
                ->name('fraud.rules.store')
                ->middleware('permission:configure_provider');

            Route::put('/rules/company/{company}/{rule}', [FraudController::class, 'updateRule'])
                ->name('fraud.rules.update')
                ->middleware('permission:configure_provider');

            Route::delete('/rules/company/{company}/{rule}', [FraudController::class, 'destroyRule'])
                ->name('fraud.rules.destroy')
                ->middleware('permission:configure_provider');

            Route::post('/rules/company/{company}/{rule}/activate', [FraudController::class, 'activateRule'])
                ->name('fraud.rules.activate')
                ->middleware('permission:configure_provider');

            Route::post('/rules/company/{company}/{rule}/deactivate', [FraudController::class, 'deactivateRule'])
                ->name('fraud.rules.deactivate')
                ->middleware('permission:configure_provider');

            // Alertes
            Route::get('/alerts/company/{company}', [FraudController::class, 'indexAlerts'])
                ->name('fraud.alerts.index')
                ->middleware('permission:view_payments');

            Route::get('/alerts/company/{company}/{alert}', [FraudController::class, 'showAlert'])
                ->name('fraud.alerts.show')
                ->middleware('permission:view_payments');

            Route::post('/alerts/company/{company}/{alert}/review', [FraudController::class, 'reviewAlert'])
                ->name('fraud.alerts.review')
                ->middleware('permission:view_payments');

            // Statistiques
            Route::get('/stats/company/{company}', [FraudController::class, 'stats'])
                ->name('fraud.stats')
                ->middleware('permission:view_payments');
        });

        // =====================================================
        // 18. RAPPORTS
        // =====================================================

        Route::prefix('reports')->group(function () {
            Route::post('/generate/company/{company}', [ReportingController::class, 'generate'])
                ->name('reports.generate')
                ->middleware('permission:view_reports');

            Route::get('/dashboard/company/{company}', [ReportingController::class, 'dashboard'])
                ->name('reports.dashboard')
                ->middleware('permission:view_reports');

            Route::get('/daily/company/{company}', [ReportingController::class, 'dailySummaries'])
                ->name('reports.daily')
                ->middleware('permission:view_reports');

            Route::post('/daily/company/{company}/generate', [ReportingController::class, 'generateSummaries'])
                ->name('reports.daily.generate')
                ->middleware('permission:view_reports');

            Route::post('/cache/company/{company}/clean', [ReportingController::class, 'cleanCache'])
                ->name('reports.cache.clean')
                ->middleware('permission:view_reports');
        });

        // =====================================================
        // 19. FRAIS
        // =====================================================

        Route::prefix('fees')->group(function () {
            Route::post('/calculate', [FeeController::class, 'calculate'])
                ->name('fees.calculate');

            Route::get('/company/{company}', [FeeController::class, 'index'])
                ->name('fees.index')
                ->middleware('permission:view_payments');

            Route::post('/company/{company}', [FeeController::class, 'store'])
                ->name('fees.store')
                ->middleware('permission:configure_provider');

            Route::put('/company/{company}/{fee}', [FeeController::class, 'update'])
                ->name('fees.update')
                ->middleware('permission:configure_provider');

            Route::delete('/company/{company}/{fee}', [FeeController::class, 'destroy'])
                ->name('fees.destroy')
                ->middleware('permission:configure_provider');

            Route::post('/company/{company}/{fee}/activate', [FeeController::class, 'activate'])
                ->name('fees.activate')
                ->middleware('permission:configure_provider');

            Route::post('/company/{company}/{fee}/deactivate', [FeeController::class, 'deactivate'])
                ->name('fees.deactivate')
                ->middleware('permission:configure_provider');

            Route::get('/default', [FeeController::class, 'defaultRules'])
                ->name('fees.default');
        });

        // =====================================================
        // 20. AUDIT
        // =====================================================

        Route::prefix('audit')->group(function () {
            Route::get('/company/{company}', [AuditController::class, 'index'])
                ->name('audit.index')
                ->middleware('permission:view_audit_logs');

            Route::get('/company/{company}/critical', [AuditController::class, 'critical'])
                ->name('audit.critical')
                ->middleware('permission:view_audit_logs');

            Route::get('/company/{company}/stats', [AuditController::class, 'stats'])
                ->name('audit.stats')
                ->middleware('permission:view_audit_logs');

            Route::get('/company/{company}/period', [AuditController::class, 'byPeriod'])
                ->name('audit.period')
                ->middleware('permission:view_audit_logs');

            Route::get('/company/{company}/{log}', [AuditController::class, 'show'])
                ->name('audit.show')
                ->middleware('permission:view_audit_logs');

            Route::post('/company/{company}/export', [AuditController::class, 'export'])
                ->name('audit.export')
                ->middleware('permission:export_audit_logs');
        });

        // =====================================================
        // 21. TABLEAU DE BORD ADMINISTRATEUR
        // =====================================================

        Route::prefix('admin')->middleware('platform')->group(function () {
            Route::get('/dashboard', [AdminDashboardController::class, 'index'])
                ->name('admin.dashboard')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/metrics', [AdminDashboardController::class, 'metrics'])
                ->name('admin.metrics')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/charts', [AdminDashboardController::class, 'charts'])
                ->name('admin.charts')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/activity', [AdminDashboardController::class, 'activity'])
                ->name('admin.activity')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/performance', [AdminDashboardController::class, 'performance'])
                ->name('admin.performance')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/system', [AdminDashboardController::class, 'systemStatus'])
                ->name('admin.system')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/alerts', [AdminDashboardController::class, 'alerts'])
                ->name('admin.alerts')
                ->middleware('permission:view_dashboard');

            Route::get('/dashboard/top-companies', [AdminDashboardController::class, 'topCompanies'])
                ->name('admin.top-companies')
                ->middleware('permission:view_dashboard');
        });

        // =====================================================
        // 22. PORTAIL DÉVELOPPEUR
        // =====================================================

        Route::prefix('developer')->group(function () {
            // Applications
            Route::get('/apps/company/{company}', [DeveloperController::class, 'indexApps'])
                ->name('developer.apps.index')
                ->middleware('permission:view_api_keys');

            Route::post('/apps/company/{company}', [DeveloperController::class, 'storeApp'])
                ->name('developer.apps.store')
                ->middleware('permission:create_api_key');

            Route::put('/apps/company/{company}/{app}', [DeveloperController::class, 'updateApp'])
                ->name('developer.apps.update')
                ->middleware('permission:update_api_key');

            Route::delete('/apps/company/{company}/{app}', [DeveloperController::class, 'destroyApp'])
                ->name('developer.apps.destroy')
                ->middleware('permission:delete_api_key');

            Route::post('/apps/company/{company}/{app}/activate', [DeveloperController::class, 'activateApp'])
                ->name('developer.apps.activate')
                ->middleware('permission:update_api_key');

            Route::post('/apps/company/{company}/{app}/deactivate', [DeveloperController::class, 'deactivateApp'])
                ->name('developer.apps.deactivate')
                ->middleware('permission:update_api_key');

            // Statistiques
            Route::get('/stats/company/{company}', [DeveloperController::class, 'stats'])
                ->name('developer.stats')
                ->middleware('permission:view_api_keys');
        });
    });
});
