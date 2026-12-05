# PayHub API (`payhub-api/`)

Application **Laravel 12 / PHP 8.2+** exposant l'API REST `/api/v1` de PayHub (189 routes).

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
   - ne jamais réutiliser un même `Eloquent\Builder` pour plusieurs agrégats contradictoires sans `(clone $query)`.
5. **Dates** : `App\Shared\Support\DateRange::timestamps()` pour les colonnes `DATETIME` (inclut toute la journée de fin quand la borne est `YYYY-MM-DD`), `DateRange::dates()` pour les colonnes `DATE`.
6. **Configuration** : aucun appel `env()` hors de `config/` (incompatible avec `config:cache`). Les réglages PayHub et des seeders vivent dans `config/payhub.php`.
7. **Audit** : `audit_logs` est **append-only** — aucune commande de purge applicative ne doit le supprimer.
8. **Tests** : méthodes `test_*(): void` (ou attribut `#[Test]`), sans docblocks dépréciés `/** @test */` ; `RefreshDatabase` avec factories réelles (aucun ID numérique supposé en dur).
