# PayHub API (`payhub-api/`)

Application **Laravel 12 / PHP 8.2+** exposant l'API REST `/api/v1` de PayHub (189 routes). Jalons M0–M4 livrés : socle & CI, sécurité multi-tenant, montants entiers + wallet/ledger en partie double, moteur de paiement avec drivers PSP, webhooks entrants/sortants, tâches planifiées, et documentation OpenAPI (75 opérations) + kit Postman générés et vérifiés en CI.

- Vue d'ensemble, installation (SQLite / MySQL 8 / Docker) et sécurité : [`../readme.md`](../readme.md)
- Plan de correction et mise en marche (décisions D1–D5, jalons M0–M5) : [`../docs/Plan-de-correction-et-mise-en-marche.md`](../docs/Plan-de-correction-et-mise-en-marche.md)

## Démarrage express (SQLite)

```bash
composer install
cp .env.example .env
# Dans .env : DB_CONNECTION=sqlite et DB_DATABASE=$PWD/database/database.sqlite
touch database/database.sqlite
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Ou, avec MySQL 8 déjà disponible : `./scripts/install.sh`.

## Vérifications avant tout commit

```bash
vendor/bin/pint                 # formate le code (preset Laravel)
vendor/bin/pint --test          # vérifie le formatage (identique à la CI)
vendor/bin/phpstan analyse --memory-limit=1G   # Larastan niveau 5 — 0 erreur attendue
php artisan test                # suite PHPUnit 11 (SQLite :memory: par défaut)
php artisan route:list --path=api/v1    # 189 routes v1 attendues
php artisan l5-swagger:generate         # régénère storage/api-docs/api-docs.json (75 chemins)
php scripts/postman-collection.php      # régénère docs/postman/ (--check en CI)
make demo                               # démonstration sandbox : paiement → webhook → wallet
```

Alias Composer : `composer lint` (`pint --test`), `composer analyse` (`phpstan analyse`), `composer test` (`artisan test`), `composer setup` (installation + `.env` + clé + `migrate --seed`).

## Conventions du code

1. **Namespaces PSR-4 stricts** : `App\Application\...`, `App\Domain\<Module>\{Models,Services,Repositories,Policies}`, `App\Shared\{Enums,Support}`. La casse des répertoires (`Requests/Auth/`, `Controllers/Api/V1/`) doit correspondre exactement aux namespaces pour fonctionner sur les systèmes de fichiers sensibles à la casse (Linux/CI).
2. **Pas d'instanciation directe des repositories/services dans les contrôleurs** : injection par constructeur (`private readonly`), auto-câblée par le conteneur Laravel.
3. **Modèles Eloquent typés** : relations annotées avec leurs génériques (`@return BelongsTo<Cible, $this>`, `HasMany<Cible, $this>` ; laisser Larastan inférer les `belongsToMany` à table pivot explicite), `JsonResource` annotées `@mixin \App\Domain\...\Models\<Modèle>`, tables à `created_at` seul (`$timestamps = false`) munies du cast `'created_at' => 'datetime'`, tables au nom singulier déclarées explicitement (`protected $table = 'report_cache'`).
4. **SQL portable (SQLite, MySQL 8, PostgreSQL)** :
   - jamais `DATE_FORMAT`/`HOUR` codés en dur : utiliser `App\Shared\Support\SqlExpression::{yearMonth, hour}` ;
   - jamais de doubles guillemets pour des littéraux de chaîne SQL : utiliser des bindings `?` ;
   - `ONLY_FULL_GROUP_BY` (MySQL 8) : ne sélectionner que les colonnes groupées et les agrégats ;
   - ne jamais réutiliser un même `Eloquent\Builder` pour plusieurs agrégats contradictoires sans `(clone $query)` ;
   - **ne jamais décider d'une action métier sur le nombre de lignes renvoyé par un `UPDATE`** : MySQL compte les lignes *modifiées* (une écriture idempotente renvoie `0`), SQLite les lignes *trouvées*. Les revendications d'état se font par un CAS explicite (`WHERE status IN (…)`, puis vérification en lecture) et laissent l'idempotence au consommateur.
5. **Dates** : `App\Shared\Support\DateRange::timestamps()` pour les colonnes `DATETIME` (inclut toute la journée de fin quand la borne est `YYYY-MM-DD`), `DateRange::dates()` pour les colonnes `DATE`.
6. **Configuration** : aucun appel `env()` hors de `config/` (incompatible avec `config:cache`). Les réglages PayHub et des seeders vivent dans `config/payhub.php`.
7. **Audit** : `audit_logs` est **append-only** — aucune commande de purge applicative ne doit le supprimer.
8. **Montants & comptabilité (M2)** :
   - **Aucun `float` ni `decimal` Eloquent pour un montant** : colonnes `bigInteger`, casts `'integer'`, signatures `int $amount` et calculs exclusifs via `App\Shared\Support\Money` (`bcmath`). Seuls les taux de frais (`FeeRule.percentage`, `decimal(8,4)`) et scores/durées non monétaires restent décimaux.
   - Toute entrée HTTP monétaire utilise la règle `new MinorAmount(min: 1)` (ou `min: 0` pour les planchers de frais) — **jamais `'integer'` seul**, qui accepte `100.0` en Laravel.
   - Toute mutation de solde passe par `WalletService` **avec** `LedgerService::postTransaction()` dans la même transaction via **`App\Shared\Database\Transactions::run()`** (et non `DB::transaction` direct : `Transactions::run` couvre aussi les verrous au `BEGIN` et applique un backoff exponentiel avec jitter indispensable à SQLite `DEFERRED` en PHP < 8.4 et aux deadlocks InnoDB). Un appel direct au ledger hors transaction est lui aussi sûr (`postTransaction` s'enveloppe automatiquement dans `Transactions::run()`).
   - Contraintes `CHECK` nouvelles : les ajouter via `App\Shared\Database\SchemaCheckConstraints::createTableWithChecks(..., $this->getConnection())` pour rester portables SQLite / MySQL 8.
   - Tout agrégat financier (`SUM`) est **obligatoirement groupé par `currency`**.
9. **Tests** : méthodes `test_*(): void` (ou attribut `#[Test]`), sans docblocks dépréciés `/** @test */` ; `RefreshDatabase` avec factories réelles (aucun ID numérique supposé en dur). `tests/TestCase.php` ne seede aucun référentiel : chaque test qui en dépend appelle `RolePermissionSeeder` / `ProviderSeeder` dans son `setUp()`. Aucun test réseau : `fake` driver, `Http::fake`, `Mail::fake`, `Queue::fake`.
10. **Appels PSP (M3)** : tout appel externe passe par `ProviderManager` → `PaymentGatewayInterface`, **hors de toute transaction SQL** (`Transactions::assertNoneOpen()` lève sinon une `LogicException`), avec `connectTimeout(5)` et `timeout(config('payhub.providers.timeout'))`. Les secrets sont masqués par `SecretRedactor` avant toute persistance (`provider_logs`, corps de webhook, message d'exception). Une issue indéterminée ne fait **jamais** échouer un paiement : elle le laisse en `PROCESSING` pour réconciliation.
11. **Tenancy dans les tests** : `Payment::withoutTenancy()` / `TenantContext::runForCompany($company, fn () => …)` dès qu'un accès hors requête HTTP est nécessaire ; le contexte tenant est requis par `User::hasPermission()` et par les Global Scopes (`BelongsToCompany`).
12. **Console marchande (M5)** : les écrans `/console` ne sont que des coquilles Blade ; **aucune donnée métier n'y est rendue**. Le navigateur appelle `/api/v1` en Bearer (jeton en mémoire, refresh token en `sessionStorage`) et les pages ne sont montées qu'après résolution de l'entreprise active (`<template x-if="booted">`), pour ne jamais émettre d'appel `/company/null`. Les assets (`public/build`) sont produits par `npm run build` et ne sont pas versionnés.
