# Guide d'installation — PayHub

> **Version couverte :** M0 → M4 (branche `arena/5dc99510-payhub`) · API Laravel 12 / PHP 8.2+ · 189 routes `/api/v1`.
> Ce guide s'adresse à trois publics : **poste de développement** (SQLite, zéro service externe), **stack Docker locale** (MySQL 8 + Redis + worker + scheduler) et **serveur** (staging/production).
> Pour la vision produit et les décisions d'architecture : [`readme.md`](../readme.md). Pour les jalons et la dette : [`Plan-de-correction-et-mise-en-marche.md`](Plan-de-correction-et-mise-en-marche.md).

---

## Sommaire

1. [Prérequis](#1-prérequis)
2. [Installation express (SQLite, 5 minutes)](#2-installation-express-sqlite-5-minutes)
3. [Installation native avec MySQL 8 & Redis](#3-installation-native-avec-mysql-8--redis)
4. [Installation Docker Compose](#4-installation-docker-compose)
5. [Configuration (`.env`)](#5-configuration-env)
6. [Base de données, seeders & comptes de démonstration](#6-base-de-données-seeders--comptes-de-démonstration)
7. [Démarrage, worker et planificateur](#7-démarrage-worker-et-planificateur)
8. [Vérification de l'installation](#8-vérification-de-linstallation)
9. [Premiers appels API de bout en bout](#9-premiers-appels-api-de-bout-en-bout)
10. [Console marchande (Blade + Alpine)](#10-console-marchande-blade--alpine)
11. [Mise en production (checklist)](#11-mise-en-production-checklist)
12. [Dépannage](#12-dépannage)
13. [Désinstallation / remise à zéro](#13-désinstallation--remise-à-zéro)

---

## 1. Prérequis

### 1.1 Versions minimales

| Outil | Version | Obligatoire | Remarque |
|---|---|---|---|
| PHP | **8.2** (CI et Docker : 8.3) | ✅ | Extensions ci-dessous |
| Composer | 2.x | ✅ | `composer install` |
| Base de données | SQLite 3 (dev) / **MySQL 8.0+** ou PostgreSQL 14+ | ✅ | MySQL 8 recommandé : contraintes `CHECK`, `ONLY_FULL_GROUP_BY` testés en CI |
| Node.js | **20+** (testé 22) | ⚠️ | Uniquement pour compiler les assets de la console (section 10) — l'API n'en a pas besoin |
| Redis | 7+ | Recommandé | Files d'attente webhooks en production (`QUEUE_CONNECTION=redis`) |
| Docker + Compose v2 | 24+ | Optionnel | Installation « tout-en-un » (section 4) |
| `make` | 3.8+ | Optionnel | Raccourcis : `make setup`, `make test`, … |

### 1.2 Extensions PHP

Obligatoires : `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `session`, `tokenizer`, `xml`, **`bcmath`** (calculs monétaires `Money`), `intl`, `zip`.
Recommandées : `pdo_mysql` (ou `pdo_pgsql` / `pdo_sqlite`), `gd` (exports PDF/images), `redis` (files), `pcntl` (workers).

```bash
# Debian / Ubuntu
sudo apt install -y php8.3-cli php8.3-{bcmath,curl,intl,mbstring,xml,zip,mysql,gd,redis} \
  composer sqlite3 unzip git make

# macOS (Homebrew)
brew install php@8.3 composer node redis

# Windows : WSL2 + Ubuntu (recommandé) ou Laragon/XAMPP avec PHP 8.2+ et extensions activées
```

Vérification :

```bash
php -v                       # >= 8.2
php -m | grep -E 'bcmath|intl|pdo|mbstring|zip'
composer --version
```

### 1.3 Arborescence du dépôt

```text
PayHub/
├── payhub-api/      # application Laravel (API /api/v1)
│   ├── app/ …       # Application / Domain / Shared
│   ├── database/    # migrations, factories, seeders
│   ├── docs → ../docs
│   └── Makefile
├── docs/            # plan, architecture, guides, kit Postman
└── .github/workflows/ci.yml
```

> ⚠️ Toutes les commandes `php artisan` s'exécutent **depuis `payhub-api/`**.

---

## 2. Installation express (SQLite, 5 minutes)

Aucun service externe : idéal pour découvrir l'API, lancer les tests ou développer le frontend.

```bash
git clone https://github.com/Mutimanwa/PayHub.git
cd PayHub/payhub-api

composer install                       # dépendances PHP
cp .env.example .env                   # configuration locale
php artisan key:generate               # APP_KEY (chiffrement des secrets PSP)

# SQLite : adapter .env
#   DB_CONNECTION=sqlite
#   DB_DATABASE=/chemin/absolu/vers/payhub-api/database/database.sqlite
touch database/database.sqlite

php artisan migrate --seed             # schéma + référentiels (+ démo si APP_ENV=local)
php artisan serve                      # http://localhost:8000
```

Avec le Makefile, tout se résume à :

```bash
cd payhub-api
make setup     # composer install + .env + APP_KEY + SQLite + migrations + seeders
make demo      # parcours sandbox complet : paiement → webhook → wallet crédité
make serve
```

> `php artisan migrate --seed` exige `APP_ENV=local` (ou `PAYHUB_SEED_DEMO=true`) pour charger les **données de démonstration** ; les référentiels (rôles, permissions, PSP, moyens de paiement) sont toujours créés.

**Sortie attendue de `make demo` :**

```text
1. Entreprise de démonstration : Démo PayHub (id 7)
2. Clés API (affichées une seule fois) :
   X-PUBLIC-KEY: pk_test_…
   X-SECRET-KEY: sk_test_…
3. Paiement pay_… créé puis initié : statut pending
Webhook payment.succeeded #21 accepté — statut file: processed | paiement pay_… : success

4. Après webhook : statut success · brut 10000 · frais 250 · net 9750 BIF
5. Wallet BIF : solde 9750, dont 0 gelé(s)
```

---

## 3. Installation native avec MySQL 8 & Redis

### 3.1 Base de données

```sql
CREATE DATABASE payhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'payhub'@'localhost' IDENTIFIED BY 'mot_de_passe_fort';
GRANT ALL PRIVILEGES ON payhub.* TO 'payhub'@'localhost';
FLUSH PRIVILEGES;
```

Vérifier que `ONLY_FULL_GROUP_BY` reste **actif** (SQL de reporting conforme) :

```sql
SELECT @@sql_mode;   -- doit contenir ONLY_FULL_GROUP_BY
```

### 3.2 Application

```bash
cd payhub-api
composer install
cp .env.example .env
php artisan key:generate
```

Renseigner `.env` (voir section 5), puis :

```bash
php artisan migrate --seed
php artisan route:list --path=api/v1 | tail -n 3     # 189 routes attendues
```

### 3.3 Redis (files, cache, sessions)

```bash
sudo systemctl enable --now redis-server
redis-cli ping      # PONG
```

`.env` :

```dotenv
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_CLIENT=phpredis   # ou predis si l'extension n'est pas installée
```

---

## 4. Installation Docker Compose

La stack fournit **app** (HTTP), **queue** (travaux), **scheduler** (tâches planifiées), **MySQL 8**, **Redis** et un **phpMyAdmin** optionnel.

```bash
cd payhub-api
cp .env.example .env
# Renseigner au minimum DB_PASSWORD et, si vous quittez le local, PAYHUB_SUPERADMIN_*.
docker compose up -d --build
docker compose ps                     # app, queue, scheduler, db, redis « healthy »
docker compose exec app php artisan migrate --seed --force
docker compose exec app php artisan payhub:demo
```

| Service | Rôle | Commande |
|---|---|---|
| `app` | API HTTP sur `http://localhost:8000` | `php artisan serve --host=0.0.0.0` |
| `queue` | Webhooks PSP/marchands, emails | `php artisan queue:work --tries=3 --timeout=90` |
| `scheduler` | Expiration, réconciliation, reprise | `php artisan schedule:work` |
| `db` | MySQL 8.0 (`healthcheck` mysqladmin) | — |
| `redis` | Files & cache | — |
| `phpmyadmin` | Profil `tools` uniquement | `docker compose --profile tools up -d` |

Utile : `make up`, `make logs`, `make down`. Les identifiants viennent de `.env` (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `APP_PORT`) — aucun `root/root` codé en dur.

> Première exécution : `docker/entrypoint.sh` installe `vendor/` dans le volume dédié s'il est vide, copie `.env.example`, génère `APP_KEY` et migre si `AUTO_MIGRATE=true`.

---

## 5. Configuration (`.env`)

### 5.1 Variables essentielles

| Variable | Exemple | Rôle |
|---|---|---|
| `APP_ENV` | `local` / `staging` / `production` | Contrôle les seeders de démo et les garde-fous (driver `fake`) |
| `APP_KEY` | `base64:…` | **Ne jamais régénérer** après mise en service (invalide jetons et secrets chiffrés) |
| `APP_URL` | `http://localhost:8000` | Base des liens signés (invitations, webhooks) |
| `APP_DEBUG` | `true` en local, **`false`** ailleurs | Fuite d'informations si `true` en production |
| `DB_CONNECTION` | `sqlite` / `mysql` / `pgsql` | Pilote de base |
| `DB_DATABASE` | `payhub` ou chemin SQLite | Base cible |
| `QUEUE_CONNECTION` | `database` (dev) / `redis` (prod) | File des jobs webhooks |
| `CACHE_STORE`, `SESSION_DRIVER` | `database` / `redis` | Cache et sessions |
| `MAIL_MAILER` | `log` (dev) / `smtp` (prod) | Emails `payment.succeeded`, `payment.failed`, suspension |

### 5.2 Paramètres métier (préfixe `PAYHUB_*` / `GATEWAY_*` / `WEBHOOK_*`)

| Variable | Défaut | Effet |
|---|---|---|
| `API_KEY_PREFIX_TEST_*` / `_LIVE_*` | `pk_test_`, `sk_test_`, `pk_live_`, `sk_live_` | Préfixes des clés marchand |
| `GATEWAY_DEFAULT_FEE_PERCENTAGE` | `2.5` | Taux de frais par défaut |
| `GATEWAY_DEFAULT_FEE_FIXED_MINOR` | `30` | Frais fixes (unités mineures, devises à 2 décimales) |
| `GATEWAY_DEFAULT_FEE_FIXED_BIF_MINOR` | `0` | Frais fixes pour les devises à 0 décimale (BIF/XOF…) |
| `WEBHOOK_MAX_RETRIES` | `5` | Tentatives de livraison marchand (backoff `60, 300, 900, 3600, 21600` s) |
| `WEBHOOK_TIMEOUT_SECONDS` | `10` | Timeout HTTP des webhooks sortants |
| `WEBHOOK_INCOMING_TOLERANCE_SECONDS` | `300` | Fenêtre anti-rejeu des webhooks PSP entrants |
| `PAYHUB_ALLOW_UNSIGNED_FAKE_WEBHOOK` | `false` | **Jamais `true` hors local** |
| `API_RATE_LIMIT_PER_MINUTE` / `USER_…` / `GUEST_…` | `100` / `300` / `120` | Quotas |
| `PAYHUB_SUPERADMIN_EMAIL` / `PAYHUB_SUPERADMIN_PASSWORD` | vides | En local : valeurs par défaut `admin@payhub.local` / `ChangeMe!LocalOnly2026` ; **en production : aucun compte créé si vides** |
| `PAYHUB_SEED_DEMO` | `false` | **Jamais `true` en production** |
| `STRIPE_KEY` / `STRIPE_SECRET`, `MPESA_*` | vides | Identifiants PSP globaux (les secrets par entreprise sont saisis via l'API et chiffrés) |

> Les identifiants PSP d'une entreprise (`provider_credentials`) sont **chiffrés au repos** (`encrypted`) et jamais renvoyés par l'API. Un `.env` ne doit **jamais** être commité.

### 5.3 Optimisations après modification du `.env`

```bash
php artisan optimize           # config + routes + vues en cache
php artisan optimize:clear     # à exécuter après toute modification de .env
```

---

## 6. Base de données, seeders & comptes de démonstration

```bash
php artisan migrate:fresh --seed    # ⚠️ détruit et recrée la base (dev uniquement)
php artisan migrate --seed          # incrémental (staging/production : --force requis)
```

| Seeder | Contenu | Exécution |
|---|---|---|
| `RolePermissionSeeder` | Rôles (`super_admin`, `admin`, `merchant_owner`, `merchant_admin`, `merchant_viewer`…) et permissions | toujours |
| `SuperAdminSeeder` | Compte plateforme piloté par `PAYHUB_SUPERADMIN_*` | toujours |
| `ProviderSeeder` | Catalogue PSP (`fake`, `stripe`, `orange-money`, `lumicash`…) — le `fake` est livré **inactif** | toujours |
| `PaymentMethodSeeder` | Moyens de paiement globaux | toujours |
| Démo (`CompanySeeder`, `UserSeeder`, `PaymentSeeder`, `WebhookSeeder`, …) | Entreprises, utilisateurs, paiements, alertes fictifs | **uniquement** si `APP_ENV=local`/`testing` ou `PAYHUB_SEED_DEMO=true` |

**Comptes de démonstration** (créés seulement avec les données de démo) :

| Compte | Mot de passe | Rôle |
|---|---|---|
| `admin@payhub.local` | `ChangeMe!LocalOnly2026` (ou `PAYHUB_SUPERADMIN_PASSWORD`) | `super_admin` (plateforme) |
| `admin@company.com`, `manager@company.com`, `developer@company.com` | `PAYHUB_DEMO_PASSWORD` (à définir) | rôles marchands |

> Mot de passe de démo vide dans `.env.example` : définissez `PAYHUB_DEMO_PASSWORD` avant le seed, sinon ces comptes ne sont pas utilisables.

---

## 7. Démarrage, worker et planificateur

Trois processus sont nécessaires en usage réel :

```bash
# 1. API HTTP
php artisan serve --host=0.0.0.0 --port=8000
#    ou : php-fpm + nginx (voir section 11)

# 2. Worker de file (webhooks PSP/marchands, emails)
php artisan queue:work --queue=high,webhooks,notifications,default --tries=3 --timeout=90

# 3. Planificateur (une seule entrée cron pilote toutes les tâches)
* * * * * cd /var/www/payhub-api && php artisan schedule:run >> /dev/null 2>&1
#    ou en local : php artisan schedule:work
```

Tâches planifiées (`routes/console.php`) :

| Fréquence | Commande | Rôle |
|---|---|---|
| Toutes les minutes | `payhub:retry-webhooks` | Reprise des livraisons mûres, webhooks PSP bloqués, emails en échec |
| Toutes les 5 min | `payhub:expire-payments --grace=30` | Expire paiements, sessions checkout, intentions dépassés |
| Toutes les 5 min | `payhub:reconcile-payments --older-than=15 --limit=50 --health` | Interroge le PSP pour les `processing` anciens |
| Quotidien 02:30 | `payhub:cleanup-logs --days=90` | Purge `api_requests`/`provider_logs` (`audit_logs` préservé) |
| Quotidien | `sanctum:prune-expired --hours=24` | Jetons expirés |
| Hebdomadaire | `queue:prune-failed --hours=168` | Jobs en échec anciens |

Commandes manuelles utiles : `payhub:demo`, `payhub:simulate-webhook {payment} --status=success`, `payhub:test-data --count=10 --company=1`.

En développement, `QUEUE_CONNECTION=sync` traite tout immédiatement (c'est ce que fait `payhub:demo`).

---

## 8. Vérification de l'installation

```bash
cd payhub-api

php artisan --version                          # Laravel 12.x
php artisan route:list --path=api/v1 | wc -l   # ~189 routes
php artisan migrate:status                     # toutes les migrations « Ran »
php artisan schedule:list                      # 6 tâches planifiées
php artisan l5-swagger:generate && echo OK     # OpenAPI (75 chemins)

vendor/bin/pint --test                         # style : PASS
vendor/bin/phpstan analyse --memory-limit=1G   # 0 erreur
php artisan test --without-tty                 # 180 tests / 1 522 assertions / 2 skipped
```

Sonde applicative : `GET /up` (health check Laravel).

---

## 9. Premiers appels API de bout en bout

```bash
BASE=http://localhost:8000/api/v1

# 1. Inscription (rôle merchant_owner créé automatiquement, aucun role_id accepté)
curl -s -X POST $BASE/auth/register -H 'Content-Type: application/json' -d '{
  "first_name": "Alice", "last_name": "Ndayishimiye",
  "email": "alice@marchand.example", "password": "MotDePasse!2026",
  "password_confirmation": "MotDePasse!2026"
}'

# 2. Connexion → access_token + refresh_token
TOKEN=$(curl -s -X POST $BASE/auth/login -H 'Content-Type: application/json' -d '{
  "email": "alice@marchand.example", "password": "MotDePasse!2026"
}' | python3 -c 'import json,sys; print(json.load(sys.stdin)["data"]["tokens"]["access_token"])')

# 3. Clés API marchand (secret affiché une seule fois)
curl -s -X POST $BASE/api-keys -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -H 'X-Company-Id: 1' \
  -d '{"name":"Boutique","environment":"test"}'

# 4. Paiement idempotent (montant en unités mineures : 10000 = 10 000 BIF)
curl -i -X POST $BASE/payments \
  -H 'Content-Type: application/json' -H 'X-PUBLIC-KEY: pk_test_…' -H 'X-SECRET-KEY: sk_test_…' \
  -H 'Idempotency-Key: 9b7d0c52-0f6b-4b1e-9c2a-7f8e9a0b1c2d' \
  -d '{"amount":10000,"currency":"BIF","customer_phone":"+25779000000"}'

# 5. Confirmation PSP sandbox (webhook signé, sans serveur public)
php artisan payhub:simulate-webhook 42 --status=success

# 6. Wallet crédité du net de frais
curl -s "$BASE/wallet/company/1/BIF" -H "Authorization: Bearer $TOKEN" -H 'X-Company-Id: 1'
```

Codes attendus : `201` création puis `200` + `Idempotent-Replay: true` sur rejeu identique, `409` si la clé est réutilisée avec une autre charge utile, `422` pour un montant flottant.

Documentation interactive : **`http://localhost:8000/api/documentation`** (générée par `php artisan l5-swagger:generate`). Kit Postman prêt à l'emploi : `docs/postman/`.

---

## 10. Console marchande (Blade + Alpine)

La console est **incluse dans l'application Laravel** : Blade rend les coquilles, Alpine.js charge les données depuis `/api/v1` avec un **Bearer token gardé en mémoire**. Elle n'a besoin d'aucun serveur Node.

### 10.1 Installation

```bash
cd payhub-api
npm install          # dev uniquement : Vite + Tailwind 4
npm run build        # produit public/build/{manifest.json,assets/*}
php artisan serve    # http://localhost:8000/console
```

`public/build` n'est pas versionné : **`npm run build` (ou une étape CI/CD équivalente) est obligatoire** avant la mise en service, sinon les écrans renvoient « Vite manifest not found ». Un build de production dure ~1 s et pèse ~200 kB (dont ~48 kB gzip de JS).

### 10.2 Configuration

| Variable | Défaut | Rôle |
|---|---|---|
| `PAYHUB_CONSOLE_ENABLED` | `true` | Désactive complètement les routes `/console` |
| `VITE_API_URL` | `$APP_URL/api/v1` | URL de l'API consommée par le navigateur (doit être joignable depuis le poste client) |
| `PAYHUB_SUPPORT_EMAIL` | `support@payhub.example` | Adresse affichée dans les écrans d'aide |

```dotenv
APP_URL=https://api.mondomaine.com
VITE_API_URL=https://api.mondomaine.com/api/v1
PAYHUB_CONSOLE_ENABLED=true
```

> `APP_URL` et `VITE_API_URL` doivent être **la même origine** (ou l'API doit autoriser l'origine de la console via `CORS_ALLOWED_ORIGINS`), sinon le navigateur bloque les appels.

### 10.3 Authentification

| Point | Implémentation |
|---|---|
| Jeton d'accès | `POST /auth/login` → `data.tokens.access_token`, **conservé en mémoire** (jamais `localStorage`) |
| Refresh token | `sessionStorage` (effacé à la fermeture de l'onglet), rotation sur `POST /auth/refresh` |
| Expiration | Un seul rafraîchissement concurrent ; en cas d'échec → `/console/login?expired=1` |
| Déconnexion | `POST /auth/logout` (révoque le jeton) puis purge locale |
| Entreprise active | En-tête `X-Company-Id`, mémorisé par onglet ; bascule depuis « Mon profil » |
| Permissions | `GET /auth/me` → `meta.permissions` / `meta.wildcard` pilotent la navigation et les boutons |

### 10.4 Écrans

| Domaine | URL | Endpoints principaux |
|---|---|---|
| Connexion / inscription / mot de passe oublié | `/console/login`, `/console/register`, `/console/mot-de-passe-oublie` | `/auth/*` |
| Tableau de bord | `/console` | `/payments/stats`, `/reports/dashboard/company/{c}`, `/wallet/company/{c}` |
| Paiements | `/console/paiements`, `/console/paiements/{id}` | `/payments`, `/payments/{id}`, `/payments/{id}/cancel` |
| Remboursements | `/console/remboursements` | `/refunds/company/{c}`, `…/stats`, `…/{id}/process` |
| Portefeuille | `/console/portefeuille` | `/wallet/company/{c}`, `…/{cur}/transactions`, `freeze`/`unfreeze` |
| Grand livre | `/console/grand-livre` | `/ledger/company/{c}`, `/balance`, `…/{id}/void` |
| Rapports | `/console/rapports` | `/reports/dashboard`, `/reports/daily`, `/reports/generate`, `…/cache/clean` |
| Clés API | `/console/cles-api` | `/api-keys`, `…/{id}/rotate`, `DELETE /api-keys/{id}` |
| Webhooks | `/console/webhooks` | `/webhooks/endpoints/company/{c}`, `…/deliveries/company/{c}`, `…/retry` |
| Fournisseurs & frais | `/console/fournisseurs` | `/company/{c}/providers`, `/providers/available/company/{c}`, `/fees/company/{c}` |
| Équipe & rôles | `/console/equipe` | `/users`, `/roles-permissions/*`, `/companies/{c}/invitations` |
| Paramètres | `/console/parametres` | `/companies/{c}`, `/companies/{c}/settings` |
| Notifications | `/console/notifications` | `/notifications/company/{c}`, `…/templates/company/{c}` |
| Abonnements | `/console/abonnements` | `/subscriptions/company/{c}`, `…/stats`, `…/invoices` |
| Journal d'audit | `/console/audit` | `/audit/company/{c}`, `…/critical`, `…/export` |
| Mon profil | `/console/profil` | `/auth/me`, `/auth/password/change` |

### 10.5 Contrats consommés

| Point | État | Détail |
|---|---|---|
| CORS | ✅ | `config/cors.php` : origines via `CORS_ALLOWED_ORIGINS` / `FRONTEND_URL` |
| Auth | ✅ | `POST /auth/login` → `{ user, tokens: { access_token, refresh_token, expires_in } }` ; `Authorization: Bearer …` |
| Isolation tenant | ✅ | En-tête `X-Company-Id` (membre vérifié via `company_users`) ou clés API serveur |
| Erreurs | ✅ | Enveloppe `{ success: false, message, errors?, request_id }` (`422`, `403`, `409`) restituée dans les toasts |
| Pagination | ✅ | `data` + `meta.{current_page,last_page,per_page,total}` |
| Montants | ✅ | Entiers en unités mineures + `*_formatted` |
| Sécurité des écrans | ✅ | Routes `GET` uniquement, `X-Frame-Options: DENY`, `Cache-Control: no-store`, aucun jeton dans le HTML |

### 10.6 Dépannage

| Symptôme | Cause | Correction |
|---|---|---|
| `Vite manifest not found` | `public/build` absent | `npm run build` |
| Écran vide, requêtes en `401` | Jeton expiré et refresh invalide | Reconnexion via `/console/login` |
| `Network Error` / CORS | `VITE_API_URL` sur une autre origine non autorisée | Aligner `VITE_API_URL` et `CORS_ALLOWED_ORIGINS` |
| Boutons d'action absents | Permissions du rôle | Vérifier `GET /auth/me` → `meta.permissions` |
| Données d'une autre entreprise | `X-Company-Id` obsolète | Basculer l'entreprise depuis « Mon profil » |

> Détail du jalon : [`Jalon-M5-recapitulatif.md`](Jalon-M5-recapitulatif.md).

---

## 11. Mise en production (checklist)

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://api.exemple.com`
- [ ] `APP_KEY` généré **une seule fois** puis sauvegardé (coffre-fort) — sa perte rend les secrets PSP indéchiffrables
- [ ] Base MySQL 8/PostgreSQL dédiée, utilisateur à privilèges limités, sauvegardes testées (restauration chronométrée)
- [ ] `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=database`, Redis protégé (`REDIS_PASSWORD`) et non exposé
- [ ] `PAYHUB_SEED_DEMO=false`, `PAYHUB_ALLOW_UNSIGNED_FAKE_WEBHOOK=false`, `PAYHUB_SUPERADMIN_*` retirés **après** la création du compte plateforme
- [ ] `php artisan migrate --force` puis `php artisan optimize`
- [ ] `php-fpm` + `nginx` (TLS, `client_max_body_size`, `fastcgi_read_timeout 90`) — jamais `artisan serve`
- [ ] Supervisor/systemd : `queue:work` (au moins 2 workers) + `schedule:run` cron **sur un seul hôte** (`onOneServer()` exige un cache partagé Redis)
- [ ] `queue:restart` après chaque déploiement (les workers gardent l'ancien code en mémoire)
- [ ] Journaux centralisés, supervision (uptime, files, échecs `queue:failed`, alertes `provider_logs`), Sentry si disponible
- [ ] Seuils : couverture ≥ 80 %, `pint --test`, `phpstan` niveau 5, CI verte avant déploiement
- [ ] Rotation des clés API marchand (`POST /api-keys/{id}/rotate`) et des secrets de webhook documentée
- [ ] Aucun secret réel dans le dépôt (la protection GitHub bloque les clés de type `sk_live_…`)

Déploiement type (zéro interruption) :

```bash
git pull --ff-only
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
php artisan queue:restart
# recharger php-fpm (SIGUSR2) ou redémarrer le conteneur web
```

---

## 12. Dépannage

| Symptôme | Cause probable | Solution |
|---|---|---|
| `No application encryption key has been specified` | `APP_KEY` vide | `php artisan key:generate` |
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL arrêté / mauvais `DB_HOST` | Démarrer le service, `DB_HOST=127.0.0.1` (et non `localhost` si socket absent) |
| `could not find driver` | extension `pdo_mysql`/`pdo_sqlite` absente | Installer l'extension puis `php -m` pour vérifier |
| `Class "…" not found` après `git pull` | autoload obsolète | `composer dump-autoload` |
| Route `404` alors que la route existe | caches | `php artisan optimize:clear` |
| `MissingAppKeyException` dans les seeders PSP | credentials chiffrés et `APP_KEY` changée | Restaurer l'ancienne clé **ou** reconfigurer les PSP (`POST /company/{company}/providers`) |
| `Auth guard [sanctum] is not defined` | cache de paquets vide | `php artisan package:discover` puis `optimize:clear` |
| Webhooks marchands jamais livrés | aucun worker | `php artisan queue:work` + vérifier `queue:failed` ; `payhub:retry-webhooks` |
| Paiement bloqué en `processing` | issue PSP indéterminée | `php artisan payhub:reconcile-payments --older-than=15 --health` |
| `503` sur `orange-money` / `lumicash` | accès sandbox PSP non obtenus | Utiliser `fake`/`stripe` en attendant (message explicite, non indéterminé) |
| `The MAC is invalid` | `APP_KEY` régénérée | Restaurer la clé d'origine (secrets PSP chiffrés illisibles sinon) |
| Tests très lents / mémoire | Xdebug actif | `php -d xdebug.mode=off artisan test` |

Journaux : `storage/logs/laravel.log` · base : tables `api_requests`, `provider_logs`, `audit_logs` (append-only).

---

## 13. Désinstallation / remise à zéro

```bash
cd payhub-api
php artisan optimize:clear
php artisan migrate:fresh --seed     # recrée un schéma propre avec données de démo
# ou, pour supprimer totalement les données locales :
rm -f database/database.sqlite       # SQLite
# MySQL : DROP DATABASE payhub; CREATE DATABASE payhub …
docker compose down -v               # supprime aussi les volumes (db_data, redis_data)
rm -rf vendor node_modules .env
```

---

## Annexe — Raccourcis `make`

| Cible | Effet |
|---|---|
| `make setup` | Dépendances + `.env` + `APP_KEY` + SQLite + migrations + seeders |
| `make serve` | API sur `0.0.0.0:8000` |
| `make test` / `make test-filter ARGS="--filter=…"` | Suite PHPUnit hors-ligne (SQLite `:memory:`) |
| `make lint` / `make stan` / `make check` | Pint, PHPStan, puis suite complète |
| `make migrate` / `make seed` | Migrations + seeders, ou seeders seuls |
| `make openapi` | Régénère `storage/api-docs/api-docs.json` |
| `make demo` | Démonstration sandbox de bout en bout |
| `make up` / `make logs` / `make down` | Stack Docker Compose |
