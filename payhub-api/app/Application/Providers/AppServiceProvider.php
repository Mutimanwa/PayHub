<?php

namespace App\Application\Providers;

use App\Domain\Identity\Models\ApiKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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

            if ($user = $request->user()) {
                return Limit::perMinute((int) config('payhub.rate_limits.user', 300))->by('user:'.$user->getAuthIdentifier());
            }

            return Limit::perMinute((int) config('payhub.rate_limits.guest', 120))->by('ip:'.$request->ip());
        });
    }
}
