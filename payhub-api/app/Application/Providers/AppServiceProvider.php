<?php

namespace App\Application\Providers;

use App\Core\Contracts\PaymentGatewayInterface;
use App\Domain\Identity\Models\ApiKey;
use App\Domain\Merchant\Events\CompanySuspended;
use App\Domain\Notification\Listeners\SendEssentialEmailNotifications;
use App\Domain\Payment\Events\PaymentCreated;
use App\Domain\Payment\Events\PaymentExpired;
use App\Domain\Payment\Events\PaymentFailed;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Domain\Provider\Services\ProviderManager;
use App\Domain\Refund\Events\RefundFailed;
use App\Domain\Refund\Events\RefundSucceeded;
use App\Domain\Webhook\Listeners\DispatchDomainWebhooks;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Cycle de vie borné à la requête / au job (réinitialisé sous Octane et dans la queue).
        $this->app->scoped(TenantContext::class, fn () => new TenantContext);

        // M3 — Fabrique de drivers PSP (Fake, Stripe, OrangeMoney, Lumicash + config_schema.driver).
        $this->app->singleton(ProviderManager::class, function (): ProviderManager {
            /** @var array<string, class-string<PaymentGatewayInterface>> $drivers */
            $drivers = (array) config('payhub.providers.drivers', []);

            return new ProviderManager($drivers);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Les modèles résident dans App\Domain\*\Models : résolution vers Database\Factories\<Modèle>Factory.
        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Database\\Factories\\'.class_basename($modelName).'Factory'
        );

        $this->configureRateLimiting();
        $this->configurePaymentDomainListeners();
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            // Quota par clé publique marchand (isolé par clé).
            if ($publicKey = $request->header('X-PUBLIC-KEY')) {
                $apiKey = $request->attributes->get('payhub_api_key');
                $perMinute = $apiKey instanceof ApiKey && $apiKey->rate_limit !== null
                    ? $apiKey->rate_limit
                    : (int) config('payhub.rate_limits.api_key', 100);

                return Limit::perMinute(max($perMinute, 1))->by('pk:'.$publicKey);
            }

            // throttle:api s'exécute avant auth:sanctum : quota par jeton Bearer sans requête SQL.
            if ($bearer = $request->bearerToken()) {
                return Limit::perMinute((int) config('payhub.rate_limits.user', 300))
                    ->by('bearer:'.hash('sha256', $bearer));
            }

            return Limit::perMinute((int) config('payhub.rate_limits.guest', 120))->by('ip:'.$request->ip());
        });

        // M3 — Callbacks PSP publics : quota par (PSP, IP), JAMAIS dépendant de $request->user()
        // (un callback PSP n'est pas authentifié par session/clé marchand).
        RateLimiter::for('webhooks', function (Request $request): Limit {
            $provider = $request->route('provider');
            $slug = is_object($provider) && isset($provider->slug) ? (string) $provider->slug : (string) $provider;

            return Limit::perMinute(120)->by('webhook:'.$slug.'|'.$request->ip());
        });

        // Checkout hébergé public : quota par (token de session, IP).
        RateLimiter::for('checkout-public', function (Request $request): Limit {
            $token = (string) ($request->route('token') ?? 'index');

            return Limit::perMinute(30)->by('checkout:'.$token.'|'.$request->ip());
        });
    }

    /**
     * M3 — Événements métier ShouldDispatchAfterCommit → webhooks sortants marchand
     * et notifications email essentielles (chacun restaure le TenantContext).
     */
    private function configurePaymentDomainListeners(): void
    {
        Event::listen([
            PaymentCreated::class,
            PaymentSucceeded::class,
            PaymentFailed::class,
            PaymentExpired::class,
            RefundSucceeded::class,
            RefundFailed::class,
        ], DispatchDomainWebhooks::class);

        Event::listen([
            PaymentSucceeded::class,
            PaymentFailed::class,
            CompanySuspended::class,
        ], SendEssentialEmailNotifications::class);
    }
}
