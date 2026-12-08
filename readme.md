# PayHub — Passerelle de paiement unifiée (API Laravel 12)

PayHub est une API REST **multi-tenant** qui permet à des entreprises (marchands, plateformes SaaS) d'accepter des paiements via plusieurs prestataires de paiement (Mobile Money — Lumicash, Ecocash, Orange Money, M-Pesa, MTN — et PSP internationaux comme Stripe) derrière **une seule API**, avec clés d'API par environnement, webhooks, portefeuille marchand, remboursements, frais et piste d'audit.

> **État du projet** : **M0 (socle & CI)**, **M1 (sécurité, RBAC & isolation multi-tenant)**, **M2 (montants entiers, wallet atomique, ledger en partie double & idempotence)**, **M3 (moteur de paiement de bout en bout, drivers PSP, webhooks entrants/sortants, remboursements PSP & tâches planifiées)**, **M4 (OpenAPI complet, kit Postman, Makefile & démonstration sandbox)** et **M5 (console marchande Blade + Alpine, 19 écrans, Bearer en mémoire)** sont **livrés et vérifiés** (suite PHPUnit complète verte sur SQLite et MySQL 8.0, Pint + PHPStan niv. 5 à 0 erreur, couverture ≥ 80 % sur `Domain/{Payment,Wallet,Ledger,Identity}`, 75 opérations documentées et vérifiées par contrat). Prochain jalon : **M6** (staging → production & exploitation), selon [`docs/Plan-de-correction-et-mise-en-marche.md`](docs/Plan-de-correction-et-mise-en-marche.md). **Ne pas brancher de fonds réels en production avant la clôture de M6.**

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
- [Montants, wallet, ledger & idempotence (M2)](#montants-wallet-ledger--idempotence-m2)
- [Moteur de paiement & intégrations PSP (M3)](#moteur-de-paiement--intégrations-psp-m3)
- [Documentation OpenAPI, DX & démonstration (M4)](#documentation-openapi-dx--démonstration-m4)
- [Console marchande (M5)](#console-marchande-m5)
- [Guide d'installation](docs/Guide-installation.md)
- [Qualité, tests et CI](#qualité-tests-et-ci)
- [Commandes utiles](#commandes-utiles)
- [Initialisation (seeders) & sécurité](#initialisation-seeders--sécurité)
- [Structure du dépôt](#structure-du-dépôt)

---

## Périmètre fonctionnel

| Domaine | Endpoints `/api/v1` | État |
|---|---|---|
| Authentification & sessions | Inscription, connexion, rafraîchissement de jeton, déconnexion, mot de passe oublié/réinitialisé | **M1 ✅** — Sanctum + refresh token SHA-256 ; onboarding verrouillé (invitations HMAC, aucun `role_id` public) ; routes 2FA stub retirées |
| Clés API marchands | Création, rotation, révocation (`pk_test_*`/`sk_test_*`, `pk_live_*`/`sk_live_*`) | Opérationnel (secret hashé, affiché une seule fois) |
| Entreprises & RBAC | Entreprises, membres (`company_users`), rôles & permissions maison | **M1 ✅** — `TenantContext` + `company_users` (source de vérité), `X-Company-Id`, Global Scope `BelongsToCompany` (39 modèles), anti-IDOR testé |
| Fournisseurs (PSP) | Référentiel PSP, identifiants chiffrés par entreprise (`CompanyProvider`), sélection par défaut | **M3 ✅** — `ProviderManager` + drivers `fake` / `stripe` (`orange-money`, `lumicash` en attente d'accès sandbox, `503` explicite) ; credentials déchiffrés, jamais journalisés |
| Paiements | Création, traitement, confirmation, annulation, idempotence, historique des statuts | **M3 ✅** — Machine à états + montants entiers + idempotence `UNIQUE(company_id, idempotency_key)` (`201` / `200`+`Idempotent-Replay` / `409`) ; initiation via `ProviderManager` **hors transaction SQL**, gestion des issues indéterminées (`PROCESSING` + réconciliation) |
| Checkout & Payment Intents | Sessions de paiement hébergées, intentions de paiement | Socle opérationnel |
| Portefeuille & Ledger | Wallets par devise, gel/dégel, crédit/débit, écritures comptables | **M2 ✅** — Verrouillage pessimiste + gardes SQL atomiques + `CHECK` (jamais négatif, jamais d'entame du gelé) ; gel/dégel/capture ; partie double équilibrée dans la même transaction ; cycle complet remboursement & payout |
| Frais & Remboursements | Règles de frais, simulation, demandes et transitions de remboursement | **M3 ✅** — Frais unifiés (`% + fixe`, bornes `[min,max]`, `<= brut`, sélection entreprise/PSP/méthode/priorité) ; remboursement **exécuté chez le PSP** hors transaction (pré-contrôle des fonds → `422`, indéterminé → `PROCESSING`), wallet + ledger contrepassés au succès |
| Webhooks | Entrants PSP (`verify.webhook`) et sortants marchands (`merchant_webhook_*`) | **M3 ✅** — Entrants fail-closed (HMAC ±300 s, `UNIQUE(provider_id, external_event_id)`, `200` sync / `202` async via `ProcessProviderWebhook`) ; sortants signés `X-PayHub-Signature: t=…,v1=…`, 5 tentatives à backoff exponentiel, revendication atomique anti-double livraison, rejeu manuel `POST /webhooks/deliveries/{id}/retry` |
| Reporting & Audit | Tableaux de bord marchand et plateforme, rapports mis en cache (`report_cache`), résumés journaliers, `audit_logs` append-only | Requêtes portables SQLite / MySQL 8 / PostgreSQL |
| Exploitation | Commandes & tâches planifiées (`payhub:*`), notifications email en queue | **M3 ✅** — Expiration, réconciliation PSP, reprise des webhooks, purge des journaux, simulation sandbox ; emails `payment.succeeded` / `payment.failed` / suspension sur file dédiée |
| Modules Lot 2 | Abonnements, split payments, fraude avancée, exports PDF, vrai TOTP 2FA, vrais payouts | Hors MVP critique (voir plan D5) |

L'API expose **189 routes versionnées** sous `/api/v1` (listables via `php artisan route:list --path=api/v1`).

---

## Architecture & décisions structurantes

Décisions validées (D1–D5 du plan) :

- **D1 — RBAC natif tenant-aware** : tables `roles`, `permissions`, `role_permissions` et liaison `company_users.role_id`. `spatie/laravel-permission` a été **retiré** (son cache global de permissions n'est pas isolé par tenant). Le contrôle d'accès passe par le middleware natif `permission:*` (`App\Application\Http\Middleware\CheckPermission`) et les Policies.
- **D2 — Deux modes d'authentification sans JWT** :
  - **Humains (back-office / SDK authentifié)** : **Laravel Sanctum** (`Authorization: Bearer <access_token>`) + en-tête `X-Company-Id` pour sélectionner le tenant parmi les membres de `company_users`.
  - **Serveurs marchands (intégration API)** : en-têtes **`X-PUBLIC-KEY`** + **`X-SECRET-KEY`** vérifiés par `VerifyApiKeyMiddleware` et le guard stateless `api-key`, qui résolvent directement l'entreprise marchande. `company_id` envoyé dans le corps d'une requête n'est jamais une source d'autorité.
- **D3 — Monnaie (M2 ✅)** : **aucun flottant monétaire**. Tous les montants sont des entiers `bigInteger` en unités mineures manipulés par le Value Object `App\Shared\Support\Money` (`bcmath`, exposant ISO : 0 pour `BIF`/`XOF`/`XAF`/`RWF`/`JPY`, 2 pour `EUR`/`USD`, 3 pour `BHD`/`KWD`). Taux de frais en `decimal(8,4)`. Règle `MinorAmount` sur toutes les requêtes ; ressources JSON exposant l'entier + `currency` + `*_formatted` ; agrégats toujours groupés par devise.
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
    ├── Database/         # SchemaCheckConstraints (CHECK portables SQLite / MySQL 8)
    ├── Enums/            # Enums PHP 8.2+ backed (statuts, actions d'audit, permissions, types)
    ├── Exceptions/       # InsufficientFunds, UnbalancedLedger, IdempotencyConflict, CurrencyMismatch, MoneyOverflow
    ├── Rules/            # MinorAmount (entier strict ≥ 0 en unités mineures)
    ├── Support/          # Money (bcmath), Currency (ISO 4217), IdempotencyHasher, SqlExpression, DateRange
    └── Tenancy/          # TenantContext, BelongsToCompany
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

## Montants, wallet, ledger & idempotence (M2)

### Unités mineures (convention Stripe)

Tous les montants envoyés ou reçus (`amount`, `fee`, `net_amount`, `balance`, `available_balance`, `frozen_amount`, `unit_price`…) sont des **entiers stricts en unités mineures** :

| Devise | Exposant ISO | Exemple `amount` | Signification |
|---|---:|---:|---|
| `BIF`, `XOF`, `XAF`, `RWF`, `JPY` | 0 | `10000` | 10 000 BIF |
| `EUR`, `USD` | 2 | `10000` | 100,00 EUR / USD |
| `BHD`, `KWD` | 3 | `10000` | 10,000 BHD / KWD |

- Les flottants (`100.0`, `10.5`), chaînes numériques (`"10000"`) et notations scientifiques (`1e4`) sont **rejetés en `422`** par `App\Shared\Rules\MinorAmount`.
- Chaque ressource monétaire renvoie l'entier brut, `currency` et `*_formatted` (ex. `"9 750 BIF"`, `"97,50 EUR"`).
- **Frais** : `fee = clamp(round_half_up(gross × % / 100) + fixed_minor, min_fee_minor, max_fee_minor)`, borné à `<= gross`. Ainsi `net_amount = gross - fee >= 0`.

### Idempotence de création de paiement

```bash
curl -i -X POST http://localhost:8000/api/v1/payments \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -H "X-PUBLIC-KEY: pk_test_..." -H "X-SECRET-KEY: sk_test_..." \
  -H "Idempotency-Key: 9b7d0c52-0f6b-4b1e-9c2a-7f8e9a0b1c2d" \
  -d '{"amount": 10000, "currency": "BIF", "customer_phone": "+25779000000"}'
```

| Situation (même entreprise + même `Idempotency-Key`) | Réponse |
|---|---|
| Première requête | `201 Created` |
| Rejeu avec **exactement le même payload** normalisé (SHA-256) | `200 OK` + en-tête `Idempotent-Replay: true` (même paiement, aucun doublon, sûr sous concurrence) |
| Réutilisation de la clé avec un **payload différent** (montant, client…) | `409 Conflict` |

### Garanties Wallet & Grand Livre

- **Wallet atomique** : verrou `SELECT … FOR UPDATE`, garde SQL `balance - frozen_amount >= montant` (aucun débit ne peut rendre le solde négatif ni entamer les fonds gelés), contraintes `CHECK` en base et unicité `(source_type, source_id, type)` sur `wallet_transactions`.
- **Partie double obligatoire** : chaque mouvement wallet et son écriture `LedgerService::postTransaction()` partagent la même `DB::transaction`. Si `SUM(debit_minor) !== SUM(credit_minor)` par devise, **tout est annulé** (comptes, écritures et solde wallet).
- **Exemples d'écritures** :
  - Paiement de 10 000 BIF (frais 250) : `D psp_clearing:{providerId} 10 000` / `C merchant_available:{walletId} 9 750` / `C gateway_fees_revenue 250`.
  - Remboursement de 10 000 BIF : `D merchant_available 10 000` / `C psp_clearing 10 000` (débite réellement le marchand).
  - Payout de 4 000 BIF : gel `D merchant_available / C merchant_frozen` → décaissement `D payout_settlement / C psp_clearing` → capture `D merchant_frozen / C payout_settlement` (`payout_settlement` revient à 0).

---

### Format de réponse & traçabilité

Chaque réponse API porte un en-tête **`X-Request-Id`** (repris si fourni par le client, sinon généré), journalisé avec la latence et le code HTTP. Les erreurs serveur (HTTP ≥ 500) alimentent `api_requests` et `audit_logs` (`API_ERROR`).

---

## Moteur de paiement & intégrations PSP (M3)

### Cycle de vie d'un paiement

`POST /api/v1/payments` (clé API) → `PaymentEngineService::createPayment()` persiste le paiement (`CREATED`/`PENDING`) **puis** appelle le PSP **hors de toute transaction SQL** (`ProviderManager` → driver) :

| Résultat du PSP | Effet |
|---|---|
| Succès synchrone | `SUCCESS`, wallet crédité du **net de frais**, ledger équilibré, `PaymentSucceeded` émis |
| Paiement asynchrone attendu | `PROCESSING` (+ `payment_url` / instruction USSD) ; la confirmation arrive par webhook signé ou `payhub:reconcile-payments` |
| Refus explicite | `FAILED` + `PaymentFailed` (aucun mouvement de fonds) |
| Issue **indéterminée** (timeout, 5xx, corps illisible) | `PROCESSING` conservé, aucun débit, réconciliation planifiée — jamais de double crédit |

Garde-fous : aucun appel HTTP dans une transaction ouverte (`Transactions::assertNoneOpen()` vérifié par test), jetons/secrets PSP systématiquement masqués (`SecretRedactor`) dans `provider_logs` et les messages d'erreur.

### Drivers disponibles

| Driver (`provider.slug`) | Usage | Statut |
|---|---|---|
| `fake` | Sandbox de bout en bout (URL de paiement, USSD, refus, délais, remboursements, webhooks HMAC) | ✅ actif, réservé à `local`/`testing` |
| `stripe` | Cartes via Checkout/PaymentIntent, signature `Stripe-Signature` (±300 s) | ✅ implémenté (test d'intégration sandbox marqué `@group external`) |
| `orange-money`, `lumicash` | Mobile Money local | Contrat implémenté, renvoie `503` explicite tant que les accès sandbox partenaires ne sont pas obtenus |

Configuration par site : `POST /api/v1/providers/configure` (identifiants chiffrés `encrypted`, `webhook_secret`, `is_default`). Sélection : PSP configuré et actif demandé, sinon PSP par défaut de l'entreprise, sinon `fake` en environnement de test.

### Webhooks sortants marchands

```http
POST https://marchand.example/webhooks/payhub
X-PayHub-Signature: t=1765000000,v1=5f0c…        # HMAC-SHA256 de "{t}.{corps_brut}"
X-PayHub-Event: payment.succeeded
X-PayHub-Delivery: 6f1e…
User-Agent: PayHub-Webhooks/1.0
```
Corps : `{"id":"evt_<ulid>","event":"payment.succeeded","created_at":"…","environment":"test","data":{…},"payment_id":"…"}` — 5 tentatives à backoff exponentiel (`60, 300, 900, 3600, 21600` s, timeout 10 s), code et corps tronqué persistés, revendication atomique empêchant toute double livraison, rejeu manuel `POST /api/v1/webhooks/deliveries/{id}/retry`.

### Exploitation

| Commande | Rôle | Planification |
|---|---|---|
| `payhub:expire-payments --grace=…` | Expire paiements, sessions checkout et intentions dépassés | toutes les 5 min |
| `payhub:reconcile-payments --older-than=… --health` | Interroge le PSP pour les `PROCESSING` anciens, solde ou met à jour | toutes les 15 min |
| `payhub:retry-webhooks` | Reprend les livraisons marchandes mûres, les webhooks PSP bloqués et les emails en échec | toutes les minutes |
| `payhub:cleanup-logs --days=30` | Purge `api_requests` et `provider_logs` (audit append-only préservé) | quotidien |
| `payhub:simulate-webhook` | Déclenche un webhook `fake` signé (sandbox locale) | manuel |

Toutes les tâches utilisent `withoutOverlapping()` + `onOneServer()`.

---

## Documentation OpenAPI, DX & démonstration (M4)

### Contrat OpenAPI vérifié

- Spécification générée depuis les annotations PHP 8 (`#[OA\…]`) et publiée dans `payhub-api/storage/api-docs/api-docs.json` : **75 chemins / 98 opérations**.
- `payhub-api/app/Application/Http/OpenApi/MvpEndpoints.php` documente les 75 opérations du MVP (authentification, clés API, paiements, remboursements, portefeuille, grand livre, webhooks, fournisseurs & frais, entreprises).
- `OpenApiContractTest` (4 tests) garantit **bidirectionnellement** le contrat :
  1. aucune opération documentée ne pointe vers une route inexistante ;
  2. chaque route du MVP est documentée ;
  3. toutes les références `#/components/…` sont résolues et les schémas de sécurité (`bearerAuth`, `apiKeyAuth`, `apiSecretAuth`) présents ;
  4. le kit Postman versionné est exactement la sortie du générateur.
- La CI régénère la documentation, exige ≥ 75 chemins et échoue si `php scripts/postman-collection.php --check` détecte une désynchronisation.
- Documentation interactive en local : `php artisan serve` puis `/api/documentation` (`L5_SWAGGER_GENERATE_ALWAYS=false` en production).

### Kit d'essai Postman

`docs/postman/` contient une collection et deux environnements **générés** (donc toujours alignés sur l'API) :

| Fichier | Contenu |
|---|---|
| `payhub-api.postman_collection.json` | 98 requêtes réparties en 9 dossiers ; en-têtes d'authentification et `Idempotency-Key` pré-renseignés |
| `payhub-local.postman_environment.json` | `base_url=http://localhost:8000`, `access_token`, `company_id`, `public_key`, `secret_key` |
| `payhub-staging.postman_environment.json` | `base_url` de staging |

Régénération : `php artisan l5-swagger:generate && php scripts/postman-collection.php`.

### Démarrage en moins de 10 minutes

```bash
cd payhub-api
make setup     # dépendances, .env, APP_KEY, SQLite + migrations + seeders
make demo      # entreprise, clés pk_test_/sk_test_, paiement, webhook signé, wallet crédité
make serve     # http://localhost:8000/api/v1 (+ /api/documentation)
```

Ou en Docker (API + worker + scheduler + MySQL 8 + Redis) : `make up`, journaux avec `make logs`.

| Cible `make` | Rôle |
|---|---|
| `setup` / `migrate` / `seed` | Installation reproductible, migrations, référentiels |
| `serve` | Serveur de développement (`0.0.0.0:8000`) |
| `test` / `test-filter ARGS=…` | Suite PHPUnit hors-ligne (SQLite `:memory:`) |
| `lint` / `stan` / `check` | Pint, PHPStan niveau 5, puis suite complète |
| `openapi` | Régénère `storage/api-docs/api-docs.json` |
| `demo` | Démonstration sandbox de bout en bout |
| `up` / `down` / `logs` | Stack Docker Compose |

### Démonstration sandbox (`php artisan payhub:demo`)

Enchaîne sans réseau : entreprise de démonstration → clés `pk_test_`/`sk_test_` affichées une seule fois → paiement (10 000 BIF par défaut) → webhook PSP signé (HMAC ±300 s) → crédit du wallet **net de frais** (9 750 BIF, frais 250).

- refusée hors `local`/`testing` sans `--force` ;
- active le PSP `fake` s'il est livré inactif ;
- traitement synchrone pour montrer immédiatement le crédit (`queue.default=sync`).

---

## Console marchande (M5)

Les marchands disposent d'une **console web complète** servie par la même application : Blade rend les coquilles, Alpine.js charge les données depuis `/api/v1` avec un **Bearer token gardé en mémoire** (refresh token en `sessionStorage`). Aucun serveur Node n'est nécessaire en production — seuls les assets sont compilés par Vite.

```bash
cd payhub-api
npm install && npm run build     # assets (public/build, non versionné)
php artisan serve                # http://localhost:8000/console
```

**19 écrans** couvrent tous les domaines de l'API : connexion / inscription / mot de passe oublié, tableau de bord, paiements (+ détail, création, annulation), remboursements, abonnements & factures, portefeuille (+ transactions, gel/dégel), grand livre (+ balance, annulation), rapports (génération et export CSV/JSON), clés API (rotation, révocation), webhooks (livraisons, rejeu), fournisseurs & frais (santé, simulateur), équipe & rôles (invitations, permissions), notifications, journal d'audit (export), paramètres entreprise et profil.

| Garantie | Implémentation |
|---|---|
| Aucun jeton persisté | Jeton d'accès en mémoire, refresh token en `sessionStorage`, un seul rafraîchissement concurrent |
| Isolation multi-tenant | En-tête `X-Company-Id`, bascule d'entreprise depuis le profil |
| Permissions | `GET /auth/me` → `meta.permissions` : entrées de navigation et boutons masqués, 403 explicite |
| Enveloppe d'erreurs | `{success, message, errors, request_id}` restituée dans les toasts |
| Montants | Entiers en unités mineures + `*_formatted` |
| Durcissement | Routes `GET` uniquement, `X-Frame-Options: DENY`, `Cache-Control: no-store`, aucun secret dans le HTML |

Variables : `PAYHUB_CONSOLE_ENABLED`, `VITE_API_URL`, `PAYHUB_SUPPORT_EMAIL` (voir [`docs/Guide-installation.md`](docs/Guide-installation.md#10-console-marchande-blade--alpine)). Détail du jalon : [`docs/Jalon-M5-recapitulatif.md`](docs/Jalon-M5-recapitulatif.md).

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

**État vérifié à la fin de M4** :
- `composer validate --strict` : valide (`composer.lock` régénéré sans Spatie, avec Larastan) ;
- `php artisan route:list --path=api/v1` : **189 routes**, aucune exception au boot ;
- `php artisan migrate:fresh --seed --force` (SQLite) : **OK** ; les 49 modèles de domaine pointent tous vers une table existante (vérifié par test automatisé) ;
- `vendor/bin/pint --test` : **OK** ;
- `vendor/bin/phpstan analyse` (niveau 5) : **0 erreur, 0 classe/méthode inconnue, aucune baseline** ;
- `php artisan test` : **179 tests / 1 509 assertions, 2 skips attendus** (authentification & onboarding M1, isolation multi-tenant, guard `api-key`, signatures webhooks entrantes, moteur de paiement & idempotence, `Money`/frais BIF & USD, concurrence wallet & contraintes `CHECK`, équilibre/rollback du ledger, cycle complet remboursements & payouts, **parcours E2E paiement → webhook PSP → wallet/ledger → webhook marchand → remboursements**, **drivers PSP et sécurité des secrets**, **commandes planifiées, jobs et files de webhook**, seeders, intégrité du schéma, reporting, checkout, intents, fraude, notifications, dashboard admin) ; les 2 skips sont le test d'intégration Stripe (`@group external`, sans credentials) et la course native 8 processus (indisponible sous PHP-WASM, exécutée sur les runners CI).

**Couverture mesurée (xdebug, `--coverage-text`)** : `Domain/Payment` **81,17 %**, `Domain/Wallet` **84,43 %**, `Domain/Ledger` **82,32 %**, `Domain/Identity` **80,94 %** — seuil de 80 % atteint sur les quatre domaines critiques.

La CI GitHub Actions ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) exécute sur chaque push/PR :
1. **Qualité & SQLite** : `composer validate --strict` → `pint --test` → `phpstan analyse` → `migrate:fresh --seed` + vérification des routes → **régénération OpenAPI (≥ 75 chemins) + kit Postman à jour** → `php artisan test` ;
2. **MySQL 8.0** : service `mysql:8.0` (`ONLY_FULL_GROUP_BY` actif par défaut) → `migrate:fresh --seed --force` → `php artisan test`.

---

## Commandes utiles

| Commande | Rôle |
|---|---|
| `php artisan route:list --path=api/v1` | Lister les 189 routes de l'API v1 |
| `php artisan migrate:fresh --seed` | Recréer la base (dev uniquement) et charger référentiels + démo locale |
| `php artisan payhub:expire-payments --grace=15 --limit=500` | Expirer paiements, sessions checkout et intentions dépassés |
| `php artisan payhub:reconcile-payments --older-than=15 --health` | Réconcilier les paiements `processing` avec le PSP (`fetchStatus`) |
| `php artisan payhub:retry-webhooks --limit=100` | Reprendre les livraisons marchandes, webhooks PSP et emails bloqués |
| `php artisan payhub:simulate-webhook {payment} --status=success` | Simuler un webhook PSP `fake` signé (sandbox locale) |
| `php artisan payhub:cleanup-logs --days=30` | Purger `api_requests` et `provider_logs` anciens (**préserve `audit_logs`**, append-only) |
| `php artisan payhub:test-data --count=10 --company=1` | Générer des paiements fictifs (**refusé hors `local`/`testing`**, utilise uniquement un `CompanyProvider` actif réel) |
| `php artisan schedule:list` | Voir les tâches planifiées (`routes/console.php`) |
| `php artisan queue:work --tries=3` | Traiter la file d'attente |
| `php artisan l5-swagger:generate` | Générer `storage/api-docs/api-docs.json` (socle OpenAPI présent, annotations complètes en M4) |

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
│   ├── Guide-installation.md                      # Installation dev / MySQL+Redis / Docker, production, dépannage
│   ├── Plan-de-correction-et-mise-en-marche.md   # Plan directeur D1–D5, jalons M0–M5, critères DoD et Go-Live
│   ├── Jalon-M3-recapitulatif.md                 # Livrables, preuves de recette et dette assumée du jalon M3
│   ├── Jalon-M4-recapitulatif.md                 # OpenAPI, kit Postman, DX et démonstration (M4)
│   ├── Jalon-M5-recapitulatif.md                 # Console marchande Blade + Alpine (M5)
│   └── postman/                                  # Collection + environnements générés depuis OpenAPI
├── payhub-api/                       # Application Laravel 12 (voir payhub-api/README.md)
│   ├── app/                          # Application / Domain / Shared
│   ├── bootstrap/                    # Configuration Laravel 12 (middlewares, providers, exceptions JSON)
│   ├── config/                       # auth.php (sanctum + guard api-key), payhub.php, ...
│   ├── database/                     # 11 migrations consolidées, factories, seeders
│   ├── docker/entrypoint.sh          # Entrée conteneur (vendor persistant, APP_KEY non destructive)
│   ├── routes/                       # api.php (189 routes v1), web.php, console.php (scheduler)
│   ├── scripts/install.sh            # Installeur local idempotent
│   ├── tests/                        # Feature & Unit (PHPUnit 11)
│   ├── Dockerfile                    # PHP 8.3-cli + pdo_mysql/pgsql, bcmath, intl, gd, redis
│   ├── docker-compose.yml            # Stack locale complète avec healthchecks
│   └── phpstan.neon.dist             # Larastan niveau 5
└── readme.md                         # Ce document
```
