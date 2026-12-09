<?php

declare(strict_types=1);

namespace App\Application\Http\Controllers\Console;

use App\Application\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Contrôleur des écrans de la console marchande (Blade + Alpine).
 *
 * Aucune donnée métier n'est rendue côté serveur : la console est un client HTTP
 * de `/api/v1` authentifié par Bearer en mémoire (voir `resources/js/console/api.js`).
 * Seules des données non sensibles (nom du produit, URL de l'API, libellés, catalogues
 * d'énumérations) sont injectées dans les vues.
 */
class ConsoleController extends Controller
{
    /**
     * Écran de connexion.
     */
    public function login(): View
    {
        return view('console.auth.login', $this->shell('console.login', 'Connexion', [], 'console.layouts.base'));
    }

    /**
     * Écran d'inscription (onboarding marchand : utilisateur + entreprise).
     */
    public function register(): View
    {
        return view('console.auth.register', $this->shell('console.register', 'Créer un compte', [], 'console.layouts.base'));
    }

    /**
     * Demande de réinitialisation de mot de passe.
     */
    public function forgotPassword(): View
    {
        return view('console.auth.forgot-password', $this->shell('console.password.request', 'Mot de passe oublié', [], 'console.layouts.base'));
    }

    /**
     * Tableau de bord.
     */
    public function dashboard(): View
    {
        return view('console.dashboard', $this->shell('console.dashboard', 'Tableau de bord'));
    }

    /**
     * Liste et détail des paiements.
     */
    public function payments(): View
    {
        return view('console.payments.index', $this->shell('console.payments', 'Paiements'));
    }

    public function paymentDetail(int $payment): View
    {
        return view('console.payments.show', $this->shell('console.payments.show', 'Détail du paiement', [
            'payment' => $payment,
        ]));
    }

    /**
     * Remboursements.
     */
    public function refunds(): View
    {
        return view('console.refunds.index', $this->shell('console.refunds', 'Remboursements'));
    }

    /**
     * Portefeuille et transactions.
     */
    public function wallet(): View
    {
        return view('console.wallet.index', $this->shell('console.wallet', 'Portefeuille'));
    }

    /**
     * Grand livre (écritures en partie double).
     */
    public function ledger(): View
    {
        return view('console.ledger.index', $this->shell('console.ledger', 'Grand livre'));
    }

    /**
     * Clés API.
     */
    public function apiKeys(): View
    {
        return view('console.api-keys.index', $this->shell('console.api-keys', 'Clés API'));
    }

    /**
     * Webhooks (endpoints + livraisons).
     */
    public function webhooks(): View
    {
        return view('console.webhooks.index', $this->shell('console.webhooks', 'Webhooks'));
    }

    /**
     * Fournisseurs de paiement et règles de frais.
     */
    public function providers(): View
    {
        return view('console.providers.index', $this->shell('console.providers', 'Fournisseurs & frais'));
    }

    /**
     * Équipe, rôles et permissions.
     */
    public function team(): View
    {
        return view('console.team.index', $this->shell('console.team', 'Équipe & rôles'));
    }

    /**
     * Paramètres de l'entreprise.
     */
    public function settings(): View
    {
        return view('console.settings.index', $this->shell('console.settings', 'Paramètres'));
    }

    /**
     * Notifications (journal des envois) et modèles.
     */
    public function notifications(): View
    {
        return view('console.notifications.index', $this->shell('console.notifications', 'Notifications'));
    }

    /**
     * Abonnements et factures.
     */
    public function subscriptions(): View
    {
        return view('console.subscriptions.index', $this->shell('console.subscriptions', 'Abonnements & facturation'));
    }

    /**
     * Rapports et exports.
     */
    public function reports(): View
    {
        return view('console.reports.index', $this->shell('console.reports', 'Rapports'));
    }

    /**
     * Journal d'audit.
     */
    public function audit(): View
    {
        return view('console.audit.index', $this->shell('console.audit', 'Journal d\'audit'));
    }

    /**
     * Profil de l'utilisateur connecté (mot de passe, rôle, entreprises).
     */
    public function profile(): View
    {
        return view('console.profile', $this->shell('console.profile', 'Mon profil'));
    }

    /**
     * Variables partagées par toutes les vues de la console.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function shell(string $route, string $title, array $params = [], string $layout = 'console.layouts.app'): array
    {
        return [
            'consoleRoute' => $route,
            'consoleTitle' => $title,
            'consoleParams' => $params,
            'apiUrl' => rtrim((string) config('payhub.frontend.api_url', url('/api/v1')), '/'),
            'appName' => (string) config('app.name', 'PayHub'),
            'environment' => (string) config('app.env', 'production'),
            'documentationUrl' => url('/api/documentation'),
            'supportEmail' => (string) config('payhub.frontend.support_email', 'support@payhub.example'),
            'consoleLayout' => $layout,
        ];
    }
}
