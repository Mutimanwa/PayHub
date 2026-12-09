<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Vérifie que les écrans de la console marchande se rendent côté serveur.
 *
 * La console est un client de l'API : ces tests ne valident **aucune** donnée métier,
 * seulement le rendu Blade, la présence du shell Alpine et les garde-fous de sécurité
 * (aucun jeton injecté dans le HTML, `X-Frame-Options`, `no-store`).
 */
class ConsoleScreensTest extends TestCase
{
    /**
     * Écrans authentifiés : rendus derrière le shell Alpine (magasin `consoleStore`).
     *
     * @return array<string, array{0: string}>
     */
    public static function screenProvider(): array
    {
        return [
            'tableau de bord' => ['/console'],
            'paiements' => ['/console/paiements'],
            'détail paiement' => ['/console/paiements/1'],
            'remboursements' => ['/console/remboursements'],
            'portefeuille' => ['/console/portefeuille'],
            'grand livre' => ['/console/grand-livre'],
            'clés API' => ['/console/cles-api'],
            'webhooks' => ['/console/webhooks'],
            'fournisseurs' => ['/console/fournisseurs'],
            'équipe' => ['/console/equipe'],
            'paramètres' => ['/console/parametres'],
            'notifications' => ['/console/notifications'],
            'abonnements' => ['/console/abonnements'],
            'rapports' => ['/console/rapports'],
            'audit' => ['/console/audit'],
            'profil' => ['/console/profil'],
        ];
    }

    /**
     * Écrans publics d'authentification (layout `console.layouts.base`, sans shell).
     *
     * @return array<string, array{0: string}>
     */
    public static function authScreenProvider(): array
    {
        return [
            'connexion' => ['/console/login'],
            'inscription' => ['/console/register'],
            'mot de passe oublié' => ['/console/mot-de-passe-oublie'],
        ];
    }

    #[DataProvider('screenProvider')]
    public function test_console_screens_render_without_server_data(string $path): void
    {
        $this->withoutVite();

        $response = $this->get($path);

        $response->assertOk();
        $response->assertSee('window.__PAYHUB__', false);
        $response->assertSee('lang="fr"', false);

        // Aucune donnée métier ou secret ne doit être rendue côté serveur.
        $response->assertDontSee('sk_live_', false);
        $response->assertDontSee('access_token', false);
        $response->assertDontSee('refresh_token', false);

        // Le shell Alpine de la console est présent sur chaque écran authentifié.
        $this->assertStringContainsString('x-data="consoleStore(', (string) $response->getContent());

        // Le middleware `console.shell` durcit chaque réponse.
        $response->assertHeader('X-Frame-Options', 'DENY');
    }

    #[DataProvider('authScreenProvider')]
    public function test_auth_screens_render_with_their_own_form_component(string $path): void
    {
        $this->withoutVite();

        $response = $this->get($path);

        $response->assertOk();
        $response->assertSee('window.__PAYHUB__', false);

        // Pas de shell authentifié : l'écran porte son propre composant de formulaire.
        $this->assertStringNotContainsString('x-data="consoleStore(', (string) $response->getContent());
        $this->assertMatchesRegularExpression('/x-data="[a-zA-Z]+\(\)"/', (string) $response->getContent());

        $response->assertDontSee('sk_live_', false);
        $response->assertDontSee('access_token', false);
    }

    public function test_login_screen_posts_to_the_api_and_keeps_tokens_off_the_dom(): void
    {
        $this->withoutVite();

        $response = $this->get('/console/login');

        $response->assertOk();
        $response->assertSee('Connexion', false);
        $response->assertSee('/console/mot-de-passe-oublie', false);
        $response->assertDontSee('localStorage.setItem(\'payhub.at\'', false);
    }

    public function test_console_responses_are_hardened(): void
    {
        $this->withoutVite();

        $response = $this->get('/console/login');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_root_endpoint_still_describes_the_service(): void
    {
        $response = $this->getJson('/');

        $response->assertOk()
            ->assertJsonPath('version', 'v1')
            ->assertJsonPath('console', url('/console'));
    }

    public function test_unknown_console_url_redirects_inside_the_console(): void
    {
        $response = $this->get('/console/route-inconnue');

        $response->assertRedirect('/console');
    }

    public function test_unknown_non_console_url_returns_json_404(): void
    {
        $response = $this->getJson('/route-inconnue');

        $response->assertNotFound()->assertJsonPath('success', false);
    }

    /**
     * Garde-fou : la console ne expose pas de route qui écrit des données.
     * Les mutations passent exclusivement par `/api/v1` (Bearer token).
     */
    public function test_console_routes_are_read_only(): void
    {
        $this->withoutVite();

        $mutations = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'console'))
            ->flatMap(fn ($route): array => array_diff($route->methods(), ['GET', 'HEAD']))
            ->values()
            ->all();

        $this->assertSame([], $mutations, 'La console ne doit exposer que des routes GET.');
    }

    private function assertConsoleShell(TestResponse $response): void
    {
        $response->assertSee('x-data="consoleStore(', false);
    }
}
