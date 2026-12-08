<?php

use App\Application\Http\Controllers\Console\ConsoleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Racine — description du service
|--------------------------------------------------------------------------
*/
Route::get('/', fn () => response()->json([
    'name' => config('app.name', 'PayHub API'),
    'version' => 'v1',
    'documentation' => url('/api/documentation'),
    'health' => url('/up'),
    'console' => url('/console'),
]));

/*
|--------------------------------------------------------------------------
| Console marchande (Blade + Alpine)
|--------------------------------------------------------------------------
| Écrans rendus côté serveur, données chargées côté navigateur en Bearer token
| sur `/api/v1`. Aucune route de console n'expose de données métier.
| Désactivable via `PAYHUB_CONSOLE_ENABLED=false`.
*/
if (config('payhub.frontend.console_enabled', true)) {
    Route::prefix('console')->name('console.')->middleware('console.shell')->group(function (): void {
        // Authentification (écrans publics ; redirection côté client si déjà connecté)
        Route::get('login', [ConsoleController::class, 'login'])->name('login');
        Route::get('register', [ConsoleController::class, 'register'])->name('register');
        Route::get('mot-de-passe-oublie', [ConsoleController::class, 'forgotPassword'])->name('password.request');

        // Espace authentifié : le rendu HTML reste statique, mais la session
        // Laravel protège le shell (aucune donnée métier n'est rendue côté serveur).
        Route::group([], function (): void {
            Route::get('/', [ConsoleController::class, 'dashboard'])->name('dashboard');
            Route::get('paiements', [ConsoleController::class, 'payments'])->name('payments');
            Route::get('paiements/{payment}', [ConsoleController::class, 'paymentDetail'])
                ->whereNumber('payment')
                ->name('payments.show');
            Route::get('remboursements', [ConsoleController::class, 'refunds'])->name('refunds');
            Route::get('portefeuille', [ConsoleController::class, 'wallet'])->name('wallet');
            Route::get('grand-livre', [ConsoleController::class, 'ledger'])->name('ledger');
            Route::get('cles-api', [ConsoleController::class, 'apiKeys'])->name('api-keys');
            Route::get('webhooks', [ConsoleController::class, 'webhooks'])->name('webhooks');
            Route::get('fournisseurs', [ConsoleController::class, 'providers'])->name('providers');
            Route::get('equipe', [ConsoleController::class, 'team'])->name('team');
            Route::get('parametres', [ConsoleController::class, 'settings'])->name('settings');
            Route::get('notifications', [ConsoleController::class, 'notifications'])->name('notifications');
            Route::get('abonnements', [ConsoleController::class, 'subscriptions'])->name('subscriptions');
            Route::get('rapports', [ConsoleController::class, 'reports'])->name('reports');
            Route::get('audit', [ConsoleController::class, 'audit'])->name('audit');
            Route::get('profil', [ConsoleController::class, 'profile'])->name('profile');
        });
    });
}

/*
|--------------------------------------------------------------------------
| Repli SPA (facultatif)
|--------------------------------------------------------------------------
| Toute URL inconnue sous `/console` ramène à la console plutôt qu'à une 404 brute.
*/
Route::fallback(function () {
    if (request()->is('console', 'console/*')) {
        return redirect('/console');
    }

    return response()->json([
        'success' => false,
        'message' => 'Ressource non trouvée.',
    ], 404);
});
