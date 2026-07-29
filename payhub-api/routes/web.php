<?php

use App\Application\Http\Controllers\AdminDashboardController;
use App\Application\Http\Controllers\ApiKeyController;
use App\Application\Http\Controllers\AuditController;
use App\Application\Http\Controllers\AuthController;
use App\Application\Http\Controllers\CompanyController;
use App\Application\Http\Controllers\CompanyProviderController;
use App\Application\Http\Controllers\CompanySettingController;
use App\Application\Http\Controllers\CustomerController;
use App\Application\Http\Controllers\LedgerController;
use App\Application\Http\Controllers\CheckoutSessionController;
use App\Application\Http\Controllers\DeveloperAppController;
use App\Application\Http\Controllers\FraudController;
use App\Application\Http\Controllers\NotificationController;
use App\Application\Http\Controllers\PaymentController;
use App\Application\Http\Controllers\PaymentIntentController;
use App\Application\Http\Controllers\PayoutController;
use App\Application\Http\Controllers\ProviderController;
use App\Application\Http\Controllers\RefundController;
use App\Application\Http\Controllers\ReportingController;
use App\Application\Http\Controllers\RolePermissionController;
use App\Application\Http\Controllers\WebhookController;
use App\Application\Http\Controllers\SessionController;
use App\Application\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [SessionController::class, 'login']);
Route::middleware('auth:sanctum')->post('/logout', [SessionController::class, 'logout']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/roles', [RolePermissionController::class, 'createRole']);
    Route::post('/permissions', [RolePermissionController::class, 'createPermission']);
    Route::post('/roles/permissions', [RolePermissionController::class, 'assignPermission']);

    Route::post('/companies', [CompanyController::class, 'store']);
    Route::get('/companies/{id}', [CompanyController::class, 'show']);
    Route::post('/companies/{companyId}/settings', [CompanySettingController::class, 'store']);
    Route::get('/companies/{companyId}/providers', [CompanyProviderController::class, 'index']);
    Route::post('/companies/{companyId}/providers', [CompanyProviderController::class, 'store']);
    Route::get('/companies/{companyId}/customers', [CustomerController::class, 'index']);
    Route::post('/companies/{companyId}/customers', [CustomerController::class, 'store']);
    Route::get('/companies/{companyId}/wallet', [WalletController::class, 'show']);
    Route::post('/companies/{companyId}/wallet', [WalletController::class, 'store']);
    Route::get('/companies/{companyId}/ledger', [LedgerController::class, 'index']);
    Route::post('/companies/{companyId}/ledger', [LedgerController::class, 'store']);

    Route::post('/api-keys', [ApiKeyController::class, 'store']);

    Route::get('/providers', [ProviderController::class, 'index']);
    Route::post('/providers', [ProviderController::class, 'store']);
    Route::post('/payments', [PaymentController::class, 'store']);
    Route::get('/payments/{id}', [PaymentController::class, 'show']);
    Route::get('/companies/{companyId}/checkout-sessions', [CheckoutSessionController::class, 'show']);
    Route::post('/companies/{companyId}/checkout-sessions', [CheckoutSessionController::class, 'store']);
    Route::get('/companies/{companyId}/payment-intents', [PaymentIntentController::class, 'index']);
    Route::post('/companies/{companyId}/payment-intents', [PaymentIntentController::class, 'store']);
    Route::get('/payments/{paymentId}/refunds', [RefundController::class, 'index']);
    Route::post('/payments/{paymentId}/refunds', [RefundController::class, 'store']);
    Route::get('/companies/{companyId}/payouts', [PayoutController::class, 'index']);
    Route::post('/companies/{companyId}/payouts', [PayoutController::class, 'store']);
    Route::get('/companies/{companyId}/webhooks', [WebhookController::class, 'index']);
    Route::post('/companies/{companyId}/webhooks', [WebhookController::class, 'store']);
    Route::get('/companies/{companyId}/notifications', [NotificationController::class, 'index']);
    Route::post('/companies/{companyId}/notifications', [NotificationController::class, 'store']);
    Route::get('/companies/{companyId}/reporting', [ReportingController::class, 'show']);
    Route::get('/companies/{companyId}/audit-logs', [AuditController::class, 'index']);
    Route::post('/companies/{companyId}/audit-logs', [AuditController::class, 'store']);
    Route::get('/companies/{companyId}/fraud-checks', [FraudController::class, 'index']);
    Route::post('/companies/{companyId}/fraud-checks', [FraudController::class, 'store']);
    Route::get('/companies/{companyId}/developer-apps', [DeveloperAppController::class, 'index']);
    Route::post('/companies/{companyId}/developer-apps', [DeveloperAppController::class, 'store']);
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index']);
});
