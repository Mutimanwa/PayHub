Architecture Métier, Diagrammes UML et Flux Fonctionnels
1. Vision globale

Notre plateforme est un Payment Gateway SaaS.

Elle n'est ni une banque, ni un portefeuille électronique.

Elle joue le rôle d'orchestrateur entre :

les entreprises (Merchants) ;
les clients ;
les fournisseurs de paiement ;
les systèmes de notification.

Le principe est :

                        CLIENT

                           │

                           ▼

                 Site / Application

                           │

                           ▼

                Payment Gateway API

                           │

        ┌──────────────────┼──────────────────┐

        ▼                  ▼                  ▼

 Orange Money        Lumicash          Stripe

        ▼                  ▼                  ▼

             Confirmation (Webhook)

                           ▼

                 Payment Gateway API

                           ▼

                 Notification Merchant

La plateforme est toujours au centre.

2. Cas d'utilisation (Use Cases)
Super Administrateur
Connexion

↓

Créer une entreprise

↓

Créer un fournisseur

↓

Consulter les paiements

↓

Voir les rapports

↓

Consulter les logs

↓

Gérer les API Keys
Entreprise
Connexion

↓

Créer une API Key

↓

Configurer un fournisseur

↓

Créer un paiement

↓

Recevoir un webhook

↓

Voir les rapports

↓

Exporter les données
Développeur
Connexion

↓

Créer une clé Sandbox

↓

Tester les API

↓

Consulter la documentation

↓

Télécharger les SDK
Client Final
Choisir un moyen de paiement

↓

Confirmer le paiement

↓

Recevoir une confirmation
3. Diagramme de séquence — Création d'un paiement
Merchant

   │

POST /payments

   │

   ▼

API Gateway

   │

Validation

   │

   ▼

Payment Engine

   │

Choix Provider

   │

   ▼

Orange Money

   │

Paiement créé

   │

   ▼

API Gateway

   │

Réponse

   │

   ▼

Merchant
4. Diagramme de séquence — Confirmation
Client

↓

Valide le paiement

↓

Orange Money

↓

Webhook

↓

Webhook Engine

↓

Payment Engine

↓

Payment SUCCESS

↓

Notification

↓

Merchant
5. Diagramme de séquence — Remboursement
Merchant

↓

POST /refund

↓

Refund Engine

↓

Orange Money

↓

Confirmation

↓

Webhook

↓

Refund SUCCESS
6. Cycle de vie d'un paiement

Chaque transaction possède un cycle précis.

CREATED

↓

PENDING

↓

PROCESSING

↓

SUCCESS

ou

CREATED

↓

PENDING

↓

FAILED

ou

SUCCESS

↓

REFUND_PENDING

↓

REFUNDED

Tous les changements d'état sont historisés.

7. Machine à états
              CREATED
                  │
                  ▼
             VALIDATING
                  │
                  ▼
              PENDING
          ┌───────┴────────┐
          ▼                ▼
    PROCESSING          CANCELLED
          │
    ┌─────┴──────┐
    ▼            ▼
SUCCESS        FAILED
    │
    ▼
REFUND_PENDING
    │
    ▼
REFUNDED

Cette machine évite les transitions invalides (par exemple, rembourser un paiement jamais effectué).

8. Architecture interne
Controller

↓

Request Validation

↓

DTO

↓

Service

↓

Provider Resolver

↓

Provider Driver

↓

Repository

↓

Database

Chaque couche a une responsabilité unique.

9. Architecture des événements

Nous allons utiliser les Events Laravel.

PaymentCreated

↓

PaymentValidated

↓

PaymentPending

↓

PaymentSucceeded

↓

PaymentFailed

↓

RefundCreated

↓

RefundSucceeded

Ces événements permettront de déclencher :

notifications ;
audit ;
statistiques ;
webhooks.
10. Architecture des Webhooks
Provider

↓

Webhook Controller

↓

Signature Verification

↓

Webhook Service

↓

Payment Service

↓

Update Status

↓

Merchant Webhook

Les webhooks seront :

authentifiés ;
idempotents ;
journalisés.
11. Architecture des Notifications
PaymentSucceeded

↓

Notification Event

↓

Notification Queue

↓

Email

↓

SMS

↓

Webhook

↓

Push

Toutes les notifications passeront par une file d'attente.

12. Architecture des fournisseurs

Chaque fournisseur sera indépendant.

Provider

│

├── Orange Money

├── Lumicash

├── Stripe

├── PayPal

└── Future Provider

Ils implémenteront tous la même interface.

interface PaymentProviderInterface
{
    createPayment();

    checkStatus();

    refund();

    verifyWebhook();

    cancelPayment();
}

Ainsi, le moteur de paiement pourra travailler avec n'importe quel fournisseur.

13. Diagramme de composants
                    Dashboard

                         │

                         ▼

                    REST API

                         │

────────────────────────────────────────

 Authentication

 Merchant

 Payments

 Providers

 Webhooks

 Notifications

 Reports

 Audit

 Developer Portal

────────────────────────────────────────

                         │

                         ▼

 Infrastructure

 Database

 Cache

 Queue

 Mail

 Redis

 Storage
14. Flux complet d'une transaction
Client

↓

Merchant

↓

API Gateway

↓

Validation

↓

Provider Resolver

↓

Orange Money

↓

Client confirme

↓

Webhook

↓

Payment Engine

↓

SUCCESS

↓

Notification

↓

Merchant

↓

Facture

↓

Livraison
15. Scénarios d'erreur

Le système doit aussi gérer les cas où tout ne se passe pas comme prévu.

Fournisseur indisponible
Provider indisponible

↓

Retry

↓

Toujours indisponible

↓

FAILED

↓

Notification Merchant
Webhook reçu deux fois
Webhook

↓

Déjà traité ?

↓

Oui

↓

Ignorer
Échec d'envoi d'une notification
Notification

↓

Échec

↓

Queue

↓

Nouvelle tentative

↓

Échec définitif

↓

Journalisation
16. Vision cible

Une fois la V1 terminée, la plateforme devra pouvoir évoluer vers une architecture plus distribuée sans remise en cause du métier.

                     Payment Gateway

                           │

      ┌────────────────────┼────────────────────┐

      ▼                    ▼                    ▼

 Authentication      Payment Engine      Webhook Engine

      │                    │                    │

      ▼                    ▼                    ▼

 Merchant Core      Notification Engine   Reporting

      │

      ▼

 Provider Manager

      │

┌─────┼──────────┬──────────┬───────────┐

▼     ▼          ▼          ▼           ▼

Orange Lumicash Stripe PayPal Future Providers