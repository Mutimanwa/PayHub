<?php

namespace App\Application\Providers;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Policies\AuditPolicy;
use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Policies\DeveloperPolicy;
use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Fraud\Policies\FraudPolicy;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Policies\ApiKeyPolicy;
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
use App\Shared\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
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
        ApiKey::class => ApiKeyPolicy::class,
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

        // Contournement global strictement réservé au super_admin PLATEFORME
        // (users.company_id === null). Aucun bypass pour le rôle « admin ».
        // Les clés API ne peuvent pas passer dans les policies typées User :
        // elles sont autorisées ici selon leurs scopes ET le tenant de la ressource.
        Gate::before(function (User|ApiKey $user, string $ability, array $arguments = []): ?bool {
            if ($user instanceof ApiKey) {
                return $this->authorizeApiKey($user, $ability, $arguments);
            }

            if ($user->isPlatformAdmin()) {
                return true;
            }

            return null;
        });

        Gate::define('permission', function (User|ApiKey $user, string $permission): bool {
            return app(TenantContext::class)->hasPermission($permission);
        });

        Gate::define('belongs-to-company', function (User|ApiKey $user, mixed $model): bool {
            if (! $model || ! method_exists($model, 'getCompanyId')) {
                return false;
            }

            $companyId = (int) $model->getCompanyId();

            if ($user instanceof ApiKey) {
                return (int) $user->company_id === $companyId;
            }

            return $user->belongsToCompany($companyId);
        });
    }

    /**
     * Autorise une clé API sur une ability de policy en vérifiant à la fois
     * l'appartenance de la ressource au tenant de la clé et le scope requis.
     *
     * @param  array<int, mixed>  $arguments
     */
    private function authorizeApiKey(ApiKey $apiKey, string $ability, array $arguments): bool
    {
        $target = $arguments[0] ?? null;

        if (is_string($target) && class_exists($target)) {
            $modelClass = $target;
            $modelCompanyId = $apiKey->company_id;
        } elseif ($target instanceof Model) {
            $modelClass = $target::class;
            $modelCompanyId = $this->resolveModelCompanyId($target);

            if ($modelCompanyId === null || (int) $modelCompanyId !== (int) $apiKey->company_id) {
                return false;
            }
        } else {
            return false;
        }

        // Anti-persistance : une clé API machine compromise ne doit jamais pouvoir
        // provisionner des comptes humains, d'autres clés API ou des applications OAuth.
        if (in_array($modelClass, [ApiKey::class, User::class, DeveloperApp::class], true)) {
            return false;
        }

        // Une clé API marchand n'administre jamais la plateforme (entreprises, rôles, providers globaux).
        if ($modelClass === Company::class && in_array($ability, ['create', 'delete', 'restore', 'suspend', 'activate', 'reactivate'], true)) {
            return false;
        }

        if ($modelClass === Provider::class && ! in_array($ability, ['viewAny', 'view', 'configure'], true)) {
            return false;
        }

        $permission = $this->permissionForApiKeyAbility(class_basename($modelClass), $ability);

        return $permission !== null && $apiKey->hasPermission($permission);
    }

    private function resolveModelCompanyId(Model $model): ?int
    {
        if ($model instanceof Company) {
            return (int) $model->id;
        }

        if ($model instanceof Provider) {
            return (int) app(TenantContext::class)->companyId();
        }

        if ($model instanceof Refund) {
            return $model->payment?->company_id !== null ? (int) $model->payment->company_id : null;
        }

        if ($model instanceof User) {
            return $model->memberships()->where('company_id', app(TenantContext::class)->companyId())->exists()
                ? app(TenantContext::class)->companyId()
                : null;
        }

        $companyId = $model->getAttribute('company_id');

        return $companyId !== null ? (int) $companyId : null;
    }

    private function permissionForApiKeyAbility(string $model, string $ability): ?string
    {
        $map = [
            'Payment' => [
                'viewAny' => 'view_payments', 'view' => 'view_payments',
                'create' => 'create_payment', 'process' => 'create_payment',
                'cancel' => 'cancel_payment', 'refund' => 'refund_payment',
                'export' => 'export_payments',
            ],
            'Refund' => [
                'viewAny' => 'view_payments', 'view' => 'view_payments',
                'create' => 'refund_payment', 'store' => 'refund_payment',
                'process' => 'refund_payment', 'cancel' => 'refund_payment',
            ],
            'Payout' => [
                'viewAny' => 'view_payments', 'view' => 'view_payments',
                'create' => 'create_payment', 'process' => 'create_payment',
                'cancel' => 'cancel_payment',
            ],
            'Wallet' => [
                'viewAny' => 'view_payments', 'view' => 'view_payments',
                'create' => 'create_payment', 'update' => 'create_payment',
                'freeze' => 'create_payment', 'unfreeze' => 'create_payment',
            ],
            'Subscription' => [
                'viewAny' => 'view_payments', 'view' => 'view_payments',
                'create' => 'create_payment', 'update' => 'create_payment',
                'cancel' => 'cancel_payment',
            ],
            'FraudRule' => [
                'viewAny' => 'view_payments', 'view' => 'view_payments',
                'review' => 'view_payments', 'create' => 'configure_provider',
                'update' => 'configure_provider', 'delete' => 'configure_provider',
            ],
            'ApiKey' => [
                'viewAny' => 'view_api_keys', 'view' => 'view_api_keys',
                'create' => 'create_api_key', 'update' => 'update_api_key',
                'delete' => 'revoke_api_key', 'revoke' => 'revoke_api_key',
                'rotate' => 'rotate_api_key',
            ],
            'DeveloperApp' => [
                'viewAny' => 'view_api_keys', 'view' => 'view_api_keys',
                'create' => 'create_api_key', 'update' => 'create_api_key',
                'delete' => 'revoke_api_key',
            ],
            'MerchantWebhookEndpoint' => [
                'viewAny' => 'view_webhooks', 'view' => 'view_webhooks',
                'create' => 'create_webhook', 'update' => 'update_webhook',
                'delete' => 'delete_webhook', 'retry' => 'retry_webhook',
            ],
            'Company' => [
                'viewAny' => 'view_companies', 'view' => 'view_companies',
                'update' => 'update_company',
            ],
            'Provider' => [
                'viewAny' => 'view_providers', 'view' => 'view_providers',
                'configure' => 'configure_provider',
            ],
            'Notification' => [
                'viewAny' => 'view_notifications', 'view' => 'view_notifications',
                'create' => 'send_notifications', 'update' => 'send_notifications',
                'delete' => 'send_notifications', 'retry' => 'send_notifications',
            ],
            'AuditLog' => [
                'viewAny' => 'view_audit_logs', 'view' => 'view_audit_logs',
                'export' => 'export_audit_logs',
            ],
            'User' => [
                'viewAny' => 'view_users', 'view' => 'view_users',
                'create' => 'create_user', 'update' => 'update_user',
                'delete' => 'delete_user', 'block' => 'update_user',
                'unblock' => 'update_user',
            ],
        ];

        return $map[$model][$ability] ?? null;
    }
}
