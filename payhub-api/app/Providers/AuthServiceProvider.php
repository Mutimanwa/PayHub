<?php

namespace App\Application\Providers;

use App\Domain\Identity\Models\Permission;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Domain\Refund\Models\Refund;
use App\Domain\Payout\Models\Payout;
use App\Domain\Subscription\Models\Subscription;
use App\Domain\Wallet\Models\Wallet;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Notification\Models\Notification;
use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Developer\Models\DeveloperApp;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     */
    protected $policies = [
        User::class => \App\Domain\Identity\Policies\UserPolicy::class,
        Company::class => \App\Domain\Merchant\Policies\CompanyPolicy::class,
        Payment::class => \App\Domain\Payment\Policies\PaymentPolicy::class,
        Provider::class => \App\Domain\Provider\Policies\ProviderPolicy::class,
        Refund::class => \App\Domain\Refund\Policies\RefundPolicy::class,
        Payout::class => \App\Domain\Payout\Policies\PayoutPolicy::class,
        Subscription::class => \App\Domain\Subscription\Policies\SubscriptionPolicy::class,
        Wallet::class => \App\Domain\Wallet\Policies\WalletPolicy::class,
        MerchantWebhookEndpoint::class => \App\Domain\Webhook\Policies\WebhookPolicy::class,
        Notification::class => \App\Domain\Notification\Policies\NotificationPolicy::class,
        FraudRule::class => \App\Domain\Fraud\Policies\FraudPolicy::class,
        AuditLog::class => \App\Domain\Audit\Policies\AuditPolicy::class,
        DeveloperApp::class => \App\Domain\Developer\Policies\DeveloperPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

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
            if (!$model || !method_exists($model, 'getCompanyId')) {
                return false;
            }
            return $user->company_id === $model->getCompanyId();
        });
    }
}