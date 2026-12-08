# Jalon M4 — Documentation OpenAPI, DX & Démarrage reproductible

> **Statut : ✅ LIVRÉ** — branche `arena/5dc99510-payhub`, commit `63d15af`.
> CI GitHub Actions verte : run [`48045763333`](https://github.com/Mutimanwa/PayHub/actions/runs/48045763333) — jobs `quality-and-sqlite` (dont l'étape **Documentation OpenAPI & kit Postman à jour**) et `tests-mysql`.

Ce récapitulatif complète la section M4 du plan directeur [`Plan-de-correction-et-mise-en-marche.md`](Plan-de-correction-et-mise-en-marche.md) (l. 280–310).

---

## 1. Contrat OpenAPI vérifié

| Élément | Contenu |
|---|---|
| `App\Application\Http\OpenApi\OpenApiSpec` | Racine 3.0.0 : `Info` (conventions monétaires, idempotence), serveur `/api/v1`, schémas de sécurité `bearerAuth` / `apiKeyAuth` / `apiSecretAuth` |
| `…\Components` | 13 schémas (`ErrorResponse`, `Payment`, `PaymentResponse`, `PaymentListResponse`, `Refund`, `RefundResponse`, `FeeCalculationResponse`, `AuthResponse`, `ApiKeyCreatedResponse`, `RegisterRequest`, `LoginRequest`, `RefreshTokenRequest`) et 6 paramètres (`PaymentIdPath`, `RefundIdPath`, `CompanyPath`, `CurrencyPath`, `ApiKeyIdPath`, `PerPage`) |
| `…\MvpEndpoints` | **75 opérations** documentées (98 en comptant les méthodes multiples) réparties en 9 tags : Authentification, Clés API, Paiements, Remboursements, Portefeuille, Grand livre, Webhooks, Fournisseurs & frais, Entreprises |
| Publication | `php artisan l5-swagger:generate` → `storage/api-docs/api-docs.json` (75 chemins), UI `/api/documentation` |

`tests/Feature/OpenApiContractTest.php` (4 tests / 43 assertions) impose le contrat **dans les deux sens** :

1. **aucune opération fantôme** — chaque `chemin + méthode` documenté correspond à une route réellement enregistrée ;
2. **aucune route MVP oubliée** — la liste des 75 opérations attendues est vérifiée, et le total documenté ne peut pas régresser ;
3. **références résolues** — chaque `#/components/...` existe, les schémas de sécurité et les paramètres partagés sont présents ;
4. **kit Postman à jour** — les fichiers versionnés sont exactement la sortie de `PostmanCollection::build()`, et le nombre de requêtes égale le nombre d'opérations OpenAPI.

La CI ajoute une étape dédiée : régénération, `≥ 75` chemins, puis `php scripts/postman-collection.php --check`.

## 2. Kit d'essai Postman

Généré (jamais saisi à la main) par `App\Application\Http\OpenApi\PostmanCollection` via `php scripts/postman-collection.php` :

| Fichier | Contenu |
|---|---|
| `docs/postman/payhub-api.postman_collection.json` | 98 requêtes / 9 dossiers ; en-têtes d'authentification et `Idempotency-Key` pré-renseignés ; corps d'exemple JSON |
| `docs/postman/payhub-local.postman_environment.json` | `base_url`, `access_token`, `company_id`, `public_key`, `secret_key` |
| `docs/postman/payhub-staging.postman_environment.json` | environnement de staging |

## 3. DX & démarrage

`payhub-api/Makefile` (validé en local) : `setup`, `install-env`, `key`, `sqlite`, `migrate`, `seed`, `serve`, `test`, `test-filter ARGS=…`, `lint`, `stan`, `check`, `openapi`, `demo`, `assets`, `up`, `down`, `logs`.

```bash
cd payhub-api
make setup   # dépendances + .env + APP_KEY + SQLite + migrations + seeders
make demo    # parcours sandbox complet
make serve   # http://localhost:8000/api/v1 et /api/documentation
```

Docker Compose (app / queue / scheduler / MySQL 8 / Redis, phpMyAdmin en profil `tools`) et `.dockerignore` sont conservés depuis M0/M1.

## 4. Démonstration sandbox

`php artisan payhub:demo` (testée par `tests/Feature/DemoCommandTest.php`, 4 tests) :

1. entreprise de démonstration (idempotente sur l'e-mail) ;
2. clés `pk_test_…` / `sk_test_…` affichées **une seule fois** ;
3. paiement initié auprès du PSP `fake` (activé si livré inactif) ;
4. webhook PSP signé HMAC traité en synchrone ;
5. wallet crédité du net : 10 000 BIF − 250 de frais = **9 750 BIF**.

Garde-fous : refus hors `local`/`testing` sans `--force`, montant strictement positif, clé d'idempotence unique par exécution (deux démonstrations ne se télescopent jamais), aucune donnée dupliquée entre deux exécutions.

## 5. Preuves de recette

| Vérification | Résultat |
|---|---|
| `vendor/bin/phpunit` | **180 tests / 1 522 assertions / 2 skips attendus** |
| `vendor/bin/pint --test` | PASS (407 fichiers) |
| `vendor/bin/phpstan analyse` (niveau 5) | 0 erreur |
| OpenAPI | 75 chemins / 98 opérations, contrat vérifié dans les deux sens |
| Kit Postman | `--check` OK (3 fichiers, 98 requêtes) |
| CI | run `48045763333` vert (SQLite + MySQL 8.0), étape OpenAPI incluse |

## 6. Dette restante (M5)

| Sujet | Suite |
|---|---|
| Captures d'écran/exemples `/api/documentation` | À illustrer avec un environnement de staging réel |
| SDK publics cités par `DeveloperService::getSdks()` | À publier ou à aligner sur les dépôts réels |
| Étape de couverture en CI | Seuil ≥ 80 % vérifié localement (xdebug) ; à industrialiser |
| Staging → production | M5 : runbook, sauvegardes, supervision, réconciliation opérationnelle |
