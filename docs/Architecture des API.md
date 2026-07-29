Architecture des API (API Contract)
1. Philosophie

Notre API doit respecter plusieurs principes.

API First

Toute fonctionnalité de la plateforme est accessible par API.

Le tableau de bord utilisera également cette API.

Dashboard

↓

API REST

↓

Services

↓

Database

Le frontend n'accède jamais directement à la base de données.

Versionnement

Toutes les routes seront versionnées.

/api/v1/

Demain :

/api/v2/

sans casser les intégrations existantes.

Ressources REST

Toutes les ressources suivent la même convention.

Exemple :

GET     /payments

GET     /payments/{id}

POST    /payments

PATCH   /payments/{id}

DELETE  /payments/{id}
2. Organisation des endpoints
/api/v1

│

├── auth

├── merchants

├── users

├── api-keys

├── providers

├── payments

├── refunds

├── webhooks

├── reports

├── notifications

├── dashboard

└── developer
3. Module Auth
Login
POST /auth/login

Réponse

{
    "token":"...",
    "expires_at":"..."
}
Logout
POST /auth/logout
Profil
GET /auth/me
Rafraîchir un jeton
POST /auth/refresh
4. Entreprises

Créer

POST /companies

Lister

GET /companies

Modifier

PATCH /companies/{id}

Suspendre

PATCH /companies/{id}/suspend

Réactiver

PATCH /companies/{id}/activate
5. Utilisateurs
GET /users

POST /users

PATCH /users/{id}

DELETE /users/{id}
6. API Keys

Créer

POST /api-keys

Réponse

{
    "public_key":"pk_xxxxxxxxx",

    "secret_key":"sk_xxxxxxxxx"
}

Lister

GET /api-keys

Révoquer

DELETE /api-keys/{id}

Rotation

POST /api-keys/{id}/rotate
7. Fournisseurs
GET /providers

Activer

POST /providers/{id}/enable

Configurer

PATCH /providers/{id}

Tester

POST /providers/{id}/test
8. Paiements

Créer un paiement

POST /payments

Body

{
    "amount":100,

    "currency":"USD",

    "provider":"orange-money",

    "reference":"CMD001",

    "customer":{

        "name":"Jean",

        "phone":"+25779xxxxxx"

    }
}

Réponse

{
    "payment_id":"pay_xxxxx",

    "status":"PENDING",

    "checkout_url":"..."
}

Liste

GET /payments

Détail

GET /payments/{id}

Recherche

GET /payments?status=SUCCESS

Annulation

POST /payments/{id}/cancel

Vérification

GET /payments/{id}/status
9. Remboursements

Créer

POST /refunds

Liste

GET /refunds

Détail

GET /refunds/{id}
10. Webhooks

Réception

POST /webhooks/provider/{provider}

Exemple

POST /webhooks/provider/orange-money

Webhook Merchant

POST https://merchant.com/webhook

Notre plateforme envoie :

{
    "payment":"pay_xxx",

    "status":"SUCCESS"
}
11. Rapports

Transactions

GET /reports/payments

Chiffre d'affaires

GET /reports/revenue

Par fournisseur

GET /reports/providers

Par période

GET /reports?from=...&to=...
12. Notifications
GET /notifications

Relancer

POST /notifications/{id}/retry
13. Dashboard
GET /dashboard

Réponse

{
    "payments_today":120,

    "revenue":5000,

    "success_rate":98.2
}
14. Développeur

Documentation

GET /developer/docs

SDK

GET /developer/sdk

Sandbox

GET /developer/sandbox
15. Codes HTTP

Nous utiliserons systématiquement les mêmes codes.

Code	Signification
200	Succès
201	Création
202	Traitement en cours
204	Aucune réponse
400	Requête invalide
401	Non authentifié
403	Accès interdit
404	Ressource inexistante
409	Conflit
422	Erreur de validation
429	Trop de requêtes
500	Erreur interne
16. Format des réponses

Toutes les réponses utiliseront le même format.

Succès

{
    "success": true,
    "message": "Payment created successfully.",
    "data": {},
    "meta": {}
}

Erreur

{
    "success": false,
    "message": "Validation failed.",
    "errors": {}
}

Cela simplifie le travail des développeurs qui intégreront ton API.

17. Authentification

Pour les entreprises :

Authorization: Bearer TOKEN

Pour les appels API publics :

X-PUBLIC-KEY: pk_xxxxxxxxx

Pour sécuriser les requêtes :

X-SIGNATURE: HMAC_SHA256(...)
18. Idempotence

Les paiements ne doivent jamais être créés deux fois.

Chaque création de paiement devra accepter un en-tête :

Idempotency-Key: 4e4b2b...

Si une requête identique est renvoyée à cause d'un problème réseau, la plateforme retournera le même résultat au lieu de créer une seconde transaction. C'est une pratique utilisée par Stripe et d'autres passerelles de paiement.

19. Rate Limiting

Chaque entreprise disposera d'un quota configurable.

Exemple :

100 requêtes/minute pour l'offre Starter.
500 requêtes/minute pour l'offre Business.
2 000 requêtes/minute pour l'offre Enterprise.

Ces limites pourront être personnalisées par entreprise.

20. Journalisation et traçabilité

Chaque requête recevra un identifiant unique (Request-ID) propagé dans les logs.

Pour chaque appel, nous conserverons :

la date et l'heure ;
l'entreprise ;
l'utilisateur ou la clé API ;
l'adresse IP ;
le temps de traitement ;
le code HTTP ;
l'identifiant de corrélation.

Cette approche facilitera le débogage, le support et l'audit.