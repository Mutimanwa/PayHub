# Jalon M3 — Moteur de paiement de bout en bout & intégrations PSP

> **Statut : ✅ LIVRÉ** — branche `arena/5dc99510-payhub`, commits `600d819` (code + tests), `df41d07` (correctif de portabilité MySQL), `b59da35` (documentation).
> CI GitHub Actions verte : run [`48042399589`](https://github.com/Mutimanwa/PayHub/actions/runs/48042399589) et [`48042714155`](https://github.com/Mutimanwa/PayHub/actions/runs/48042714155) — jobs `quality-and-sqlite` et `tests-mysql`.

Ce document récapitule les livrables de M3 ; le plan directeur reste [`Plan-de-correction-et-mise-en-marche.md`](Plan-de-correction-et-mise-en-marche.md) (tâches l. 204–272).

---

## 1. Chaîne d'encaissement complète

```text
marchand ──POST /api/v1/payments (+ Idempotency-Key)──▶ PaymentEngineService
                                                           │  persiste (CREATED/PENDING)
                                                           │  ── hors transaction SQL ──▶ ProviderManager ──▶ driver PSP
                                                           ▼
                                       PROCESSING + payment_url   |   SUCCESS (net crédité)
                                                           │                    │
PSP ──webhook signé──▶ POST /api/v1/webhooks/provider/{provider} ──▶ provider_webhooks (received)
                                                           │  dispatch ProcessProviderWebhook (queue webhooks)
                                                           ▼
                                 confirmPayment : wallet (net de frais) + ledger équilibré + PaymentSucceeded
                                                           ▼
                        DeliverMerchantWebhook (signé, backoff 5 tentatives) ──▶ système du marchand
                                                           ▼
              POST /api/v1/refunds (partiel puis total) ──▶ RefundService ──▶ driver->refund() ──▶ wallet + ledger
```

## 2. Composants livrés

| Domaine | Éléments |
|---|---|
| Contrat PSP | `App\Core\Contracts\PaymentGatewayInterface`, DTOs `App\Shared\DTO\{InitiationResult,ProviderStatusResult,RefundResult,WebhookEventData}`, `ProviderManager`, exceptions `PaymentProviderException` (issue indéterminée) / `UnsupportedGatewayException` |
| Drivers | `Infrastructure/PaymentProviders/{Fake,Stripe,OrangeMoney,Lumicash}` — `fake` complet (URL, USSD, refus, délais, remboursements, HMAC), `stripe` (Checkout/PaymentIntent, `Stripe-Signature` ±300 s, refus des clés live en sandbox), Mobile Money = contrat prêt, `503` explicite sans accès sandbox |
| Sécurité | `Transactions::assertNoneOpen()` (aucun HTTP dans une transaction), `SecretRedactor` sur `provider_logs`, corps de webhook et messages d'exception, credentials `encrypted` |
| Webhooks entrants | HMAC générique & Stripe, fenêtre ±300 s, `UNIQUE(provider_id, external_event_id)`, rejeu `duplicate=true`, `200` sync / `202` async, isolation tenant forcée, entreprise suspendue `403` |
| Webhooks sortants | Enveloppe `evt_<ulid>`, `X-PayHub-Signature: t=…,v1=…`, `X-PayHub-Event`, `X-PayHub-Delivery`, backoff `[60,300,900,3600,21600]`, revendication atomique, rejeu `POST /webhooks/deliveries/{id}/retry` |
| Remboursements | Verrou `PENDING → PROCESSING`, pré-contrôle du solde (`InsufficientFundsException` → `422` sans appel PSP), succès → débit wallet + contrepassation ledger, indéterminé → `PROCESSING`, `payment.refunded` idempotent |
| Frais | `FeeCalculationService` unique (délègue à `FeeCalculator`) : sélection entreprise/PSP/méthode/priorité, bornes `min_amount`/`max_amount`, `<= brut` |
| Exploitation | `payhub:expire-payments`, `payhub:reconcile-payments`, `payhub:retry-webhooks`, `payhub:cleanup-logs`, `payhub:simulate-webhook` ; `routes/console.php` avec `withoutOverlapping()` + `onOneServer()` |
| Notifications | `SendEmailNotification` (`payment.succeeded`, `payment.failed`, suspension) sur queue `notifications`, 3 essais, backoff `[60,300,900]` |

## 3. Preuves de recette

| Vérification | Résultat |
|---|---|
| `vendor/bin/phpunit` | **172 tests / 1 459 assertions / 2 skipped** (SQLite `:memory:` et MySQL 8.0 en CI) |
| Parcours E2E (`PaymentEndToEndTest`) | onboarding → clés → PSP `fake` → paiement idempotent → webhook signé → wallet/ledger → webhook marchand → remboursements partiel & total |
| Drivers (`PaymentGatewayDriversTest`) | succès/échec/timeout indéterminé, signature invalide, tolérance 300 s, refus clé live, aucun réseau |
| Jobs & planification (`MaintenanceAndJobsTest`) | purge par lots, livraison signée, backoff + redaction, reprise des 3 files, expiration avec `--grace`, réconciliation hors transaction |
| Cycle de paiement (`PaymentLifecycleTest`) | `createPayment`/`processPayment`/`applyProviderStatus` (toutes branches), `PaymentPolicy`, repositories, fabriques d'événements |
| `pint --test` | PASS (400 fichiers) |
| `phpstan analyse` (niveau 5) | 0 erreur |
| `migrate:fresh --seed` | OK (SQLite et MySQL 8.0) |
| Couverture (xdebug) | `Domain/Payment` **81,17 %**, `Domain/Wallet` **84,43 %**, `Domain/Ledger` **82,32 %**, `Domain/Identity` **80,94 %** |

Les 2 skips sont attendus : test d'intégration Stripe (`@group external`, sans credentials sandbox) et course native 8 processus (indisponible sous PHP-WASM, exécutée sur les runners CI Linux).

## 4. Écarts et dette assumée

| Écart | Décision |
|---|---|
| `orange-money` / `lumicash` | Contrat implémenté, `503` non indéterminé jusqu'à obtention des accès sandbox partenaires (chemin critique externe, demande lancée en M0). Aucune fonds réel ne circule avant M5. |
| Payouts réels, TOTP, exports PDF, fraude avancée | Reportés au Lot 2 (décision D5) ; le socle (services, tables, endpoints) reste opérationnel. |
| SMS / push | Non branchés faute d'agrégateur retenu ; emails en queue livrés. |
| SDK publics | `DeveloperService::getSdks()` cite des SDK non publiés → à aligner en M4. |
| Couverture en CI | Seuil ≥ 80 % vérifié localement (xdebug), pas encore d'étape de couverture dans le workflow (M4/M5). |

## 5. Correctifs notables de ce jalon

- **Rotation de clé API** : `replicate()` conservait `public_key` → violation `UNIQUE` à chaque rotation. `ApiKeyService::rotateApiKey()` génère désormais une nouvelle clé publique, l'ancienne ligne passant `REVOKED`.
- **Portabilité MySQL des remises en file** : MySQL renvoie les lignes *modifiées* par un `UPDATE` (0 si rien ne change), SQLite les lignes *trouvées* — `payhub:retry-webhooks` ne dépend plus de ce compteur ; règle inscrite dans `payhub-api/README.md`.
- **Protection de secrets GitHub** : plus aucune chaîne de type clé Stripe n'est commitée ; les valeurs factices des tests sont assemblées à l'exécution (`ApiKeyFactory::testLiveSecret()`).

## 6. Suite (M4)

OpenAPI complet (`#[OA\…]`, `storage/api-docs/api-docs.json` validé en CI), DX (Makefile, `.dockerignore`, `compose.yaml` multi-services), kit Postman versionné et commande `payhub:demo` — voir la section M4 du plan.
