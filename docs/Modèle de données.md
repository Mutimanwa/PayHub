Modèle de Données (Data Model)
1. Philosophie

Notre base de données doit répondre à plusieurs contraintes :

Multi-entreprises (Multi-Tenant)
Multi-fournisseurs de paiement
Multi-utilisateurs
Multi-devises
Historique complet des transactions
Journalisation (Audit)
Haute évolutivité
Intégrité des données

Le principe est simple :

Une entreprise possède plusieurs utilisateurs, plusieurs clés API, plusieurs transactions et plusieurs configurations. Une transaction peut être traitée par un fournisseur de paiement et générer plusieurs événements (logs, webhooks, notifications).

2. Vue d'ensemble des domaines
Identity
│
├── users
├── roles
├── permissions
└── api_keys

Merchant
│
├── companies
├── company_users
├── company_settings
└── wallets

Payment
│
├── payments
├── payment_items
├── refunds
├── payment_status_history
└── payment_metadata

Provider
│
├── providers
├── provider_credentials
└── provider_logs

Webhook
│
├── webhooks
└── webhook_attempts

Notification
│
├── notifications
└── notification_logs

Audit
│
├── audit_logs
└── activity_logs

Reporting
│
└── reports_cache
3. Les entités principales
Companies

C'est le cœur du système.

Company

id

uuid

name

email

phone

country

currency

status

website

logo

created_at

Une entreprise peut posséder :

plusieurs utilisateurs
plusieurs API Keys
plusieurs paiements
plusieurs webhooks
plusieurs fournisseurs
Users
User

id

uuid

company_id

role_id

firstname

lastname

email

password

status

last_login

created_at
Roles
Admin

Manager

Developer

Accountant

Viewer
Permissions
Create Payment

Refund Payment

Create API Key

View Reports

Manage Users

Manage Providers

Manage Webhooks
4. Authentification
API Keys
ApiKey

id

company_id

name

public_key

secret_key

sandbox

expires_at

last_used_at

status

Une entreprise pourra créer plusieurs clés.

Exemple

Mobile App

Website

ERP

POS

Chaque application possède sa propre clé.

5. Fournisseurs de paiement
Provider

id

name

slug

type

status

supports_refund

supports_webhook

supports_recurring

created_at

Exemple

Orange Money

Lumicash

Stripe

PayPal
6. Configuration des fournisseurs

Toutes les entreprises n'utilisent pas les mêmes fournisseurs.

CompanyProvider

id

company_id

provider_id

merchant_id

client_id

client_secret

api_key

webhook_secret

mode

status

Cette table relie une entreprise à un fournisseur.

7. Paiements

C'est la table la plus importante.

Payment

id

uuid

company_id

provider_id

reference

external_reference

amount

currency

fee

net_amount

status

payment_method

customer_name

customer_email

customer_phone

provider_transaction_id

provider_reference

expires_at

paid_at

created_at

Remarque : external_reference est la référence envoyée par le commerçant (ex. numéro de commande), tandis que provider_transaction_id est l'identifiant renvoyé par le fournisseur de paiement.

8. Historique des statuts

Une transaction ne doit jamais perdre son historique.

PaymentStatusHistory

id

payment_id

old_status

new_status

reason

created_by

created_at

Exemple

Pending

↓

Processing

↓

Success
9. Remboursements
Refund

id

payment_id

reference

amount

reason

status

provider_refund_id

created_at
10. Webhooks

Chaque notification reçue sera conservée.

Webhook

id

payment_id

provider_id

event

signature

payload

status

received_at
11. Tentatives de Webhook
WebhookAttempt

id

webhook_id

attempt

response_code

response_body

success

created_at
12. Notifications
Notification

id

company_id

payment_id

type

recipient

status

sent_at

Types

Email

SMS

Webhook

Push
13. Journal d'audit

Tout sera enregistré.

AuditLog

id

company_id

user_id

action

resource

resource_id

ip

user_agent

created_at

Exemple

Create Payment

Delete API Key

Login

Logout

Refund

Update Company
14. Journal technique
ProviderLog

id

provider_id

payment_id

request

response

duration

status

created_at

Cette table sera précieuse pour diagnostiquer les erreurs de communication avec les fournisseurs.

15. Paramètres de l'entreprise
CompanySetting

id

company_id

timezone

currency

language

webhook_url

callback_url

theme

created_at
16. Relations principales
Company

│

├──────── Users

├──────── API Keys

├──────── Payments

├──────── Providers

├──────── Notifications

├──────── Reports

└──────── Audit Logs



Payment

│

├──────── Status History

├──────── Refunds

├──────── Webhooks

├──────── Provider Logs

└──────── Notifications
17. Diagramme simplifié
                     Company

                        │

      ┌─────────────────┼────────────────┐

      ▼                 ▼                ▼

    Users           API Keys        Providers

                                            │

                                            ▼

                                       Payments

                                            │

          ┌──────────────┬──────────────┬─────────────┐

          ▼              ▼              ▼

    StatusHistory     Refunds      ProviderLogs

          │

          ▼

      Webhooks

          │

          ▼

     Notifications

          │

          ▼

       Audit Logs
18. Évolutions prévues

Le modèle est pensé pour intégrer facilement :

plusieurs devises ;
plusieurs pays ;
des abonnements (paiements récurrents) ;
des liens de paiement (Payment Links) ;
des paiements fractionnés ;
plusieurs comptes marchands par entreprise ;
plusieurs environnements (Sandbox/Production) ;
plusieurs fournisseurs simultanément.