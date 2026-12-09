# Plan de correction et de mise en marche de PayHub

> **Branche de référence :** `arena/5dc99510-payhub` (base : `migration` @ `9ea60e0`)
> **Périmètre :** `payhub-api` (Laravel 12 / PHP 8.2+ — 188 routes `api/v1`, 45 tables, classes `App\` PSR-4 strictes)
> **Avancement :** M0 ✅ · M1 ✅ · M2 ✅ · M3 ✅ · M4 ✅ · M5 ✅ · prochain jalon : **M6** (staging → production & exploitation)
> **Objectif :** faire passer PayHub d'un squelette non démarrable à une plateforme **exécutable en local en une commande**, **sécurisée**, **financièrement fiable**, avec **un parcours de paiement complet de bout en bout en sandbox**, puis prête pour un **pilote en production**.

---

## 1. Principes directeurs

1. **Remettre debout avant d'étendre** : aucun nouveau module tant que le bootstrap, les migrations, les seeders et les tests existants ne passent pas en CI.
2. **Sécurité et argent avant les connecteurs** : isolation multi-tenant, verrouillage des soldes, idempotence et comptabilité équilibrée sont des prérequis à tout appel PSP réel.
3. **Un seul chemin de bout en bout d'abord** : privilégier un flux vertical complet (`clé API → paiement → PSP → webhook → wallet + ledger → webhook marchand → remboursement`) plutôt que 22 domaines partiellement câblés.
4. **Une seule source de vérité** : schéma = migrations Laravel ; contrat HTTP = OpenAPI ; démarrage = Docker Compose ou script idempotent documenté.
5. **Chaque jalon a des critères de sortie automatisés** (Definition of Done vérifiable par commande).

---

## 2. Décisions d'architecture à acter avant de coder (Jalon 0, jour 1)

| # | Sujet | Problème actuel | Décision recommandée |
|---|---|---|---|
| **D1** | **Rôles & permissions (RBAC)** | Conflit entre `spatie/laravel-permission` (middleware `permission:*` → `hasPermissionTo()`) et les modèles maison (`roles`, `role_permissions`, `User::hasPermission()`). | **Conserver le RBAC maison adapté au multi-tenant**, retirer `spatie/laravel-permission` (ou ne plus utiliser ses middlewares) et créer un middleware `permission` natif qui vérifie le rôle de l'utilisateur **dans l'entreprise courante** (`company_users.role_id`). |
| **D2** | **Contexte Multi-Tenant** | `company_id` lu depuis le body/query (`PaymentController`) ; double source `users.company_id`/`users.role_id` et pivot `company_users`. | **`company_users` = source de vérité** pour les humains. Deux guards distincts :<br>• `sanctum` (humains / console marchande) : entreprise courante résolue via en-tête `X-Company-Id` (ou entreprise unique), validée contre `company_users`.<br>• `api-key` (serveurs marchands) : `X-PUBLIC-KEY` + `X-SECRET-KEY` résolvent directement le `Company` et ses permissions.<br>**Interdiction** de faire confiance à `company_id` fourni dans le corps d'une requête métier. |
| **D3** | **Représentation monétaire** | `float $amount` partout + `decimal(15,2)` incompatible avec le **BIF** (0 décimale) et sujet aux erreurs IEEE 754. | **Entiers en unité mineure** (`bigInteger` `amount`, `fee`, `net_amount`, `balance`) + table/enum d'exposants ISO (`BIF` = 0, `XOF`/`XAF`/`JPY` = 0, `EUR`/`USD` = 2). Calculs de pourcentages via `bcmath` (déjà dans le Dockerfile) ou `brick/math`. Taux de frais en `decimal(8,4)`. |
| **D4** | **Migrations & dumps SQL** | 3 dumps SQL (`databse.sql`, `database_v2.sql`, `database_v3.sql`) en parallèle des migrations ; `users.role_id` NOT NULL alors que `register()` passe `null`. | Aucune production n'existant encore : **consolider les migrations initiales** sur la branche `migration`, remplacer les colonnes `->enum()` par `->string()` (portabilité SQLite/MySQL et évolutivité des statuts via Enums PHP), déplacer les dumps SQL vers `docs/legacy/` (ou les supprimer). |
| **D5** | **Périmètre du MVP** | 31 modules planifiés, beaucoup de coquilles vides. | **MVP** : Auth, Entreprises, Clés API, Config PSP, Paiements, Webhooks entrants/sortants, Wallet + Ledger, Frais, Remboursements, OpenAPI.<br>**Lot 2 (après pilote)** : 2FA TOTP complet, Payouts réels, Abonnements récurrents, Split payments, Moteur de fraude avancé, Exports PDF. |

---

## 3. Feuille de route en 7 jalons (M0 → M6)

Estimations exprimées en **jours-homme (jh)** pour un développeur confirmé Laravel (ordre de grandeur : **~38 jh**, soit **~5 semaines à 2 développeurs** ou **~8 semaines en solo**).

---

### M0 — Remise en état du socle, migrations & CI (3 jh) — ✅ LIVRÉ

**Objectif :** `php artisan` démarre, les 188 routes se chargent, `migrate:fresh --seed` passe, les tests tournent sur chaque Pull Request.

#### Tâches
- [x] **Namespaces & autoloading PSR-4**
  - Déplacer `app/Application/Http/Controllers/Api/V1/Controllers/*.php` vers `app/Application/Http/Controllers/Api/V1/` et corriger le namespace (`...\Api\V1`).
  - Créer la classe de base `App\Application\Http\Controllers\Controller` (`abstract class Controller` utilisant `Illuminate\Foundation\Auth\Access\AuthorizesRequests` et `Illuminate\Foundation\Validation\ValidatesRequests`) et corriger les 25 `use`.
  - Renommer le dossier `app/Application/Http/Requests/auth/` en `Auth/` (casse Linux).
  - Unifier `DeveloperController` / `DeveloperAppController` (un seul nom partout).
- [x] **Classes & enums manquants**
  - Créer `App\Shared\Enums\ApiKeyStatus` (`ACTIVE = 'active'`, `REVOKED = 'revoked'`, méthode `isActive()`), aligné sur `api_keys.status`, et ajouter le cast dans `ApiKey`.
  - Créer `CreateApiKeyRequest`, `PermissionRepository` (ou simplifier `RolePermissionController`), `App\Domain\Monitoring\Models\ApiRequest` (table `api_requests` existante).
  - Corriger `AdminDashboardService` (`App\Domain\User\Models\User` → `App\Domain\Identity\Models\User`) et `FeeController` (`App\Domain\Fee\Calculators\FeeCalculator`).
  - Retirer l'import inexistant `HasTimestamps` dans `Role`.
  - Créer `NotificationPolicy` et `DeveloperPolicy` (ou retirer leur mapping) ; corriger les tests `AdvancedModulesTest` (`DeveloperAppService` → `DeveloperService`, `FraudService` → `FraudDetectionService`).
- [x] **Routage & bootstrap Laravel 12**
  - Déplacer les routes de `routes/web.php` vers `routes/api.php` (Laravel ajoute automatiquement `/api`, conserver `Route::prefix('v1')` → `/api/v1/...`). Ne laisser dans `web.php` que la page d'accueil éventuelle.
  - Configurer `bootstrap/app.php` :
    - `api: __DIR__.'/../routes/api.php'`
    - alias de middlewares : `log.request`, `verify.webhook`, `verify.api.key`, `permission`, `tenant`
    - exclusions CSRF inutiles (le groupe `api` n'a pas de CSRF)
    - `shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson())` + format d'erreur JSON uniforme `{ success, message, errors, code, request_id }`.
  - Définir `RateLimiter::for('api', ...)` dans `AppServiceProvider::boot()`.
  - Enregistrer `AuthServiceProvider` dans `bootstrap/providers.php`.
  - **Supprimer** `app/Application/Http/Kernel.php` (ignoré par Laravel 12) et `CorsMiddleware` maison (utiliser `HandleCors` natif + `config/cors.php`).
  - Fusionner les 3 middlewares de log (`LogApiRequest`, `LogApiRequestMiddleware`, `RequestLoggerMiddleware`) en **un seul** non bloquant (après réponse via `terminate()` ou Job).
- [x] **Migrations, Factories & Seeders**
  - Rendre `users.role_id` nullable (le rôle vit dans `company_users`) et ajouter `personal_access_tokens` sans conflit Sanctum.
  - Remplacer `->enum(...)` par `->string(...)` dans les migrations consolidées.
  - Ajouter `HasFactory` aux modèles utilisés en test (`Company`, `Payment`, `Provider`, `CompanyProvider`, `ApiKey`, `Customer`, `Wallet`…) et créer les factories correspondantes (avec `newFactory()` ou convention `Database\Factories`).
  - Réparer `DatabaseSeeder` : créer `CustomerSeeder` (ou retirer l'appel), implémenter `SuperAdminSeeder` piloté par `ADMIN_EMAIL` / `ADMIN_PASSWORD` (variables d'environnement, jamais en dur), respecter l'ordre des clés étrangères (`roles/permissions` → `providers`/`payment_methods` → `companies` → `users`/`company_users` → `company_providers`).
  - Archiver/supprimer `database/*.sql`.
- [x] **Qualité & CI GitHub Actions (`.github/workflows/ci.yml`)**
  - Installer en dev : `larastan/larastan` (niveau 5 minimum au départ, monter à 8 progressivement).
  - Jobs CI :
    1. `pint --test` (formatage)
    2. `phpstan analyse --no-progress` (détecte toutes les classes inexistantes)
    3. `php artisan test` sur **SQLite** (rapide) **et MySQL 8** via service GitHub Actions (`ONLY_FULL_GROUP_BY` actif). *(Exécution séquentielle : 52 tests en ~5 s ; Paratest/`--parallel` sera réévalué quand la suite grandira.)*
  - Migrer les tests PHPUnit 11 : attributs `#[Test]` ou méthodes préfixées `test*` à la place de `/** @test */`.

#### Critères de sortie (DoD)
```bash
cd payhub-api
php artisan route:list --path=api/v1          # 189 routes listées, 0 exception
php artisan migrate:fresh --seed              # succès sur SQLite ET MySQL 8
vendor/bin/pint --test                        # 0 écart
vendor/bin/phpstan analyse --memory-limit=1G  # 0 erreur de classe/méthode inconnue
php artisan test                              # suite verte
```

---


> **Résultats mesurés à la clôture de M0 (branche `arena/5dc99510-payhub`) :**
> - `composer validate --strict` : valide (`spatie/laravel-permission` retiré, `larastan/larastan ^3.1` + `phpstan/phpstan 2.4` ajoutés).
> - `php artisan route:list --path=api/v1` : **189 routes**, 0 exception.
> - `php artisan migrate:fresh --seed --force` (SQLite) : **OK** ; les **49 modèles** de domaine pointent tous vers une table existante (`report_cache` singulier corrigé). Job CI **MySQL 8.0** configuré.
> - `vendor/bin/pint --test` : **PASS (328 fichiers)**.
> - `vendor/bin/phpstan analyse` (niveau 5) : **0 erreur, sans baseline** (correction au passage de bugs réels : collision scope `Provider::supportsRefund()`, propriété privée lue dans `PaymentController::stats`, `DateTime::copy()`, `PayoutPolicy` manquante, casts `created_at` sur modèles sans timestamps, normalisation `DateRange`/`ReportCache`, précédence `??` sur `rate_limit`, `SubscriptionService::processInvoicePayment`).
> - `php artisan test` : **52 tests, 268 assertions, 0 échec, 0 erreur** (~5 s).
> - Livrables additionnels : `scripts/install.sh` (ex-`instal.sh`), `Dockerfile` PHP 8.3 (extensions `gd`/`intl`/`redis` complètes), `docker/entrypoint.sh` non destructif, `docker-compose.yml` avec healthchecks et identifiants non-root configurables, `.dockerignore`, `.env.example` complété, `readme.md` racine et `payhub-api/README.md` réécrits.

### M1 — Sécurité, Authentification & Isolation Multi-Tenant (5 jh) — ✅ LIVRÉ

**Objectif :** aucune fuite de données entre entreprises, aucune élévation de privilèges, authentification marchand par clés API fonctionnelle.

#### Tâches
- [x] **Inscription & gestion des comptes**
  - Retirer `role_id` et `company_id` de `RegisterRequest` et `AuthService::register()`.
  - Définir le flux d'onboarding : inscription → création d'une `Company` (`status = pending`) + ligne `company_users` avec rôle `merchant_owner` (ou invitation acceptée via token signé pour rejoindre une entreprise existante).
  - Retirer le contournement global trop large dans `AuthServiceProvider` (`Gate::before` : réserver `super_admin` à un compte plateforme sans `company_id`, vérifié explicitement).
- [x] **Résolution du tenant & autorisation (D1 / D2)**
  - Middleware `ResolveTenant` : résout le `Company` depuis la clé API **ou** depuis `X-Company-Id` + `company_users` (sinon l'unique entreprise de l'utilisateur). Répond `403` si l'utilisateur n'appartient pas à l'entreprise.
  - Stocker le tenant dans un `TenantContext` injectable (`app(TenantContext::class)->company()`).
  - Trait `BelongsToCompany` (Global Scope Eloquent) appliqué à `Payment`, `Refund`, `Payout`, `Wallet`, `Customer`, `ApiKey`, `MerchantWebhookEndpoint`, `Subscription`, `FraudAlert`, `AuditLog`… (désactivé uniquement dans les commandes admin explicites).
  - Appeler `$this->authorize(...)` dans tous les contrôleurs ; corriger `CompanyPolicy::view()` (refuser un utilisateur d'une autre entreprise même s'il possède la permission `view_companies`).
  - Middleware `permission:{name}` maison vérifiant les permissions du rôle **dans l'entreprise courante** ; créer les permissions manquantes (ex. `cancel_payment`, `configure_provider` sont très utilisées dans les routes).
- [x] **Guard `api-key`**
  - Implémenter `Auth::viaRequest('api-key', ...)` dans `AuthServiceProvider` : validation `X-PUBLIC-KEY` + `X-SECRET-KEY` (`Hash::check`), statut actif, expiration, `ip_whitelist`, scopes de la clé (`permissions`), rate limit dédié par clé (`rate_limit` de `api_keys`).
  - Mettre à jour `last_used_at` de façon asynchrone/throttlée (éviter une écriture SQL à chaque appel).
  - Vérifier que `payments.environment` correspond à l'environnement de la clé (`pk_test_` → `sandbox`, `pk_live_` → `production`).
- [x] **Sécurisation des webhooks entrants**
  - `VerifyWebhookSignatureMiddleware` : **refuser par défaut (`401`) si aucun secret n'est configuré** (exception explicite réservée au driver `fake` en `local`/`testing`).
  - Déléguer la vérification de signature au driver du PSP (voir M3) au lieu d'un HMAC générique unique.
  - Ajouter une protection anti-rejeu (fenêtre de tolérance timestamp, ex. ±5 min pour Stripe) et dédupliquer sur l'identifiant d'événement fournisseur (`UNIQUE(provider_id, external_event_id)` dans `provider_webhooks`).
  - Désactiver temporairement ou marquer "non disponible" les routes `2fa/*` tant que la vérification TOTP (`pragmarx/google2fa` / `otpauth`) retourne toujours `true`.

#### Critères de sortie (DoD)
- Tests Feature `MultiTenancyIsolationTest` : pour chaque ressource du MVP (`payments`, `refunds`, `wallets`, `customers`, `api-keys`, `webhooks`), un utilisateur/clé de l'entreprise **A** reçoit `403`/`404` en lecture et écriture sur l'entreprise **B**.
- Un appel `POST /api/v1/auth/register` avec `role_id = <super_admin>` est ignoré/rejeté et ne confère aucun privilège.
- Un appel API avec `sk_test_`/`pk_test_` valides fonctionne sans token Sanctum ; avec une mauvaise clé → `401`.
- Un webhook entrant sans signature ou avec signature invalide → `401`.

> **Résultats mesurés à la clôture de M1 (branche `arena/5dc99510-payhub`) :**
> - **Noyau multi-tenant (D1/D2)** : `TenantContext` (service `scoped`, vidé en `finally`), middleware `ResolveTenant` (clé API verrouillée sur son entreprise ; `X-Company-Id` / route / input croisés → `403` en cas de conflit ; `company_users` = source de vérité, rôle évalué par entreprise), trait `BelongsToCompany` (Global Scope + auto-remplissage + garde anti-création croisée) appliqué à **39 modèles**.
> - **Onboarding & RBAC** : `RegisterRequest` rejette (`prohibited` → `422`) `role_id`, `company_id`, `role`, `status`, `is_admin` ; inscription publique = `Company` `pending` + `merchant_owner` (ou invitation HMAC-SHA256 à usage unique `Cache::pull`, 72 h max, liée à l'email) ; hiérarchie `CompanyUserRole::priority()` sur création/modification/blocage/suppression ; `Gate::before` strictement réservé à `super_admin` global (`company_id === null`) ; `/admin/*` sous middleware `platform` ; 14 policies enregistrées (dont nouvelle `ApiKeyPolicy`).
> - **Guard `api-key`** : `Auth::viaRequest('api-key')` + `VerifyApiKeyMiddleware` (hash bcrypt, préfixe `sk_test_`/`sk_live_` cohérent, statut, expiration, `ip_whitelist`, scopes, quota dédié par clé, `last_used_at` throttlé) ; une clé API machine ne peut jamais gérer d'utilisateurs, d'autres clés API ou des apps OAuth ; `payments.environment` verrouillé sur l'environnement de la clé et le `mode` du `CompanyProvider`.
> - **Webhooks entrants fail-closed** : `VerifyWebhookSignatureMiddleware` → `401` sans signature, secret absent, HMAC invalide ou timestamp hors `±300 s` (exception explicite `fake` en `local` uniquement via `PAYHUB_ALLOW_UNSIGNED_FAKE_WEBHOOK=true`) ; délégation `ProviderWebhookVerifierResolver` (`HmacSha256WebhookVerifier`, `StripeWebhookVerifier` `t=…,v1=…`) ; cohérence signature ↔ entreprise ↔ paiement ↔ PSP (`403`/`404`) ; idempotence `UNIQUE(provider_id, external_event_id)` (rejeu → `200` sans retraitement).
> - **Reliquats corrigés par l'audit/tests** : `AuditService` et `RateLimitMiddleware` n'utilisent plus `company_id` falsifiable de la requête mais `TenantContext` ; `PaymentRepository::findByIdempotencyKey(companyId, key)` scopé explicitement + `UNIQUE(company_id, idempotency_key)` (course critique → `422` propre, aucune collision inter-marchands) ; `CustomerController::show` vérifie l'appartenance du client à l'entreprise de l'URL ; routes `/auth/2fa/*` retirées et `verifyTwoFactor()` fail-closed.
> - **Vérifications locales** : `composer validate --strict` OK ; `vendor/bin/pint --test` **PASS (342 fichiers)** ; `vendor/bin/phpstan analyse` (niveau 5) **0 erreur, sans baseline** ; `php artisan route:list --path=api/v1` : **188 routes** (−2 routes 2FA stub, +1 `POST /companies/{company}/invitations`) ; `migrate:fresh --seed` SQLite **OK** ; `vendor/bin/phpunit` : **84 tests, 610 assertions, 0 échec** (dont 32 nouveaux tests M1 : `MultiTenancyIsolationTest`, `OnboardingSecurityTest`, `ApiKeyEnvironmentTest`, `IncomingWebhookSecurityTest`).
> - **CI GitHub Actions verte** (run [`47586267938`](https://github.com/Mutimanwa/PayHub/actions/runs/47586267938) @ `6efe1a4`) : Pint + PHPStan + 84 tests **SQLite** et migrations/seeders + 84 tests **MySQL 8.0** (`ONLY_FULL_GROUP_BY`) ✅. Correctifs CI associés : seuil de routes ajusté à `>= 180` (retrait volontaire des 2 routes 2FA stub) et dates de `SchemaIntegrityTest` rendues relatives à `now()` (échec au passage de minuit UTC).

---

### M2 — Fiabilisation financière : Montants, Wallet & Ledger (5 jh) — ✅ LIVRÉ

**Objectif :** zéro erreur d'arrondi, zéro double crédit sous concurrence, comptabilité en partie double équilibrée.

#### Tâches
- [x] **Value Object `Money` & migration des colonnes**
  - Créer `App\Shared\Support\Money` (montant entier en unité mineure + devise ISO + exposant : `BIF = 0`, `USD/EUR = 2`) avec opérations internes en `bcmath`.
  - Convertir en `bigInteger` (unités mineures) : `payments(amount, fee, net_amount)`, `payment_items(unit_price, total_price)`, `refunds.amount`, `payouts.amount`, `wallets(balance, ledger_balance, frozen_amount)`, `wallet_transactions(amount, balance_before, balance_after)`, `fee_rules.fixed_amount`, `ledger_entries.amount`.
  - Mettre à jour les `FormRequest` : accepter `amount` en **unité mineure entière** (`integer|min:1`, convention Stripe — documenté dans OpenAPI) ou un objet `{ amount_minor, currency }`. Ne plus accepter de flottants.
  - Adapter `PaymentResource` / `WalletResource` pour exposer `amount` (entier) + `currency` (+ éventuellement `amount_formatted` pour l'affichage).
- [x] **Concurrence & intégrité du Wallet**
  - Dans `WalletService::creditWallet()` / `debitWallet()` / `freezeAmount()` :
    ```php
    $wallet = Wallet::where('company_id', $company->id)
        ->where('currency', $currency)
        ->lockForUpdate()
        ->first();
    ```
    Création du wallet protégée par `UNIQUE(company_id, currency)` + rattrapage de `UniqueConstraintViolationException` (puis re-lecture avec `lockForUpdate()`).
  - Ajouter `UNIQUE(source_type, source_id, type)` sur `wallet_transactions` (ex. un `payment_id` donné ne peut générer qu'un seul crédit `credit`).
  - Vérifier `frozen_amount <= balance` et interdire tout solde négatif en base (`CHECK (balance >= 0)` sur MySQL 8).
- [x] **Comptabilité en partie double (`LedgerService`)**
  - Tables `ledger_accounts` (ex. `merchant_available:{wallet_id}`, `gateway_fees_revenue`, `psp_clearing:{provider_id}`, `psp_receivable`) et `ledger_entries` (`transaction_uuid`, `account_id`, `debit_minor`, `credit_minor`, `currency`).
  - Règle d'invariant : pour chaque `transaction_uuid` et `currency`, `SUM(debit_minor) === SUM(credit_minor)`, sinon rollback complet.
  - Exemple d'écriture lors d'un paiement de 10 000 BIF avec 250 BIF de frais :
    - Débit `psp_clearing` : 10 000
    - Crédit `merchant_available` : 9 750
    - Crédit `gateway_fees_revenue` : 250
  - Exécuter l'écriture ledger **dans la même `DB::transaction`** que la mise à jour du wallet.
  - Remplacer `getLedgerBalance()` (`->get()` en mémoire) par des agrégats SQL `SUM(debit_minor) - SUM(credit_minor)` groupés par compte/devise.
- [x] **Idempotence des paiements**
  - `UNIQUE(company_id, idempotency_key)` sur `payments` + colonne `idempotency_request_hash` (SHA-256 du payload normalisé).
  - En cas de doublon :
    - même hash → retourner le paiement existant (`200 OK`, en-tête `Idempotent-Replay: true`) ;
    - hash différent → `409 Conflict` (clé réutilisée avec un autre montant/client).
  - `confirmPayment()` : si le paiement est déjà `SUCCESS` avec le même `provider_transaction_id`, retourner le paiement sans re-créditer le wallet (idempotent), verrouillé via `lockForUpdate()`.

#### Critères de sortie (DoD)
- `grep -rn "float \$amount" app/` → **0 résultat**.
- Tests Feature : 2 requêtes `POST /api/v1/payments` simultanées avec la même `Idempotency-Key` → **1 seul enregistrement** en base, même réponse.
- Envoi du webhook `payment.succeeded` 3 fois → solde crédité **1 seule fois**, 1 seule transaction wallet, ledger équilibré.
- Test de concurrence de débits simultanés sur un wallet de 1 000 : jamais de solde négatif ni de mise à jour perdue.
- Test `FeeCalculationServiceTest` en `BIF` (arrondi entier, 0 décimale) et `USD` (2 décimales, cas limites `0.005`).

> **Résultats mesurés à la clôture de M2 (branche `arena/5dc99510-payhub`) :**
> - **Value Object `Money` & entiers mineurs de bout en bout (D3)** : `App\Shared\Support\{Currency, Money}` (exposants ISO : `BIF`/`XOF`/`XAF`/`RWF`/`JPY` = 0, `BHD`/`KWD` = 3, défaut 2 ; calculs `bcmath` échelle 12, arrondi demi-supérieur loin de zéro, garde anti-débordement `int64` via `bccomp`, `Money::format('fr')` avec espaces fines insécables). Toutes les colonnes monétaires (`payments`, `payment_items`, `payment_splits`, `refunds`, `payouts`, `wallets`, `wallet_transactions`, `fee_rules.fixed_amount`, `subscription_invoices`, `checkout_sessions`, `payment_intents`, `customers.total_spent`, `daily_summaries`, `ledger_entries`) sont en `bigInteger` ; `fee_rules.percentage` passe en `decimal(8,4)`. Règle de validation `App\Shared\Rules\MinorAmount` branchée sur tous les `FormRequest` monétaires : rejette `100.0` (même flottant JSON mathématiquement entier), chaînes numériques et notation scientifique (`422`). Les 14 `JsonResource` monétaires exposent l'entier + `currency` + `*_formatted` ; tous les agrégats de reporting/dashboard sont groupés par `currency` (aucune somme inter-devises).
> - **Frais par devise** : `FeeCalculationService` / `FeeCalculator` calculent `% + fixe` en unités mineures via `Money`, appliquent le plafonnement `[min, max]` puis bornent à `<= brut` (jamais de `net_amount < 0`). Configuration par défaut `GATEWAY_DEFAULT_FEE_FIXED_MINOR=30` (USD) et `GATEWAY_DEFAULT_FEE_FIXED_BIF_MINOR=0` (BIF).
> - **Concurrence & intégrité du Wallet** : création protégée par `UNIQUE(company_id, currency)` + rattrapage `UniqueConstraintViolationException` puis `lockForUpdate()` ; garde SQL atomique `balance - frozen_amount >= montant` (`affected === 1` requis, sinon `InsufficientFundsException` → `422`) qui interdit tout solde négatif et toute entame des fonds gelés ; `UNIQUE(source_type, source_id, type)` sur `wallet_transactions` + savepoints de rattrapage ; contraintes `CHECK` portables SQLite/MySQL 8 via `App\Shared\Database\SchemaCheckConstraints` (`balance >= 0`, `frozen_amount >= 0`, `ledger_balance >= 0`, `frozen_amount <= balance`).
> - **Grand livre en partie double (`LedgerService`)** : `postTransaction()` est **entièrement auto-atomique** (`DB::transaction(..., 5)`, pré-lecture idempotente par `transaction_uuid` avant résolution des comptes, rattrapage de collision d'UUID). Comptes : `merchant_available:{walletId}`, `merchant_frozen:{walletId}`, `gateway_fees_revenue`, `psp_clearing:{providerId|0}`, `psp_receivable:{id}`, `payout_settlement`, `platform_suspense`. Vérification SQL `SUM(debit_minor) === SUM(credit_minor)` par devise avant validation + garde SQL anti-altération des soldes de comptes (`CHECK` `debit_minor >= 0`, `credit_minor >= 0`, XOR strict débit/crédit). Déséquilibre → `UnbalancedLedgerException` + rollback intégral (comptes ET écritures). `getLedgerBalance()` repose uniquement sur des agrégats SQL groupés.
> - **Reprise transactionnelle sur verrou concurrent (`App\Shared\Database\Transactions`)** : en PHP < 8.4, `SQLiteConnection` de Laravel 12 ignore `transaction_mode => IMMEDIATE` et démarre en `DEFERRED` (`SQLITE_BUSY_SNAPSHOT` immédiat sur écriture concurrente) ; de plus `ManagesTransactions::transaction()` ne réessaie jamais un échec de `beginTransaction()` et reboucle sans temporisation. Tous les services financiers passent désormais par `Transactions::run()` : 10 tentatives, backoff exponentiel avec jitter (5–15 ms → plafond 160–480 ms), couverture des verrous au `BEGIN` comme dans le corps, propagation immédiate des `DeadlockException` de sous-transaction vers l'appelant racine, aucun rejeu sur exception métier (`InsufficientFunds`, `UnbalancedLedger`, `UniqueConstraintViolation`).
> - **Cycle complet paiement, remboursement & payout** :
>   - Paiement/webhook `payment.succeeded` : `D psp_clearing:{providerId}` (brut) / `C merchant_available` (net) / `C gateway_fees_revenue` (frais), dans la même transaction que le crédit wallet. Webhook répété 3× → 1 seul crédit ; échec tardif après succès ignoré.
>   - Remboursement (`RefundService`) : débite **réellement** `merchant_available` et le wallet marchand (`D merchant_available` / `C psp_clearing`), borné au montant remboursable et aux fonds disponibles.
>   - Payout (`PayoutService`, avec `payouts.provider_id`) : gel (`D merchant_available` / `C merchant_frozen`) → décaissement (`D payout_settlement` / `C psp_clearing:{providerId}`, exige `psp_clearing >= montant`) → capture (`D merchant_frozen` / `C payout_settlement`, solde `payout_settlement` = 0) ; échec/annulation après décaissement → contre-passation PSP (`disbursement_reversal`) puis dégel.
> - **Idempotence paiement & confirmation** : `UNIQUE(company_id, idempotency_key)` + `idempotency_request_hash` (`App\Shared\Support\IdempotencyHasher`, SHA-256 canonique du payload normalisé). Rejeu identique → `200 OK` + `Idempotent-Replay: true` ; création → `201 Created` ; même clé + payload différent → `409 Conflict` (`IdempotencyConflictException`). Pré-lecture hors transaction + `UNIQUE` + re-lecture au rattrapage (sûr sous course InnoDB/SQLite). `confirmPayment()` idempotent sur `provider_transaction_id` identique, `409` si identifiant PSP différent.
> - **Génération OpenAPI débloquée** : ajout de `App\Application\Http\OpenApi\OpenApiSpec` (`Info`, serveur `/api/v1`, schémas `bearerAuth` Sanctum / `apiKeyAuth` / `apiSecretAuth`) et correction de `config/l5-swagger.php` (`docs_json` relatif à `paths.docs`, doublon de chemin corrigé) → `php artisan l5-swagger:generate` fonctionne (annotations fines complétées en M4).
> - **Vérifications locales** : `vendor/bin/pint --test` **PASS (360 fichiers)** ; `vendor/bin/phpstan analyse` (niveau 5, sans baseline) **0 erreur** ; `grep -rn "float \$amount" app/` → **0 résultat** ; `php artisan route:list --path=api/v1` : **188 routes** ; `php artisan migrate:fresh --seed` SQLite **OK** ; `php artisan l5-swagger:generate` **OK** ; `vendor/bin/phpunit` : **124 tests, 883 assertions, 0 échec, 1 skipped** (40 nouveaux tests M2 : `MoneyAndIdempotencyHasherTest`, `FeeCalculationServiceTest`, `WalletLedgerConcurrencyTest`, `RefundPayoutLedgerTest`, `TransactionsTest` ; le test natif 8 processus est ignoré uniquement sous PHP-WASM et s'exécute sur les runners CI Linux).
> - **CI GitHub Actions verte** (run [`47645636885`](https://github.com/Mutimanwa/PayHub/actions/runs/47645636885) @ `f1cdd0c`) : Pint (360 fichiers) + PHPStan niveau 5 (0 erreur) + `migrate:fresh --seed` + **124 tests / 883 assertions, 0 skipped** sur **SQLite** ET sur **MySQL 8.0** (`ONLY_FULL_GROUP_BY`, `CHECK` InnoDB vérifiés, course native 8 processus sur débits 1 000 BIF → exactement 5 débits de 200 + 3 refus `insufficient`, et course native 8 processus sur la même `Idempotency-Key` → exactement 1 `created` + 7 `replayed`) ✅. Correctifs CI associés : `App\Shared\Database\Transactions::run()` (PHP 8.3 démarre SQLite en `DEFERRED` malgré `transaction_mode`, d'où `SQLITE_BUSY_SNAPSHOT` sans attente) et `scripts/ci-step.sh` qui publie désormais le vrai détail des échecs dans les annotations GitHub.

---

### M3 — Moteur de paiement de bout en bout & intégrations PSP (10 jh) — ✅ **LIVRÉ**

**Objectif :** un marchand peut réellement initier un paiement, recevoir la confirmation asynchrone, notifier son propre système et rembourser.

#### Tâches
- [x] **Abstraction PSP (Strategy + Factory)**
  - Créer `App\Core\Contracts\PaymentGatewayInterface` :
    ```php
    interface PaymentGatewayInterface
    {
        public function initiate(Payment $payment, CompanyProvider $config): InitiationResult;
        public function parseAndVerifyWebhook(Request $request): WebhookEventData; // lève InvalidWebhookSignature
        public function fetchStatus(Payment $payment, CompanyProvider $config): ProviderStatusResult;
        public function refund(Payment $payment, Refund $refund, CompanyProvider $config): RefundResult;
        public function healthCheck(CompanyProvider $config): bool;
    }
    ```
  - Créer les DTOs typés dans `App\Shared\DTO\` (`InitiationResult`, `WebhookEventData`, `RefundResult`…).
  - Créer `App\Domain\Provider\Services\ProviderManager` qui résout le driver depuis `Provider::slug` + `ProviderCredential` déchiffrés.
  - Implémentations dans `App\Infrastructure\PaymentProviders\{Fake,Stripe,OrangeMoney,Lumicash}\...`.
  - Tous les appels externes via Laravel HTTP Client avec `connectTimeout(5)`, `timeout(config('payhub.providers.timeout', 15))`, **aucun appel HTTP dans une `DB::transaction` ouverte**, secrets masqués dans `provider_logs`.
- [x] **Driver 1 : `fake` (sandbox de bout en bout)**
  - Simule `payment_url` / instruction USSD, génère un `provider_transaction_id`, signe ses webhooks en HMAC-SHA256.
  - Permet de tester succès, échec, délai, remboursement partiel/total et signature invalide sans réseau externe.
  - Endpoint interne réservé à `local`/`testing` (ou commande `php artisan payhub:simulate-webhook {payment} --status=success`) pour déclencher la confirmation.
- [x] **Driver 2 : premier PSP réel en mode sandbox**
  - Choisir selon la disponibilité des accès partenaires :
    - **Stripe** (`stripe/stripe-php` ou HTTP REST) : Checkout Session / PaymentIntent + signature `Stripe-Signature` (tolérance 300 s). Valide le parcours carte hébergée (hors périmètre PCI lourd).
    - **Lumicash / Orange Money** : Mobile Money local (initiation push/USSD + callback). Accès sandbox souvent plus longs à obtenir → **démarrer la demande de credentials sandbox dès M0**.
- [x] **Webhooks entrants (asynchrones & idempotents)**
  - Route `POST /api/v1/webhooks/provider/{provider}` : vérification signature → enregistrement brut dans `provider_webhooks` → dispatch `App\Application\Jobs\ProcessProviderWebhook` → réponse `200`/`202` rapide (< 500 ms).
  - Le Job exécute la machine à états (`PaymentEngineService::confirmPayment` / `failPayment`), crédite wallet + ledger, et émet les événements métier (`PaymentSucceeded`, `PaymentFailed`, `RefundSucceeded`).
- [x] **Webhooks sortants marchands**
  - Listener abonné aux événements métier → crée des lignes `merchant_webhook_deliveries` pour chaque endpoint actif abonné (`MerchantWebhookEndpoint`) → dispatch `DeliverMerchantWebhook` sur la queue `webhooks`.
  - Signature envoyée : `X-PayHub-Signature: t=<timestamp>,v1=<hmac_sha256>` + `X-PayHub-Event: payment.succeeded` + `X-PayHub-Delivery: <uuid>`.
  - Retries avec backoff exponentiel (`tries = WEBHOOK_MAX_RETRIES`, ex. `backoff(): [60, 300, 900, 3600, 21600]`), timeout `WEBHOOK_TIMEOUT_SECONDS` (10 s), code HTTP final + corps tronqué enregistrés.
  - Endpoint marchand de rejeu manuel (`POST /webhooks/deliveries/{id}/retry`).
- [x] **Remboursements & Frais**
  - `RefundService` : vérifier `sum(refunds réussis/en cours) + nouveau <= payment.amount`, verrouiller le paiement (`lockForUpdate`), appeler `driver->refund()`, débiter le wallet (ou passer en dette à recouvrer sur prochains paiements si solde insuffisant — règle à trancher) et contrepasser au ledger.
  - Unifier `FeeCalculationService` et `Fee\Calculators\FeeCalculator` en un seul service, respecter les règles actives (`is_active`, priorité, devise, méthode, fourchette min/max).
- [x] **Tâches planifiées & Notifications minimales**
  - Dans `routes/console.php` (`Schedule::command(...)`) :
    - expirer les `payments` et `checkout_sessions` dont `expires_at` est dépassé ;
    - `model:prune` / `payhub:cleanup-logs` pour `api_requests` et `provider_logs` ;
    - réconciliation périodique des paiements `processing` anciens via `driver->fetchStatus()`.
  - Notifications email essentielles en queue (`payment.succeeded`, `payment.failed`, alerte suspension) ; marquer SMS/push en Lot 2 si aucun agrégateur SMS n'est choisi.

#### Critères de sortie (DoD)
Test Feature de bout en bout (`PaymentEndToEndTest`) vert et reproductible :
1. Onboarding marchand + rôle `merchant_owner`.
2. Génération `pk_test_` / `sk_test_`.
3. Configuration du PSP `fake` (puis `stripe` en test d'intégration marqué `@group external` sur staging).
4. `POST /api/v1/payments` avec `Idempotency-Key` → statut `pending`/`processing`, URL/action retournée.
5. Webhook PSP signé reçu → statut `success`.
6. Wallet crédité du **montant net de frais**, ledger équilibré.
7. Webhook marchand `payment.succeeded` livré avec signature `v1` valide.
8. `POST /api/v1/refunds` (partiel puis total) → statuts cohérents, wallet débité, ledger équilibré.
9. Taux de couverture ≥ 80 % sur `Domain/Payment`, `Domain/Wallet`, `Domain/Ledger`, `Domain/Identity`.

> **Résultats mesurés à la clôture de M3 (branche `arena/5dc99510-payhub`, PHP 8.5.13 / Laravel 12.64) :**
> - **Abstraction PSP** : `App\Core\Contracts\PaymentGatewayInterface` (`initiate`, `parseAndVerifyWebhook`, `fetchStatus`, `refund`, `healthCheck`), DTOs `App\Shared\DTO\*` (`InitiationResult`, `ProviderStatusResult`, `RefundResult`, `WebhookEventData`), `ProviderManager` (résolution `Provider::slug` → driver `config('payhub.providers.drivers')`, credentials déchiffrés, `assertOutsideTransaction()` avant tout appel réseau) + exceptions `PaymentProviderException(indeterminate)` et `UnsupportedGatewayException`. Drivers : `Fake`, `Stripe`, `OrangeMoney`, `Lumicash` (les deux derniers renvoient un `503` explicite non indéterminé tant que les accès partenaires ne sont pas obtenus).
> - **Aucun appel HTTP dans une transaction SQL** : `Transactions::assertNoneOpen()` s'appuie sur `TestingDatabaseTransactionsManager::callbackApplicableTransactions()` (jamais `transactionLevel()`), `PaymentEngineService::processPayment/reconcilePayment`, `RefundService::processRefund`, `CheckoutSessionService`, `SubscriptionService` et les `healthCheck` drivers lèvent `LogicException` si le pré-requis est violé (testé : niveau harnais autorisé, `Transactions::run`/`DB::transaction` refusés, 0 requête HTTP).
> - **Webhooks entrants** : HMAC ±300 s vérifiée **avant écriture** (Stripe `Stripe-Signature` ou HMAC horodaté) → `provider_webhooks` avec `UNIQUE(provider_id, external_event_id)` (rejeu `duplicate=true`) → `200` synchrone / `202` asynchrone (`ProcessProviderWebhook`, queue `webhooks`) en **< 500 ms** ; isolation tenant forcée avant traitement (`runForCompany`), entreprise suspendue → `403`.
> - **Webhooks sortants** : enveloppe `{id: evt_<ulid>, event, created_at, environment, data, payment_id}` ; `X-PayHub-Signature: t=<unix>,v1=<hmac_sha256("{t}.{corps}")>`, `X-PayHub-Event`, `X-PayHub-Delivery` (uuid), `User-Agent: PayHub-Webhooks/1.0` ; backoff `[60, 300, 900, 3600, 21600]` (5 tentatives), revendication atomique (CAS `pending|retry|failed → processing` + `attempts + 1`) interdisant toute double livraison ; secrets `whsec_…` chiffrés au repos et affichés une seule fois ; rejeu `POST /api/v1/webhooks/deliveries/{id|uuid}/retry` ; corps/réponses persistés passés par `SecretRedactor` + troncature (`payhub.webhooks.response_body_max_bytes`, 2 048 o).
> - **Remboursements** : verrou `PENDING → PROCESSING`, pré-contrôle du solde disponible **avant** appel PSP (`InsufficientFundsException` → `422`, aucun appel, aucun débit), appel `driver->refund()` hors transaction, `succeeded → completeRefund` (débit wallet + contrepassation ledger + `RefundSucceeded`), `failed → failRefund` (+ restauration du statut de règlement), `pending`/indéterminé → reste `PROCESSING` pour webhook/réconciliation ; remboursement initié côté PSP soldé par `payment.refunded` (`amount_refunded` cumulé, idempotent).
> - **Frais unifiés** : `FeeCalculationService` (unique point d'entrée) délègue à `FeeCalculator` ; sélection `company+PSP → company → global+PSP → global`, méthode de paiement spécifique prioritaire sur « toutes méthodes » (`payment_method`), puis `priority DESC, id DESC` ; bornes `min_amount`/`max_amount` ; défauts `2,5 % + 30 minor` (0 en BIF : 10 000 BIF → 250 de frais, 9 750 net).
> - **Exploitation** : `payhub:expire-payments` (`--grace`), `payhub:reconcile-payments` (`--older-than`, `--health`), `payhub:retry-webhooks` (livraisons mûres, webhooks PSP `received` > 1 min / `processing` > 10 min, emails `RETRY|PENDING`), `payhub:cleanup-logs` (purge par lots d'`id`, `audit_logs` append-only), `payhub:simulate-webhook` — toutes planifiées dans `routes/console.php` avec `withoutOverlapping()` + `onOneServer()`. Emails essentiels (`PaymentSucceeded`, `PaymentFailed`, `CompanySuspended`) sur queue `notifications` (3 essais, backoff `[60, 300, 900]`), SMS/push reportés au Lot 2.
> - **CI GitHub Actions verte** (run [`48042399589`](https://github.com/Mutimanwa/PayHub/actions/runs/48042399589) @ `28b4c42`) : `composer validate --strict`, Pint, PHPStan niveau 5, `migrate:fresh --seed` + routes, **172 tests / 1 459 assertions** sur **SQLite** ET sur **MySQL 8.0**. Écart MySQL corrigé au passage : `UPDATE` y renvoie les lignes *modifiées* (et non trouvées), si bien que la remise en file des webhooks PSP bloqués ne dispatchait rien quand `status`/`updated_at` étaient inchangés — `payhub:retry-webhooks` ne dépend plus de ce compteur, le CAS `received|failed → processing` du job restant seul juge.
> - **DoD** : `PaymentEndToEndTest` **3 tests / 105 assertions** couvre les 8 étapes du parcours (onboarding → clés → PSP fake → paiement idempotent → webhook signé → wallet/ledger → webhook marchand → remboursements partiel & total) ; suite complète **172 tests / 1 459 assertions / 2 skipped** (les 2 skips : test `@group external` Stripe staging sans credentials + course native 8 processus sous PHP-WASM) ; `vendor/bin/pint --test` **PASS** ; `vendor/bin/phpstan analyse` (niveau 5) **0 erreur** ; couverture xdebug **Domain/Payment 81,17 % · Domain/Wallet 84,43 % · Domain/Ledger 82,32 % · Domain/Identity 80,94 %**.

---

> 📄 Récapitulatif détaillé du jalon (livrables, preuves de recette, dette assumée) : [`Jalon-M3-recapitulatif.md`](Jalon-M3-recapitulatif.md).

---

### M4 — Documentation OpenAPI, DX & Démarrage reproductible (4 jh) — ✅ **LIVRÉ**

**Objectif :** un nouveau développeur ou un marchand pilote comprend, lance et teste PayHub en moins de 10 minutes.

#### Tâches
- [x] **OpenAPI / Swagger**
  - Annoter avec les **attributs PHP 8 `#[OA\...]`** (`zircote/swagger-php` fourni avec `l5-swagger` ^11) : `Info`, `Server` (`/api/v1`), `SecurityScheme` (`BearerAuth`, `PublicKey`, `SecretKey`, `X-Company-Id`), schémas de ressources et d'erreurs (`401`, `403`, `404`, `409`, `422`, `429`).
  - Documenter en priorité les endpoints du MVP ; publier `/api/documentation` en staging et désactiver/restreindre en production (`L5_SWAGGER_GENERATE_ALWAYS=false`).
  - Exporter `storage/api-docs/api-docs.json` et le valider en CI (vacuum/swagger-cli ou vérification que tous les endpoints du MVP sont présents).
- [x] **Documentation & scripts**
  - Réécrire `readme.md` (racine, actuellement tronqué) : vision, architecture, prérequis, démarrage rapide Docker et natif, liens vers `docs/`.
  - Remplacer `payhub-api/README.md` (encore celui de Laravel) par la doc technique du backend ; corriger « JWT » → **Sanctum + Refresh Tokens + Clés API**.
  - Renommer `scripts/instal.sh` → `scripts/install.sh` : ajouter `set -euo pipefail`, `cd "$(dirname "$0")/.."`, attente de disponibilité MySQL, `migrate --seed` (pas de `--force` hors prod), ne pas lancer `npm` si aucun asset n'est requis.
  - Ajouter un `Makefile` à la racine de `payhub-api` (`make setup`, `make up`, `make test`, `make lint`, `make stan`, `make demo`).
- [x] **Docker & Compose prêts pour dev + base prod**
  - Ajouter `.dockerignore` (exclure `.git`, `node_modules`, `vendor`, `.env`, `storage/logs`).
  - `Dockerfile` multi-stage (extensions `pdo_mysql`, `bcmath`, `intl`, `zip`, `redis` via `pickle`/`install-php-extensions`, Composer `--no-dev` pour l'image cible).
  - `compose.yaml` :
    - services séparés : `app` (HTTP), `queue` (`php artisan queue:work --queue=high,webhooks,default --tries=3`), `scheduler` (`php artisan schedule:work`), `db` (MySQL 8.4/8.0 avec healthcheck), `redis` (avec healthcheck) ;
    - identifiants lus depuis `.env` (pas de `root/root` codé en dur dans le fichier) ;
    - `phpmyadmin` derrière un profil optionnel (`profiles: ["tools"]`).
- [x] **Kit d'essai marchand**
  - Collection **Postman** ou **Bruno** versionnée dans `docs/postman/` (environnements `local` et `staging`).
  - Commande `php artisan payhub:demo` : crée une entreprise de démo, affiche ses clés `pk_test_`/`sk_test_` une seule fois, crée un paiement sandbox et simule le webhook signé jusqu'au crédit du wallet.

> **Résultats mesurés à la clôture de M4 (branche `arena/5dc99510-payhub`) :**
> - **OpenAPI vérifié** : `App\Application\Http\OpenApi\{OpenApiSpec,Components,MvpEndpoints}` produisent **75 chemins / 98 opérations** (`storage/api-docs/api-docs.json`), couvrant les 75 endpoints du MVP (authentification, clés API, paiements, remboursements, portefeuille, grand livre, webhooks, fournisseurs & frais, entreprises). 13 schémas et 6 paramètres réutilisables (`#/components/…`).
> - **Contrat testé dans les deux sens** (`tests/Feature/OpenApiContractTest.php`, 4 tests / 43 assertions) : aucune opération fantôme, aucune route du MVP oubliée, toutes les références résolues, kit Postman strictement égal à la sortie du générateur. La CI régénère la documentation, exige **≥ 75 chemins** et lance `php scripts/postman-collection.php --check`.
> - **Kit Postman généré** (`docs/postman/`) : 98 requêtes en 9 dossiers, en-têtes `Authorization`/`X-Company-Id` ou `X-PUBLIC-KEY`/`X-SECRET-KEY` et `Idempotency-Key` pré-renseignés, environnements `local` et `staging`. Générateur réutilisable par test (`PostmanCollection::build()`), donc aucune dérive possible.
> - **DX** : `Makefile` (`setup`, `migrate`, `seed`, `serve`, `test`, `test-filter`, `lint`, `stan`, `check`, `openapi`, `demo`, `up`, `down`, `logs`) validé en local, `.dockerignore` et stack Compose (app, queue, scheduler, MySQL 8, Redis, phpMyAdmin en profil `tools`) déjà en place depuis M0/M1 et conservés.
> - **Démonstration** : `php artisan payhub:demo` crée l'entreprise de démonstration, affiche `pk_test_`/`sk_test_` une seule fois, initie un paiement de 10 000 BIF puis le webhook PSP signé → `success`, frais 250, net 9 750, wallet crédité. Refusée hors `local`/`testing` sauf `--force` ; idempotente entre deux exécutions (aucun doublon d'entreprise, aucun double crédit). Testée par `tests/Feature/DemoCommandTest.php` (4 tests).
> - **Documentation** : `readme.md` (sections M4, kit Postman, cibles `make`, démonstration) et `payhub-api/README.md` mis à jour ; suite complète **179 tests / 1 509 assertions / 2 skips attendus**.

#### Critères de sortie (DoD)
- Sur une machine vierge avec Docker : `cp .env.example .env && docker compose up -d --build && docker compose exec app php artisan migrate --seed && docker compose exec app php artisan payhub:demo` produit un paiement `success` et un solde wallet cohérent.
- `/api/documentation` affiche tous les endpoints du MVP avec exemples de requêtes/réponses.

> 📄 Récapitulatif détaillé du jalon : [`Jalon-M4-recapitulatif.md`](Jalon-M4-recapitulatif.md). CI verte : run [`48045763333`](https://github.com/Mutimanwa/PayHub/actions/runs/48045763333).

---

### M5 — Console marchande (frontend Blade + Alpine) (6 jh) — ✅ **LIVRÉ**

**Objectif :** donner aux marchands une interface web complète pour exploiter l'API sans écrire de code : aucun domaine de l'API ne doit rester inaccessible depuis un écran.

#### Tâches
- [x] **Socle de la console**
  - Shell Blade (`console.layouts.{base,app}`) + Alpine.js (aucune SPA, aucun routeur client) ; assets compilés par **Vite/Tailwind 4** (`npm run build`, `public/build`).
  - Client JS (`resources/js/console/{api,format,store,resources}.js`) : **Bearer token en mémoire** (jamais `localStorage`), refresh token en `sessionStorage`, en-tête `X-Company-Id`, file d'attente d'un seul rafraîchissement concurrent, redirection vers `/console/login?expired=1` sur 401 non récupérable.
  - Enveloppe d'erreurs `{success,message,errors,request_id}` dépliée dans les toasts ; montants en **unités mineures + `*_formatted`** ; pagination `meta{current_page,last_page,per_page,total}`.
  - Permissions `permission:*` issues de `GET /auth/me` (`meta.permissions`, `meta.wildcard`) : entrées de navigation et boutons d'action masqués, 403 traité comme un refus explicite.
  - 19 routes `GET` uniquement (`routes/web.php`, préfixe `/console`, middleware `ConsoleShell` : `X-Frame-Options: DENY`, `nosniff`, `no-store`) ; désactivation par `PAYHUB_CONSOLE_ENABLED=false`.
- [x] **Écrans livrés (19)**
  - Authentification : `login`, `register` (onboarding marchand), `mot-de-passe-oublie`.
  - Pilotage : tableau de bord (volumes, taux de succès, dernières transactions, alertes fraude).
  - Encaissement : paiements (filtres, stats, création, annulation) + détail paiement (remboursements liés, actions) ; remboursements ; abonnements & factures.
  - Finance : portefeuille multi-devises (+ transactions, gel/dégel) ; grand livre (+ balance, annulation d'écriture) ; rapports (tableau de bord, résumés journaliers, génération/export CSV-JSON, purge de cache).
  - Développement : clés API (création, rotation, révocation, secret affiché une seule fois) ; webhooks (endpoints, activation, livraisons, rejeu) ; fournisseurs & frais (activation, fournisseur par défaut, test de santé, simulateur de frais).
  - Organisation : équipe & rôles (membres, blocage, invitations, matrice des permissions) ; notifications (journal, rejeu, modèles) ; journal d'audit (filtres, actions critiques, export) ; paramètres entreprise ; profil (mot de passe, entreprises accessibles, déconnexion).

#### Critères de sortie (DoD)
- ✅ Les 19 écrans rendent `200` sans erreur Blade, sans secret ni jeton dans le HTML.
- ✅ Chaque écran appelle les endpoints attendus (`/company/{id}` renseigné, jamais `null`) et initialise Alpine sans erreur.
- ✅ CI verte (Pint, PHPStan 5, tests SQLite + MySQL, garde-fou routes).

> 📄 Récapitulatif détaillé du jalon : [`Jalon-M5-recapitulatif.md`](Jalon-M5-recapitulatif.md). CI verte : run [`48094188759`](https://github.com/Mutimanwa/PayHub/actions/runs/48094188759).

---

### M6 — Mise en staging, production & exploitation (5 jh)

**Objectif :** exploiter PayHub en staging puis ouvrir un pilote production maîtrisé avec 1 à 3 marchands.

#### Tâches
- [ ] **Environnements & secrets**
  - `local` (dev) → `staging` (sous-domaine `api-staging.<domaine>`, clés PSP **sandbox**, marchands pilotes) → `production` (`api.<domaine>`).
  - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, HTTPS obligatoire + HSTS.
  - Secrets injectés par le gestionnaire de secrets de l'hébergeur (jamais dans Git ni dans l'image Docker). Rotation documentée de `APP_KEY` (attention : `APP_KEY` chiffre `provider_credentials` → **sauvegarder `APP_KEY` dans un coffre-fort** ; sa perte rend les credentials PSP illisibles).
  - `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis` (ou `cookie`), `MAIL_MAILER=smtp`/API transactionnel (Brevo, Mailgun, SES…).
- [ ] **Runtime de production**
  - Remplacer `php artisan serve` par **Nginx + PHP-FPM 8.3** (ou image **FrankenPHP / Laravel Octane** après validation de l'absence d'état statique).
  - Superviser les workers avec **Supervisor** / systemd (ou **Laravel Horizon** pour monitorer Redis queues) : minimum 2 workers `high,webhooks,default` avec `--max-jobs=1000 --max-time=3600`.
  - Cron système unique : `* * * * * php /var/www/html/artisan schedule:run >> /dev/null 2>&1`.
  - Optimisations au déploiement :
    ```bash
    composer install --no-dev --prefer-dist --optimize-autoloader
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    ```
- [ ] **Durcissement & conformité**
  - Rate limiting global (`api`), par IP sur `auth/*`, par clé API (`api_keys.rate_limit`).
  - CORS restreint aux origines connues (checkout hébergé / console marchande) — **pas de `*` avec credentials**.
  - Masquage des données personnelles dans les logs (`customer_email`, `customer_phone`, IP tronquée selon politique de rétention) ; **ne jamais transiter par des données de carte brutes** (utiliser des pages hébergées / tokens PSP pour rester hors périmètre PCI-DSS lourd).
  - Sauvegardes MySQL quotidiennes chiffrées hors site + binlogs (PITR) ; **effectuer un test de restauration réel** avant Go-Live.
  - Journal d'audit en écriture seule (pas d'`update`/`delete` applicatif sur `audit_logs`).
- [ ] **Observabilité & alertes**
  - Logs JSON structurés incluant `request_id` (propagé via `X-Request-Id`), `company_id`, `payment_uuid`, `provider`.
  - Suivi des erreurs : **Sentry** (ou Flare/Bugsnag).
  - Endpoint `/up` étendu (DB, Redis, espace disque, écriture storage).
  - Alertes critiques : jobs en échec dans `failed_jobs`, taille de queue `webhooks` > seuil, taux d'échec PSP anormal, latence P95 > 2 s, certificat TLS < 15 jours.
- [ ] **Réconciliation financière & Runbook**
  - Commande quotidienne `payhub:reconcile` :
    1. `wallets.balance` vs solde du compte ledger `merchant_available` (écart = 0 exigé) ;
    2. paiements `success` PayHub vs transactions réglées côté PSP ;
    3. paiements `processing` > 1 h sans webhook.
  - Rédiger `docs/RUNBOOK.md` : procédure de déploiement zero-downtime, rollback, `queue:restart`, rejeu de webhooks, réponse à incident PSP indisponible, rotation des clés.

#### Critères de sortie (DoD)
- La console marchande (M5) est servie en HTTPS derrière le même reverse proxy, avec `PAYHUB_CONSOLE_ENABLED=true` et `VITE_API_URL` pointant sur le domaine public.
- Checklist Go-Live (section 7) intégralement cochée.
- Test de restauration de sauvegarde réussi et chronométré.
- Paiement réel de faible montant (`sk_live`) effectué puis remboursé par un marchand pilote, avec réconciliation à 0 écart.

---

## 4. Planning indicatif & répartition

| Jalon | Contenu | Effort | Livrable tangible |
|---|---|---:|---|
| **M0** | Bootstrap, namespaces, routes API, migrations, factories/seeders, CI | 3 jh | `artisan` + `migrate:fresh --seed` + CI verte |
| **M1** | Sécurité, RBAC, TenantContext, guard `api-key`, anti-IDOR, signatures webhook | 5 jh | Suite de tests d'isolation multi-tenant verte |
| **M2** | `Money` entier, `lockForUpdate`, idempotence, ledger partie double | 5 jh | Tests de concurrence et d'équilibre comptable verts |
| **M3** | `PaymentGatewayInterface`, driver `fake` + 1 PSP réel sandbox, jobs webhooks, refunds | 10 jh | Paiement → webhook → wallet → webhook marchand → refund E2E |
| **M4** | OpenAPI, README, scripts, Docker Compose multi-services, kit Postman + démo | 4 jh | Onboarding dev / marchand en < 10 min |
| **M5** | Console marchande Blade + Alpine : 19 écrans, Bearer en mémoire, permissions | 6 jh | Console complète sur tous les domaines de l'API |
| **M6** | Staging → Prod, workers/scheduler, sauvegardes, Sentry, réconciliation, runbook | 5 jh | Pilote production avec 1–3 marchands |
| **Total** | | **38 jh** | **~5 semaines à 2 devs / ~8 semaines en solo** |

**Parallélisation possible à 2 développeurs :**
- **Dev 1 (Core & Infra)** : M0 (bootstrap/CI/Docker) → M2 (Money/Wallet/Ledger) → M6 (Runtime/Observabilité).
- **Dev 2 (Sécurité & PSP)** : M0 (factories/seeders/tests) → M1 (Tenant/RBAC/API Keys) → M3 (Drivers PSP/Webhooks) → M4 (OpenAPI/Postman) → M5 (Console marchande).
- Dès le jour 1 : lancer en parallèle les démarches administratives pour obtenir les **accès sandbox Orange Money / Lumicash** (souvent le chemin critique externe).

---

## 5. Backlog technique initial (tickets M0 à M5 — soldés)

| Fichier / Dossier | Problème constaté | Correction attendue | Jalon |
|---|---|---|---|
| `routes/web.php` → `routes/api.php` | API montée dans le groupe `web` (CSRF 419, sessions, `/v1` au lieu de `/api/v1`) | Migrer vers `api.php` + `bootstrap/app.php` | M0 |
| `app/Application/Http/Controllers/Api/V1/Controllers/*` | Double segment `Controllers` dans le namespace | Remonter d'un niveau et aligner les `use` | M0 |
| `app/Application/Http/Controllers/Controller.php` | Classe de base absente sous ce namespace | Créer `Controller` abstraite (`AuthorizesRequests`) | M0 |
| `DeveloperAppController.php` vs `routes` | `DeveloperController` importé, inexistant | Unifier le nom de classe | M0 |
| `app/Application/Http/Requests/auth/*` | Dossier en minuscule vs namespace `Requests\Auth` | Renommer en `Auth` | M0 |
| `app/Shared/Enums/ApiKeyStatus.php` | Enum référencé mais absent | Créer `ACTIVE`/`REVOKED` + `isActive()` + cast modèle | M0 |
| `app/Application/Http/Kernel.php` | Héritage Laravel ≤10 ignoré par Laravel 12 | Supprimer et reporter les alias dans `bootstrap/app.php` | M0 |
| `bootstrap/providers.php` | `AuthServiceProvider` non chargé | L'enregistrer | M0 |
| `composer.json` | `spatie/laravel-permission` incompatible avec le RBAC maison | Retirer Spatie + middleware maison `permission` | M0/M1 |
| `database/migrations/...000004...` | `users.role_id` NOT NULL alors que `register()` insère `null` | Rendre nullable / déplacer vers `company_users` | M0 |
| `database/seeders/DatabaseSeeder.php` | Appelle `CustomerSeeder` inexistant ; `SuperAdminSeeder` vide | Créer `CustomerSeeder` et seeder admin piloté par env | M0 |
| `app/Domain/*/Models/*` | `Company::factory()` / `Payment::factory()` sans `HasFactory` | Ajouter `HasFactory` + factories dédiées | M0 |
| `RegisterRequest.php` / `AuthService.php` | Accepte `role_id` et `company_id` publiquement | Supprimer ces champs de l'inscription publique | M1 |
| `PaymentController.php` | `company_id` lu du body/query ; `findOrFail($id)` sans scope | Utiliser `TenantContext` + `BelongsToCompany` + `authorize()` | M1 |
| `CompanyPolicy.php` | `view()` autorise toute entreprise si permission globale | Exiger `company_users` appartenance ou `super_admin` plateforme | M1 |
| `VerifyWebhookSignatureMiddleware.php` | Accepte la requête si `!$secret` | Refus `401` par défaut + délégation au driver PSP | M1/M3 |
| `AuthService::verifyTwoFactor()` | Retourne toujours `true` | Désactiver les routes 2FA ou implémenter TOTP réel | M1 |
| `VerifyApiKeyMiddleware.php` | Non branché, `$action['permission']` jamais défini | Guard `api-key` + vérification des scopes sur le nom de route/middleware | M1 |
| `Wallet.php` / `WalletService.php` | Read-modify-write sans verrou + `float` | `lockForUpdate()` + entiers mineurs + unicité source | M2 |
| `PaymentEngineService.php` | Idempotence lève 422, pas d'index unique, appels PSP en TODO | `UNIQUE(company_id, idempotency_key)` + retour 200 + `ProviderManager` | M2/M3 |
| `LedgerService.php` | Non appelé par `WalletService`, simple entrée, `->get()` en mémoire | Partie double transactionnelle + agrégats SQL | M2 |
| `app/Application/Http/Controllers/*` | 0 annotation OpenAPI | Attributs `#[OA\...]` sur le MVP | M4 |
| `Dockerfile` / `docker-compose.yml` | `artisan serve`, secrets `root/root`, pas de worker/scheduler | Multi-stage + `app`/`queue`/`scheduler` + healthchecks | M4/M6 |

---

## 6. Procédures de mise en marche

> ✅ **État d'exécution (après M0–M3) :** le chargement des routes `/api/v1`, `migrate:fresh --seed`, `l5-swagger:generate` et la suite de tests (**172 tests / 1 459 assertions, 2 skips attendus**) fonctionnent sur SQLite et MySQL 8. Les paiements passent par `ProviderManager` → drivers `fake` / `stripe` (+ `orange-money`, `lumicash` en attente des accès sandbox partenaires, `503` explicite). Écart connu documenté : `DeveloperService` (`getSdks`) cite des SDK publics encore non publiés (M4).

### 6.1 Mode A — Démarrage local natif (Linux / macOS / WSL2)

**Prérequis :** PHP ≥ 8.2 (`ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `bcmath`), Composer 2, MySQL 8 (ou SQLite pour un essai rapide), Redis 7 (recommandé).

```bash
# 1. Entrer dans l'API et installer les dépendances
cd payhub-api
composer install

# 2. Configurer l'environnement
cp .env.example .env
php artisan key:generate

# Option essai rapide sans MySQL (dans .env) :
#   DB_CONNECTION=sqlite
#   DB_DATABASE=/chemin/absolu/payhub-api/database/database.sqlite
#   touch database/database.sqlite
# Option MySQL : créer la base `payhub` en utf8mb4_unicode_ci et renseigner DB_*.

# 3. Initialiser le schéma, les rôles, les PSP et les données de démo
php artisan migrate:fresh --seed

# 4. Générer la documentation OpenAPI
php artisan l5-swagger:generate

# 5. Lancer les processus (dans 3 terminaux distincts)
php artisan serve --host=0.0.0.0 --port=8000
php artisan queue:work --queue=high,webhooks,default --tries=3
php artisan schedule:work
```

**URLs utiles :**
- Santé : `GET http://localhost:8000/up`
- API v1 : `http://localhost:8000/api/v1`
- Swagger UI : `http://localhost:8000/api/documentation`
- Telescope (uniquement `local`) : `http://localhost:8000/telescope`

### 6.2 Mode B — Démarrage local avec Docker Compose (cible M4)

```bash
cd payhub-api
cp .env.example .env
# Renseigner DB_PASSWORD / REDIS si nécessaire dans .env (DB_HOST=db, REDIS_HOST=redis)

docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan l5-swagger:generate

# Démonstration de bout en bout (paiement sandbox + webhook + crédit wallet)
docker compose exec app php artisan payhub:demo

# Suivre les logs
docker compose logs -f app queue
```

### 6.3 Parcours de validation manuelle de l'API (`curl`)

```bash
BASE="http://localhost:8000/api/v1"

# 1. Inscription (sans role_id ni company_id !)
curl -sS -X POST "$BASE/auth/register" \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{
    "first_name": "Aline",
    "last_name": "Niyonzima",
    "email": "aline@example.bi",
    "password": "MotDePasseFort!2026",
    "password_confirmation": "MotDePasseFort!2026"
  }'

# 2. Connexion → récupérer access_token
TOKEN=$(curl -sS -X POST "$BASE/auth/login" \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"aline@example.bi","password":"MotDePasseFort!2026"}' | jq -r '.data.access_token // .access_token')

# 3. Vérifier l'utilisateur courant
curl -sS "$BASE/auth/me" -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"

# 4. (Après M1/M3) Créer une clé API test, configurer le PSP `fake`, puis créer un paiement
#    avec X-PUBLIC-KEY / X-SECRET-KEY et l'en-tête Idempotency-Key :
# curl -sS -X POST "$BASE/payments" \
#   -H "Accept: application/json" -H "Content-Type: application/json" \
#   -H "X-PUBLIC-KEY: pk_test_..." -H "X-SECRET-KEY: sk_test_..." \
#   -H "Idempotency-Key: $(uuidgen)" \
#   -d '{"amount": 10000, "currency": "BIF", "customer_phone": "+25779000000"}'
```

> **Contrat actuel (depuis M1 & M2) :** `company_id` n'est **jamais** requis dans le corps (il est résolu par le guard `api-key` ou Sanctum + `X-Company-Id`). `amount` est un **entier strict en unités mineures** (`10000` BIF = 10 000 BIF ; `1050` USD = 10,50 USD) : les flottants (`100.0`), chaînes et `amount <= 0` renvoient `422`. `Idempotency-Key` est obligatoire : première requête → `201`, rejeu identique → `200` + `Idempotent-Replay: true`, même clé avec un autre payload → `409`. Le paiement exige un `CompanyProvider` actif dont le `mode` correspond à l'environnement de la clé (`test` ↔ `sandbox`, `live` ↔ `production`).

### 6.4 Mode C — Déploiement Staging / Production (cible M6)

```bash
# Exécuté par la pipeline CD sur la cible (après backup automatique)
php artisan down --retry=60 --refresh=15 --secret="<token-maintenance>"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan queue:restart
php artisan up
curl --fail https://api-staging.<domaine>/up
```

Pour du **zero-downtime** complet (recommandé dès le pilote) : déploiement par répertoires versionnés (type Deployer/Envoyer) + migrations rétrocompatibles (expand/contract), sans `artisan down`.

---

## 7. Checklist Go-Live (avant activation de `sk_live`)

### Code & Qualité
- [ ] CI verte sur la branche principale (Pint, Larastan ≥ 5, tests SQLite + MySQL 8).
- [ ] Couverture ≥ 80 % sur `Payment`, `Wallet`, `Ledger`, `Identity`.
- [ ] Zéro `TODO` sur le chemin de paiement/remboursement/webhook du MVP.
- [ ] Modules non finis (2FA, payouts, abonnements, fraude avancée) désactivés ou clairement marqués indisponibles.

### Sécurité
- [ ] `APP_DEBUG=false`, HTTPS + HSTS actifs, CORS restreint.
- [ ] Tests d'isolation inter-entreprises verts (aucun IDOR).
- [ ] Webhooks entrants sans secret ou mal signés rejetés (`401`) + anti-rejeu timestamp.
- [ ] Aucune donnée de carte brute ni secret en clair dans les logs (`api_requests`, `provider_logs`, Telescope désactivé en prod).
- [ ] Rate limiting testé (`429`) sur `auth/*` et sur les clés API.
- [ ] `APP_KEY` sauvegardée dans un coffre-fort hors du serveur.

### Finance
- [ ] Montants entiers en unités mineures (BIF/USD/EUR testés), zéro `float`.
- [ ] Verrous `FOR UPDATE` testés sous requêtes concurrentes.
- [ ] Ledger en partie double équilibré (`SUM(debit) = SUM(credit)`) sur paiement, frais, remboursement.
- [ ] Idempotence testée (double `POST /payments`, double webhook PSP).
- [ ] Job de réconciliation quotidienne actif avec alerte en cas d'écart ≠ 0.

### Exploitation
- [ ] Workers `queue:work` / Horizon et `schedule:run` supervisés avec redémarrage automatique.
- [ ] Sauvegarde automatique + **restauration testée** documentée.
- [ ] Sentry + alertes files d'attente / webhooks en échec opérationnels.
- [ ] `docs/RUNBOOK.md` validé (incident PSP, rejeu webhook, rollback, rotation clés).
- [ ] Mentions légales, politique de rétention des logs/PII et contrats PSP signés.

---

## 8. Risques majeurs & parades

| Risque | Impact | Parade |
|---|---|---|
| Délais d'obtention des accès sandbox Orange Money / Lumicash | Bloque M3 sur les PSP locaux | Lancer les demandes dès J1 ; valider toute la chaîne avec le driver `fake` + Stripe sandbox en attendant |
| Perte ou rotation sauvage de `APP_KEY` | Credentials PSP illisibles (`encrypted` casts) | Coffre-fort de secrets + procédure de ré-encryptage contrôlée ; sauvegarde hors site |
| Double crédit lors d'un webhook rejoué / concurrentiel | Perte financière directe | `lockForUpdate()` + unicité `(payment_id, type)` + idempotence `confirmPayment` (M2) + réconciliation (M6) |
| Réutilisation de `php artisan serve` en production | Indisponibilité / fuite mémoire sous charge | PHP-FPM + Nginx ou FrankenPHP derrière reverse proxy, workers supervisés (M6) |
| Divergence documentation ↔ code | Intégrations marchands cassées | Validation OpenAPI en CI + tests Feature alignés sur `/api/v1` (M0/M4) |
