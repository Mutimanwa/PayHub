# Jalon M5 — Console marchande (Blade + Alpine)

> **Branche :** `arena/5dc99510-payhub` · **Commit de clôture :** `c0adc7d` · **CI verte :** run [`48094188759`](https://github.com/Mutimanwa/PayHub/actions/runs/48094188759) (jobs *Qualité (Pint, PHPStan) & Tests SQLite* ✅ et *Migrations & Tests MySQL 8.0* ✅).
> **Précédents jalons :** [`Jalon-M3-recapitulatif.md`](Jalon-M3-recapitulatif.md), [`Jalon-M4-recapitulatif.md`](Jalon-M4-recapitulatif.md) · **Plan :** [`Plan-de-correction-et-mise-en-marche.md`](Plan-de-correction-et-mise-en-marche.md).

---

## 1. Objectif et décisions

Donner aux marchands une **interface web complète** au-dessus de l'API, sans écrire de code : chaque domaine exposé par `/api/v1` doit avoir son écran, avec isolation multi-tenant, gestion de l'enveloppe d'erreurs et respect des permissions.

Décisions actées avec le demandeur :

| Sujet | Décision | Raison |
|---|---|---|
| Périmètre | **Console marchande complète** (19 écrans) | Couvrir tous les domaines de l'API, pas un sous-ensemble de démonstration |
| Stack | **Blade + Alpine.js**, aucun framework SPA | Rendu serveur des coquilles, données chargées côté client ; aucun build applicatif lourd, cohérent avec la contrainte « pas de `npm` requis pour installer le backend » |
| Authentification | **Bearer token en mémoire** + refresh token | La console réutilise exactement le contrat public (`/auth/login`, `/auth/refresh`) ; pas de session Sanctum stateful, donc pas de CSRF à gérer côté API |
| Environnement | **Aucun serveur de dev** lancé, assets compilés par Vite | Livraison reproductible : `npm run build` produit `public/build` |

---

## 2. Ce qui a été livré

### 2.1 Socle technique

| Fichier | Rôle |
|---|---|
| `resources/js/console/api.js` | Client HTTP : `BASE_URL`, Bearer en mémoire, refresh token `sessionStorage`, un seul rafraîchissement concurrent, `ApiError` (`message`, `errors`, `requestId`, `firstError()`), redirection `?expired=1` |
| `resources/js/console/format.js` | Formatage : `formatMinor` (unités mineures → devise, exposants ISO), dates `fr-FR`, libellés/tons de statut, `parseMinorInput`, masquage de clés |
| `resources/js/console/store.js` | `consoleStore()` : session (`user`, `companies`, `companyId`, permissions), cycle `boot()`/`refreshProfile()`/`loadCompanies()`, `can()`, toasts, modale de confirmation, helpers de formatage |
| `resources/js/console/resources.js` | 14 ressources / 94 méthodes : `payments`, `refunds`, `wallet`, `ledger`, `apiKeys`, `webhooks`, `providers`, `team`, `companySettings`, `notifications`, `subscriptions`, `reports`, `audit`, `payouts` |
| `resources/js/app.js` | Point d'entrée : `window.PayHub`, `Alpine.data('consoleStore')`, helpers globaux |
| `resources/css/app.css` | Tailwind 4 : palette `ink`/`brand`, classes de composants (`card`, `btn-*`, `badge`, `table`, `input`, `label`, `nav-link`, `skeleton`), utilitaire `scroll-thin` |
| `app/Application/Http/Controllers/Console/ConsoleController.php` | 18 actions, une par écran, plus `shell()` qui injecte les seules données non sensibles (route, titre, URL d'API, nom du produit, e-mail de support) |
| `app/Application/Http/Middleware/ConsoleShell.php` | Durcissement : `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `Cache-Control: no-store, private` |
| `app/Application/Http/Views/StatusTone.php` | Correspondance statut → ton visuel + libellé français (composant `x-console.status`) |
| `app/Application/Providers/ConsoleServiceProvider.php` | `Blade::anonymousComponentPath(..., 'console')` → `x-console.{icon,status,alert}` |
| `routes/web.php` | Groupe `/console` (`console.*`), **19 routes `GET` uniquement**, désactivable par `PAYHUB_CONSOLE_ENABLED=false`, repli `fallback` vers `/console` |
| `config/payhub.php` | Bloc `frontend` : `console_enabled`, `api_url` (`VITE_API_URL`), `support_email` |

### 2.2 Les 19 écrans

| Domaine | Route | Écran | Points remarquables |
|---|---|---|---|
| Auth | `/console/login` | Connexion | Aucun stockage persistant du jeton d'accès, message dédié sur `?expired=1` |
| Auth | `/console/register` | Inscription marchand | Crée utilisateur + entreprise puis connecte immédiatement |
| Auth | `/console/mot-de-passe-oublie` | Mot de passe oublié | Réponse neutre (pas d'énumération de comptes) |
| Pilotage | `/console` | Tableau de bord | Volumes, taux de succès, dernières transactions, alertes fraude |
| Encaissement | `/console/paiements` | Paiements | Filtres statut/méthode/période, cartes de stats, création (modale), annulation, pagination |
| Encaissement | `/console/paiements/{id}` | Détail du paiement | Client, fournisseur, frais/net, remboursements liés, actions selon permissions |
| Encaissement | `/console/remboursements` | Remboursements | Statistiques, liste filtrable, traitement/annulation |
| Encaissement | `/console/abonnements` | Abonnements & facturation | Plans, factures, paiement de facture, annulation |
| Finance | `/console/portefeuille` | Portefeuille | Soldes multi-devises, détail par devise, transactions, gel/dégel |
| Finance | `/console/grand-livre` | Grand livre | Écritures partie double, balance par devise, annulation motivée |
| Finance | `/console/rapports` | Rapports | Synthèse 1/7/30 jours, résumés journaliers, génération JSON/CSV + téléchargement, purge de cache |
| Développement | `/console/cles-api` | Clés API | Création (secret affiché **une seule fois**), rotation, révocation |
| Développement | `/console/webhooks` | Webhooks | Endpoints (activation/désactivation, suppression), livraisons, rejeu |
| Développement | `/console/fournisseurs` | Fournisseurs & frais | Catalogue, configuration, fournisseur par défaut, test de santé, règles de frais + simulateur |
| Organisation | `/console/equipe` | Équipe & rôles | Membres, blocage/déblocage, invitations, rôles et permissions |
| Organisation | `/console/notifications` | Notifications | Journal des envois, rejeu, modèles |
| Organisation | `/console/audit` | Journal d'audit | Filtres, actions critiques, détail (charge utile, IP, agent), export |
| Organisation | `/console/parametres` | Paramètres entreprise | Identité, devise, notifications, facturation |
| Compte | `/console/profil` | Mon profil | Rôle et statut, changement de mot de passe, entreprises accessibles (bascule), déconnexion |

Chaque écran respecte le même contrat :

- **Aucune donnée métier rendue par le serveur** : le HTML ne contient que la coquille et la passation `window.__PAYHUB__` (route, titre, URL d'API, nom du produit).
- **Montants** : entiers en unités mineures + `*_formatted` fournis par l'API ; `formatMinor()` en secours.
- **Pagination** : `meta{current_page,last_page,per_page,total}` via le partial `console.partials.pagination`.
- **Erreurs** : `notifyError()` restitue `message` + `errors` + `(réf. request_id)`.
- **Permissions** : entrées de navigation et boutons conditionnés par `can('permission:*')` ; un 403 est affiché comme un refus explicite, jamais comme un plantage.

---

## 3. Preuves de recette

### 3.1 Rendu serveur — 19/19 en `200`

Les écrans sont rendus via le noyau HTTP de Laravel (PHP 8.3, SQLite) :

```
200  /console/login                    200  /console/cles-api
200  /console/register                 200  /console/webhooks
200  /console/mot-de-passe-oublie      200  /console/fournisseurs
200  /console                          200  /console/equipe
200  /console/paiements                200  /console/parametres
200  /console/paiements/1              200  /console/notifications
200  /console/remboursements           200  /console/abonnements
200  /console/portefeuille             200  /console/rapports
200  /console/grand-livre              200  /console/audit
                                       200  /console/profil
302  /console/route-inconnue  → /console (repli attendu)
```

Contrôles associés sur chaque réponse : shell Alpine présent (`x-data="consoleStore(`), aucun littéral `sk_live_`/`access_token`/`refresh_token` dans le HTML, `X-Frame-Options: DENY`, `Cache-Control: no-store`.

### 3.2 Démarrage client — Alpine + réseau simulé

Le HTML réellement rendu est chargé dans un DOM (jsdom), les scripts inline sont exécutés, le **bundle Vite de production** est monté et un faux `fetch` rejoue l'enveloppe standard de l'API. Résultat pour les 18 écrans authentifiés :

| Écran | Requêtes au démarrage | Erreur Alpine |
|---|---|---|
| Tableau de bord | `auth/me`, `reports/dashboard/company/1`, `payments?per_page=8` | aucune |
| Paiements | `auth/me`, `payments?per_page=25&page=1`, `payments/stats` | aucune |
| Détail paiement | `auth/me`, `payments/1`, `refunds/payment/1` | aucune |
| Remboursements | `auth/me`, `refunds/company/1`, `refunds/company/1/stats` | aucune |
| Portefeuille | `auth/me`, `wallet/company/1`, `…/stats`, `…/BIF/transactions` | aucune |
| Grand livre | `auth/me`, `ledger/company/1?per_page=25&page=1` | aucune |
| Clés API | `auth/me`, `api-keys/company/1?per_page=50` | aucune |
| Webhooks | `auth/me`, `webhooks/endpoints/company/1`, `webhooks/deliveries/company/1` | aucune |
| Fournisseurs | `auth/me`, `company/1/providers`, `providers/available/company/1`, `fees/company/1` | aucune |
| Équipe | `auth/me`, `users?per_page=25&page=1`, `roles-permissions/roles?per_page=50` | aucune |
| Paramètres | `auth/me`, `companies/1`, `companies/1/settings` | aucune |
| Notifications | `auth/me`, `notifications/company/1`, `notifications/templates/company/1` | aucune |
| Abonnements | `auth/me`, `subscriptions/company/1`, `subscriptions/company/1/stats` | aucune |
| Rapports | `auth/me`, `reports/dashboard/company/1`, `reports/daily/company/1?days=30` | aucune |
| Audit | `auth/me`, `audit/company/1?per_page=25&page=1` | aucune |
| Profil | `auth/me` | aucune |
| Login | aucune (formulaire pur) | aucune |

Aucune valeur `undefined` rendue, aucune erreur console, `companyId = 1` résolu avant le premier appel métier.

### 3.3 Qualité

| Contrôle | Résultat |
|---|---|
| `npm run build` (Vite 7 / Tailwind 4) | ✅ `app-DPG-2AyA.css` 59,66 kB (gzip 12,19) · `app-D7bg3ZCK.js` 133,96 kB (gzip 47,66) |
| `vendor/bin/pint --test` | ✅ **411 fichiers** conformes |
| PHPStan niveau 5 | ✅ (CI) |
| Suite PHPUnit complète | ✅ (CI, SQLite + MySQL 8.0) |
| Garde-fou routes | ✅ `≥ 180` routes `/api/v1` (CI) |
| `tests/Feature/ConsoleScreensTest.php` | 19 écrans authentifiés + 3 écrans d'auth, en-têtes et absence de secrets |
| `php -l` | ✅ sur tous les fichiers PHP touchés |

---

## 4. Deux défauts trouvés et corrigés pendant la recette

1. **Style (Pint)** — `bootstrap/app.php` utilisait un FQCN inline (`App\…\ConsoleServiceProvider::class`) et le test importait l'attribut `DataProvider` en pleine qualification. Corrigés (`99b7d6c`) ; la CI est repassée au vert.
2. **Séquencement du démarrage (bug fonctionnel)** — le contenu des pages était monté **au parse**, donc avant la fin de `boot()` : les écrans émettaient leurs premiers appels avec `companyId = null` (`/reports/dashboard/company/null`, `/wallet/company/null`…). Correctif (`c0adc7d`) : le contenu est désormais rendu dans `<template x-if="booted">` et chaque page charge soit immédiatement si `booted` est déjà vrai, soit au `$watch('booted')`. Le harnais jsdom confirme des URLs correctes sur les 18 écrans.

---

## 5. Dette assumée

- **Pas de revue visuelle par un humain** : la recette couvre le rendu et le comportement, pas l'esthétique. Un passage navigateur reste nécessaire pour valider les espacements et les états de survol.
- **Pas d'E2E navigateur** : Playwright n'est pas dans la CI ; le harnais jsdom simule le DOM et le réseau mais n'exécute pas un vrai moteur de rendu.
- **Tests de console limités au rendu** : `ConsoleScreensTest` vérifie les écrans, pas les parcours (création de paiement, rotation de clé…). Ces parcours sont couverts côté API par la suite existante.
- **Aucun contrôle de permission côté serveur** sur les routes de console : l'HTML est public par conception (aucune donnée métier), le contrôle réel est fait par `/api/v1`. Si un déploiement exige un écran privé, il suffit d'ajouter `auth` sur le groupe dans `routes/web.php`.

---

## 6. Mise en service

```bash
cd payhub-api
npm install && npm run build          # assets de la console (public/build)
php artisan migrate --seed            # données de démonstration
php artisan serve                     # http://localhost:8000/console
```

Comptes de démonstration : `admin@payhub.local` (`ChangeMe!LocalOnly2026`) et `admin@company.com` (entreprise 1, mot de passe `PAYHUB_DEMO_PASSWORD`). Variables utiles : `PAYHUB_CONSOLE_ENABLED`, `VITE_API_URL`, `PAYHUB_SUPPORT_EMAIL`. Détails complets dans [`Guide-installation.md`](Guide-installation.md).

---

## 7. Prochaine étape

**M6 — Mise en staging, production & exploitation** : environnements et secrets, Nginx + PHP-FPM, workers/scheduler supervisés, durcissement (rate limiting, CORS, rétention), observabilité (Sentry, `/up` étendu, alertes), réconciliation financière quotidienne et `RUNBOOK.md`. La console est prête à être servie en HTTPS derrière le même reverse proxy.
