<?php

declare(strict_types=1);

namespace App\Application\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * Enregistre les composants Blade de la console marchande.
 *
 * Les composants vivent dans `resources/views/components/console` et sont préfixés
 * `x-console.` pour ne pas entrer en collision avec d'éventuels composants
 * applicatifs (`x-alert`, `x-card`…).
 */
class ConsoleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Blade::anonymousComponentPath(resource_path('views/components/console'), 'console');
    }
}
