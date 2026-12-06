# PayHub — Passerelle de paiement unifiée (API Laravel 12)

PayHub est une API REST **multi-tenant** qui permet à des entreprises (marchands, plateformes SaaS) d'accepter des paiements via plusieurs prestataires de paiement (Mobile Money — Lumicash, Ecocash, Orange Money, M-Pesa, MTN — et PSP internationaux comme Stripe) derrière **une seule API**, avec clés d'API par environnement, webhooks, portefeuille marchand, remboursements, frais et piste d'audit.

> **État du projet** : le socle technique (**M0 — Socle & exécution**) est stabilisé et vérifié. Le durcissement sécurité/tenancy (**M1**), la représentation monétaire en unités mineures (**M2**), les drivers PSP réels et files de webhooks (**M3**), l'observabilité (**M4**) et la documentation OpenAPI (**M5**) suivent la feuille de route détaillée dans [`docs/Plan-de-correction-et-mise-en-marche.md`](docs/Plan-de-correction-et-mise-en-marche.md). **Ne pas brancher de fonds réels en production avant la clôture de M1 à M3.**

---

## Sommaire

- [Périmètre fonctionnel](#périmètre-fonctionnel)
- [Architecture & décisions structurantes](#architecture--décisions-structurantes)
- [Prérequis](#prérequis)
- [Démarrage rapide](#démarrage-rapide)
  - [Option A — SQLite (zéro service externe)](#option-a--sqlite-zéro-service-externe)
  - [Option B — MySQL 8 en local](#option-b--mysql-8-en-local)
  - [Option C — Docker Compose (API + worker + scheduler + MySQL 8 + Redis)](#option-c--docker-compose-api--worker--scheduler--mysql-8--redis)
- [Authentification & multi-tenancy](#authentification--multi-tenancy)
- [Qualité, tests et CI](#qualité-tests-et-ci)
- [Commandes utiles](#commandes-utiles)
- [Initialisation (seeders) & sécurité](#initialisation-seeders--sécurité)
- [Structure du dépôt](#structure-du-dépôt)

---

## Périmètre fonctionnel

| Domaine | Endpoints `/api/v1` | État |
|---|---|---|
| Authentification & sessions | Inscription, connexion, rafraîchissement de jeton, déconnexion, mot de passe oublié/réinitialisé | Socle opérationnel (Sanctum + refresh token hashé SHA-256). Durcissement inscription/2FA prévu en **M1** |
| Clés API marchands | Création, rotation, révocation (`pk_test_*`/`sk_test_*`, `pk_live_*`/`sk_live_*`) | Opérationnel (secret hashé, affiché une seule fois) |
| Entreprises & RBAC | Entreprises, membres (`company_users`), rôles & permissions maison | Socle opérationnel. Isolation stricte inter-tenants renforcée en **M1** |
| Fournisseurs (PSP) | Référentiel PSP, identifiants chiffrés par entreprise (`CompanyProvider`), sélection par défaut | Socle opérationnel ; appels PSP externes réels en **M3** |
| Paiements | Création, traitement, confirmation, annulation, idempotence, historique des statuts | Machine à états opérationnelle (`created → validating → pending → processing → success/failed/...`) ; montants en unités mineures en **M2** |
| Checkout & Payment Intents | Sessions de paiement hébergées, intentions de paiement | Socle opérationnel |
| Portefeuille & Ledger | Wallets par devise, gel/dégel, crédit/débit, écritures comptables | Opérations de base ; verrouillage pessimiste (`lockForUpdate`) et double écriture systématique en **M2** |
| Frais & Remboursements | Règles de frais, simulation, demandes et transitions de remboursement | Socle opérationnel ; exécution PSP réelle en **M3** |
| Webhooks | Entrants PSP (`verify.webhook`) et sortants marchands (`merchant_webhook_*`) | Modèles et signature présents ; files de retry asynchrones et rejet strict des signatures absentes en **M1/M3** |
| Reporting & Audit | Tableaux de bord marchand et plateforme, rapports mis en cache (`report_cache`), résumés journaliers, `audit_logs` append-only | Requêtes portables SQLite / MySQL 8 / PostgreSQL |
| Modules Lot 2 | Abonnements, split payments, fraude avancée, exports PDF, vrai TOTP 2FA, vrais payouts | Hors MVP critique (voir plan D5) |

L'API expose **188 routes versionnées** sous `/api/v1` (listables via `php artisan route:list --path=api/v1`).

---

## Architecture & décisions structurantes

Décisions validées (D1–D5 du plan) :

- **D1 — RBAC natif tenant-aware** : tables `roles`, `permissions`, `role_permissions` et liaison `company_users.role_id`. `spatie/laravel-permission` a été **retiré** (son cache global de permissions n'est pas isolé par tenant). Le contrôle d'accès passe par le middleware natif `permission:*` (`App\Application\Http\Middleware\CheckPermission`) et les Policies.
- **D2 — Deux modes d'authentification sans JWT** :
  - **Humains (back-office / SDK authentifié)** : **Laravel Sanctum** (`Authorization: Bearer <access_token>`) + en-tête `X-Company-Id` pour sélectionner le tenant parmi les membres de `company_users`.
  - **Serveurs marchands (intégration API)** : en-têtes **`X-PUBLIC-KEY`** + **`X-SECRET-KEY`** vérifiés par `VerifyApiKeyMiddleware` et le guard stateless `api-key`, qui résolvent directement l'entreprise marchande. `company_id` envoyé dans le corps d'une requête n'est jamais une source d'autorité.
- **D3 — Monnaie (M2)** : cible = entiers en unités mineures (`bigInteger` + `bcmath`, exposant 0 pour BIF, 2 pour EUR/USD). En M0, les colonnes historiques `decimal` restent en place et les lectures PDO `string` sont explicitement converties là où l'API historique attend des nombres.
- **D4 — Schéma consolidé** : 11 migrations Laravel ordonnées (`0001_01_01_*` puis `2026_07_29_000003` à `000010`), colonnes `string(...)` plutôt que `ENUM` SQL natif, dumps `database/*.sql` supprimés. SQL d'agrégation portable via `App\Shared\Support\SqlExpression`.
- **D5 — Périmètre** : priorité au chemin critique d'encaissement (Auth → Clés API → PSP → Paiement → Webhook → Wallet/Ledger → Frais/Remboursement → OpenAPI) avant les modules secondaires.

Organisation du code (`payhub-api/app/`) :

```text
app/
├── Application/          # Couche HTTP & entrées : Controllers, FormRequests, Resources, Middleware, Policies/Providers, Console, Listeners
├── Domain/               # 19 modules métier (Payment, Identity, Merchant, Provider, Wallet, Ledger, Refund, Payout, Fee, Webhook, Notification, Reporting, Audit, Fraud, Checkout, PaymentIntent, Subscription, Developer, AdminDashboard)
│   └── <Module>/
│       ├── Models/       # Modèles Eloquent typés (relations génériques @return BelongsTo<...>, casts datetime/enum)
│       ├── Services/     # Logique applicative transactionnelle
│       ├── Repositories/ # Requêtes persistantes et agrégations
│       └── Policies/     # Autorisations
└── Shared/
    ├── Enums/            # Enums PHP 8.2+ backed (statuts, actions d'audit, permissions, types)
    └── Support/          # SqlExpression (SQLite/MySQL/PostgreSQL), DateRange
```

---

## Prérequis

- **PHP 8.2+** (8.3 recommandé) avec extensions : `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `intl`, `mbstring`, `openssl`, `pcre`, `pdo` (`pdo_sqlite` et/ou `pdo_mysql`/`pdo_pgsql`), `session`, `tokenizer`, `xml`, `zip`.
- **Composer 2.x**.
- **MySQL 8.0+** (recommandé en production et pour les verrous transactionnels) ou **SQLite 3** (développement rapide et tests).
- *Optionnel* : Redis 7 (cache et files d'attente en production), Docker + Docker Compose v2.
- **Node.js n'est pas requis** : PayHub est une API JSON sans front-end compilé (les fichiers Vite/Tailwind hérités du squelette ne sont pas nécessaires à l'exécution de l'API).

---

## Démarrage rapide

Toutes les commandes applicatives s'exécutent depuis **`payhub-api/`**.

### Option A — SQLite (zéro service externe)

```bash
cd payhub-api
composer install
cp .env.example .env
```

Modifiez la section base de données dans `.env` :

```dotenv
DB_CONNECTION=sqlite
DB_DATABASE=/chemin/absolu/vers/payhub-api/database/database.sqlite
```

Puis :

```bash
touch database/database.sqlite
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

L'API répond sur `http://localhost:8000/api/v1` (et `GET /` renvoie la version JSON du service).

### Option B — MySQL 8 en local

```bash
cd payhub-api
./scripts/install.sh
```

Le script vérifie PHP/extensions, installe les dépendances, crée `.env` si absent, génère `APP_KEY` **uniquement si elle est vide** (jamais d'écrasement destructif), puis lance `migrate --seed`. Utilisez `./scripts/install.sh --no-seed` pour ne pas exécuter les seeders. Assurez-vous que la base `payhub` existe dans MySQL et que `DB_USERNAME` / `DB_PASSWORD` dans `.env` correspondent à un utilisateur dédié (évitez `root`).

### Option C — Docker Compose (API + worker + scheduler + MySQL 8 + Redis)

```bash
cd payhub-api
docker compose up -d --build
```

Services démarrés :
- `app` : `http://localhost:8000` (migrations + seeders locaux automatiques au démarrage via `AUTO_MIGRATE=true`) ;
- `queue` : `queue:work --tries=3` ;
- `scheduler` : `schedule:work` (purge Sanctum quotidienne, purge des journaux techniques à 90 jours — `audit_logs` exclus —, purge hebdomadaire des jobs échoués) ;
- `db` : MySQL 8.0 avec utilisateur applicatif dédié `payhub` (mot de passe local surchargeable via `DB_PASSWORD`) et healthcheck ;
- `redis` : Redis 7 (AOF activé) avec healthcheck.

Outil optionnel (non démarré par défaut) : `docker compose --profile tools up -d` expose phpMyAdmin sur `http://localhost:8080`.

---

## Authentification & multi-tenancy

### 1. Compte utilisateur (Sanctum)

```http
POST /api/v1/auth/register
POST /api/v1/auth/login
POST /api/v1/auth/refresh        # public + throttle (échange le refresh_token contre un nouveau couple de jetons)
GET  /api/v1/auth/me             # Authorization: Bearer <token> (+ X-Company-Id)
POST /api/v1/auth/logout
```

`POST /auth/login` et `POST /auth/register` retournent `access_token`, `refresh_token` (64 caractères hexadécimaux, stocké uniquement en SHA-256) et `expires_in`.

**Onboarding sécurisé (M1)** :
- Sans `invitation_token`, `POST /auth/register` crée une nouvelle `Company` en statut **`pending`** (lecture/configuration seule, aucun paiement tant qu'un administrateur plateforme ne l'a pas activée via `POST /api/v1/companies/{company}/activate`) et rattache l'utilisateur dans `company_users` avec le rôle **`merchant_owner`**.
- Les champs `role_id`, `company_id`, `role`, `status` et `is_admin` sont **rejetés (`422`)** à l'inscription publique : aucune auto-élévation de privilèges possible.
- Pour rejoindre une entreprise existante, un membre habilité génère une invitation (`POST /api/v1/companies/{company}/invitations` avec `email` + `role_id` marchand). Le jeton retourné (HMAC-SHA256, usage unique, validité ≤ 72 h, lié à l'email invité) est passé en `invitation_token` lors de `POST /auth/register`.
- Sur les routes métier, `X-Company-Id` sélectionne l'entreprise courante parmi les rattachements `company_users` de l'utilisateur (automatique s'il n'en a qu'une) ; toute incohérence entre en-tête, URL et corps renvoie `403`. Les routes `/auth/2fa/*` sont désactivées tant qu'un vérificateur TOTP réel n'est pas branché (lot 2).

### 2. Serveur marchand (clés API)

```http
POST /api/v1/payments
X-PUBLIC-KEY: pk_test_...
X-SECRET-KEY: sk_test_...
Content-Type: application/json
```

- Les clés sont liées à une entreprise (`company_id`) et à un environnement (`sandbox` via `pk_test_`/`sk_test_`, ou `production` via `pk_live_`/`sk_live_`). Un paiement ne peut être initié que dans l'environnement exact de la clé utilisée et sur un fournisseur configuré dans le même mode.
- Le secret n'est jamais stocké en clair : hachage **bcrypt** (`Hash::check`) + 4 derniers caractères d'affichage (`secret_last_four`).
- Une clé API machine ne peut jamais créer/modifier des utilisateurs, d'autres clés API ou des applications OAuth (anti-persistance en cas de fuite d'une clé serveur).
- Quotas par défaut (`config/payhub.php`) : 100 req/min par clé API, 300 req/min par utilisateur, 120 req/min invité ; surcharge par clé via `api_keys.rate_limit`.

### 3. Webhooks PSP entrants

`POST /api/v1/webhooks/provider/{provider}` est **fail-closed** (`401` par défaut) :
- **Format générique HMAC-SHA256** : en-têtes `X-Webhook-Timestamp: <unix>` et `X-Webhook-Signature: sha256=<hex>`, calculés sur `"{timestamp}.{corps_brut_json}"` avec le `webhook_secret` de la configuration fournisseur de l'entreprise. Fenêtre anti-rejeu : **±300 s** (`WEBHOOK_INCOMING_TOLERANCE_SECONDS`).
- **Stripe** : en-tête `Stripe-Signature: t=<unix>,v1=<hex>` sur `"{t}.{corps_brut_json}"` (`payment_intent.succeeded`, `payment_intent.payment_failed`, `charge.refunded` normalisés).
- L'entreprise est authentifiée **par la clé secrète qui valide la signature**, jamais par `company_id` dans le corps. Toute cible (`company_id` ou paiement) appartenant à une autre entreprise ou initiée via un autre PSP est rejetée (`403`).
- **Idempotence** : contrainte `UNIQUE(provider_id, external_event_id)` (`id` / `event_id` du corps, ou empreinte SHA-256 du corps brut en secours). Un rejeu renvoie `200` avec `duplicate: true` sans retraiter le paiement.

### Format de réponse & traçabilité

Chaque réponse API porte un en-tête **`X-Request-Id`** (repris si fourni par le client, sinon généré), journalisé avec la latence et le code HTTP. Les erreurs serveur (HTTP ≥ 500) alimentent `api_requests` et `audit_logs` (`API_ERROR`).

---

## Qualité, tests et CI

```bash
cd payhub-api

# Style de code (Laravel Pint, preset laravel)
vendor/bin/pint            # corrige
vendor/bin/pint --test     # vérifie sans modifier (CI) — ou : composer lint

# Analyse statique Larastan / PHPStan 2 (niveau 5, zéro baseline)
vendor/bin/phpstan analyse --memory-limit=1G   # ou : composer analyse

# Tests (PHPUnit 11)
php artisan test
```

**État vérifié à la fin de M0** :
- `composer validate --strict` : valide (`composer.lock` régénéré sans Spatie, avec Larastan) ;
- `php artisan route:list --path=api/v1` : **188 routes**, aucune exception au boot ;
- `php artisan migrate:fresh --seed --force` (SQLite) : **OK** ; les 49 modèles de domaine pointent tous vers une table existante (vérifié par test automatisé) ;
- `vendor/bin/pint --test` : **OK** ;
- `vendor/bin/phpstan analyse` (niveau 5) : **0 erreur, 0 classe/méthode inconnue, aucune baseline** ;
- `php artisan test` : **52 tests / 268+ assertions** (authentification & refresh token, clés API, moteur de paiement & transitions d'état, seeders complets, intégrité du schéma, cache de rapports & agrégations portables, checkout, intents, fraude, webhooks, notifications, dashboard admin).

La CI GitHub Actions ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) exécute sur chaque push/PR :
1. **Qualité & SQLite** : `composer validate --strict` → `pint --test` → `phpstan analyse` → `migrate:fresh --seed` + vérification des routes → `php artisan test` ;
2. **MySQL 8.0** : service `mysql:8.0` (`ONLY_FULL_GROUP_BY` actif par défaut) → `migrate:fresh --seed --force` → `php artisan test`.

---

## Commandes utiles

| Commande | Rôle |
|---|---|
| `php artisan route:list --path=api/v1` | Lister les 188 routes de l'API v1 |
| `php artisan migrate:fresh --seed` | Recréer la base (dev uniquement) et charger référentiels + démo locale |
| `php artisan payhub:cleanup-logs --days=30` | Purger `api_requests` et `provider_logs` anciens (**préserve `audit_logs`**, append-only) |
| `php artisan payhub:test-data --count=10 --company=1` | Générer des paiements fictifs (**refusé hors `local`/`testing`**, utilise uniquement un `CompanyProvider` actif réel) |
| `php artisan schedule:list` | Voir les tâches planifiées (`routes/console.php`) |
| `php artisan queue:work --tries=3` | Traiter la file d'attente |

---

## Initialisation (seeders) & sécurité

`DatabaseSeeder` distingue deux ensembles :

1. **Référentiels (toujours exécutés, idempotents)** : `RolePermissionSeeder`, `SuperAdminSeeder`, `ProviderSeeder`, `PaymentMethodSeeder`.
2. **Données de démonstration** : exécutées **uniquement** si `APP_ENV=local`/`testing` **ou** `PAYHUB_SEED_DEMO=true` (via `config/payhub.php`, compatible `config:cache`). Ne jamais activer `PAYHUB_SEED_DEMO` en production.

Variables d'initialisation (`.env.example`) :

| Variable | Comportement |
|---|---|
| `PAYHUB_SUPERADMIN_EMAIL` / `PAYHUB_SUPERADMIN_PASSWORD` | En local/testing : défauts `admin@payhub.local` / `ChangeMe!LocalOnly2026` si absents. **En production/staging : aucun super-admin créé si ces variables sont vides.** |
| `PAYHUB_SEED_DEMO` | `false` par défaut dans `.env.example`. |
| `PAYHUB_DEMO_PASSWORD` | Mot de passe des comptes de démonstration locaux (aucun secret réel commité). |

Les identifiants PSP par entreprise (`provider_credentials`) sont stockés chiffrés (casts Eloquent `encrypted`) et exclus des réponses sérialisées (`$hidden`).

---

## Structure du dépôt

```text
.
├── .github/workflows/ci.yml          # Pipeline CI (Pint + PHPStan + SQLite + MySQL 8)
├── docs/
│   └── Plan-de-correction-et-mise-en-marche.md   # Plan directeur D1–D5, jalons M0–M5, critères DoD et Go-Live
├── payhub-api/                       # Application Laravel 12 (voir payhub-api/README.md)
│   ├── app/                          # Application / Domain / Shared
│   ├── bootstrap/                    # Configuration Laravel 12 (middlewares, providers, exceptions JSON)
│   ├── config/                       # auth.php (sanctum + guard api-key), payhub.php, ...
│   ├── database/                     # 11 migrations consolidées, factories, seeders
│   ├── docker/entrypoint.sh          # Entrée conteneur (vendor persistant, APP_KEY non destructive)
│   ├── routes/                       # api.php (188 routes v1), web.php, console.php (scheduler)
│   ├── scripts/install.sh            # Installeur local idempotent
│   ├── tests/                        # Feature & Unit (PHPUnit 11)
│   ├── Dockerfile                    # PHP 8.3-cli + pdo_mysql/pgsql, bcmath, intl, gd, redis
│   ├── docker-compose.yml            # Stack locale complète avec healthchecks
│   └── phpstan.neon.dist             # Larastan niveau 5
└── readme.md                         # Ce document
```
