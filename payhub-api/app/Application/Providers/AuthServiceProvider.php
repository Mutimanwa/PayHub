<?php

namespace App\Application\Providers;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Policies\AuditPolicy;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Policies\DeveloperPolicy;
use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Fraud\Policies\FraudPolicy;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Policies\UserPolicy;
use App\Domain\Identity\Services\ApiKeyService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Policies\CompanyPolicy;
use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Policies\NotificationPolicy;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Policies\PaymentPolicy;
use App\Domain\Payout\Models\Payout;
use App\Domain\Payout\Policies\PayoutPolicy;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Policies\ProviderPolicy;
use App\Domain\Refund\Models\Refund;
use App\Domain\Refund\Policies\RefundPolicy;
use App\Domain\Subscription\Models\Subscription;
use App\Domain\Subscription\Policies\SubscriptionPolicy;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Wallet\Policies\WalletPolicy;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Policies\WebhookPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     */
    protected $policies = [
        User::class => UserPolicy::class,
        Company::class => CompanyPolicy::class,
        Payment::class => PaymentPolicy::class,
        Provider::class => ProviderPolicy::class,
        Refund::class => RefundPolicy::class,
        Payout::class => PayoutPolicy::class,
        Subscription::class => SubscriptionPolicy::class,
        Wallet::class => WalletPolicy::class,
        MerchantWebhookEndpoint::class => WebhookPolicy::class,
        Notification::class => NotificationPolicy::class,
        FraudRule::class => FraudPolicy::class,
        AuditLog::class => AuditPolicy::class,
        DeveloperApp::class => DeveloperPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        // Guard stateless pour les serveurs marchands (clé validée par VerifyApiKeyMiddleware).
        Auth::viaRequest('api-key', function (Request $request): ?ApiKey {
            if ($request->bearerToken()) {
                return null;
            }

            $cached = $request->attributes->get('payhub_api_key');
            if ($cached instanceof ApiKey) {
                return $cached;
            }

            $publicKey = $request->header('X-PUBLIC-KEY');
            $secretKey = $request->header('X-SECRET-KEY');

            if (! $publicKey || ! $secretKey) {
                return null;
            }

            return app(ApiKeyService::class)
                ->validateApiKey($publicKey, $secretKey, $request->ip());
        });

        // Définir un Gate pour vérifier si l'utilisateur a une permission
        Gate::before(function ($user, $ability) {
            // Super Admin a tous les droits
            if ($user->role?->name === 'super_admin') {
                return true;
            }

            // Admin a tous les droits sauf certaines actions critiques
            if ($user->role?->name === 'admin') {
                if (in_array($ability, ['delete', 'forceDelete', 'restore'])) {
                    return null; // Laisser la policy décider
                }

                return true;
            }

            return null;
        });

        // Définir un Gate pour vérifier les permissions par nom
        Gate::define('permission', function (User $user, string $permission) {
            return $user->hasPermission($permission);
        });

        // Définir un Gate pour vérifier l'appartenance à une entreprise
        Gate::define('belongs-to-company', function (User $user, $model) {
            if (! $model || ! method_exists($model, 'getCompanyId')) {
                return false;
            }

            return $user->company_id === $model->getCompanyId();
        });
    }
}
