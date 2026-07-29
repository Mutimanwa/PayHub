Standards de Développement, Conventions et Gouvernance du Projet
1. Objectif

Ce document définit les règles de développement qui devront être respectées durant tout le cycle de vie du projet.

L'objectif est de garantir que :

le code reste propre ;
l'architecture reste cohérente ;
plusieurs développeurs puissent travailler ensemble sans conflit ;
la maintenance soit simple ;
les nouvelles fonctionnalités puissent être ajoutées facilement.

Ce document constitue la référence technique de l'équipe.

2. Philosophie de développement

Notre plateforme doit respecter les principes suivants.

Clean Code

Chaque classe possède une seule responsabilité.

Une méthode ne fait qu'une seule chose.

Une fonction doit être facilement compréhensible.

SOLID

Le projet devra respecter les cinq principes SOLID.

Single Responsibility Principle
Open / Closed Principle
Liskov Substitution Principle
Interface Segregation Principle
Dependency Inversion Principle
DRY

Ne jamais dupliquer du code.

Créer un composant réutilisable.

KISS

Toujours privilégier la solution la plus simple.

YAGNI

Ne pas développer une fonctionnalité qui n'est pas encore nécessaire.

3. Architecture retenue

Le projet utilisera une architecture hybride :

Clean Architecture
Domain Driven Design (DDD)
Service Layer
Repository Pattern
Strategy Pattern
Factory Pattern
Event Driven
4. Organisation des dossiers
app/

├── Core/
├── Domain/
├── Application/
├── Infrastructure/
└── Shared/

Chaque dossier possède une responsabilité précise.

Aucun code métier ne devra être placé directement dans les Controllers.

5. Organisation des namespaces

Exemple

App\Domain\Payment\Models

App\Domain\Payment\Services

App\Domain\Merchant\Models

App\Domain\Provider\Services

App\Application\Http\Controllers\Api

App\Infrastructure\PaymentProviders

App\Shared\DTO

Cette organisation devra être respectée partout.

6. Convention de nommage
Classes

Toujours au singulier.

Exemple

Payment

Company

Provider

Refund

Webhook

Jamais

Payments

Companies

Providers
Controllers

Toujours terminés par

Controller

Exemple

PaymentController

CompanyController

WebhookController
Services

Toujours terminés par

Service

Exemple

PaymentService

WebhookService

ReportService
Repositories

Toujours terminés par

Repository
Interfaces

Toujours terminées par

Interface

Exemple

PaymentProviderInterface
DTO

Toujours terminés par

DTO

Exemple

PaymentDTO

RefundDTO
Events

Toujours au passé.

Exemple

PaymentCreated

PaymentValidated

PaymentSucceeded

PaymentFailed
Jobs

Toujours commencer par un verbe.

SendWebhookJob

VerifyPaymentJob

GenerateReportJob

RetryWebhookJob
Policies

Toujours terminer par

Policy
Requests

Toujours terminer par

Request
Resources

Toujours terminer par

Resource
7. Conventions pour les commentaires

Tous les commentaires du projet seront rédigés en français.

Les commentaires devront expliquer :

pourquoi un traitement est effectué ;
les règles métier importantes ;
les hypothèses ou contraintes particulières.

Ils ne devront pas simplement décrire ce que fait une instruction évidente.

Exemple recommandé :

// Vérifie que la transaction n'a pas déjà été traitée afin d'éviter
// un double paiement en cas de nouvelle tentative du fournisseur.

À éviter :

// Incrémente la variable.

Les commentaires seront rédigés de manière claire, concise et professionnelle.

8. Conventions Git

Nous utiliserons Git Flow simplifié.

Branches principales

main

develop

Branches secondaires

feature/

bugfix/

hotfix/

release/

Exemple

feature/payment-engine

feature/webhook

bugfix/payment-status

release/v1.0.0
9. Convention des commits

Format

type(module): description

Exemples

feat(payment): création du moteur de paiement

feat(auth): ajout de Sanctum

fix(webhook): correction de la vérification HMAC

refactor(provider): simplification du resolver

docs(api): ajout de la documentation Swagger

test(payment): ajout des tests du remboursement

Types autorisés

feat

fix

refactor

docs

style

test

perf

chore
10. Gestion des erreurs

Toutes les erreurs seront gérées de manière centralisée.

Aucun

try {

} catch {

}

ne devra retourner directement du JSON.

Toutes les exceptions passeront par le Handler Laravel.

Format unique

{
    "success": false,
    "message": "...",
    "errors": {}
}
11. Validation

Toute validation sera réalisée avec des Form Requests.

Jamais dans les Controllers.

Exemple

StorePaymentRequest

UpdateCompanyRequest

CreateRefundRequest
12. Réponses API

Toutes les réponses devront utiliser des Resources.

Jamais

return Payment::all();

Toujours

return PaymentResource::collection(...);
13. Logs

Tous les événements importants devront être journalisés.

Exemples

connexion
création d'un paiement
remboursement
erreur fournisseur
webhook reçu
clé API révoquée

Les journaux seront classés par canal.

payments

providers

security

webhooks

system
14. Transactions SQL

Toute opération critique devra être exécutée dans une transaction.

Exemple

DB::transaction(function () {
    // Création du paiement
    // Enregistrement de l'historique
    // Journalisation
});
15. Gestion des événements

Aucun service ne devra envoyer directement un e-mail.

Le service déclenche un Event.

Exemple

PaymentSucceeded

↓

Event

↓

Listener

↓

Notification

Même principe pour

SMS
Webhooks
Rapports
16. Gestion des files d'attente

Les traitements longs devront être exécutés en arrière-plan.

Exemples

Webhooks
E-mails
SMS
Rapports PDF
Exports Excel
Vérification périodique des paiements
17. Politique de sécurité

Le projet devra intégrer dès le départ :

HTTPS obligatoire en production ;
Authentification par Bearer Token ;
Clés API publiques et secrètes ;
Signature HMAC des requêtes ;
Rate Limiting ;
Rotation des clés API ;
Journalisation des accès ;
Chiffrement des données sensibles.
18. Stratégie de tests

Chaque nouvelle fonctionnalité devra être accompagnée de tests.

Tests unitaires

Services
Helpers
DTO

Tests fonctionnels

API
Paiements
Authentification
Webhooks

Tests d'intégration

Fournisseurs
Base de données
Notifications

Objectif minimal de couverture :

80 %
19. Dépendances officielles

Packages retenus

Package	Utilisation
Laravel Sanctum	Authentification API
Spatie Laravel Permission	Rôles et permissions
L5 Swagger	Documentation OpenAPI
Laravel Horizon	Supervision des files d'attente
Laravel Telescope	Débogage et inspection
Laravel Pint	Formatage du code
PHPUnit	Tests
Faker	Données de test
Laravel Excel	Exports Excel
DomPDF	Génération de PDF

L'ajout d'une nouvelle dépendance devra être justifié et validé.

20. Convention des migrations

Toutes les migrations respecteront les règles suivantes :

clés primaires avec id()
clés étrangères avec contraintes explicites
index sur les colonnes de recherche
softDeletes() lorsque la suppression logique est pertinente
timestamps() systématiques

Les noms des tables seront au pluriel (payments, companies, providers), tandis que les modèles resteront au singulier (Payment, Company, Provider).

21. Convention des API

Toutes les routes seront versionnées.

Exemple

/api/v1/payments

Les noms seront :

en anglais ;
au pluriel ;
cohérents avec REST.

Les verbes HTTP devront être utilisés correctement :

GET : lecture
POST : création
PATCH : modification partielle
PUT : remplacement complet (si nécessaire)
DELETE : suppression
22. Politique de documentation

Chaque module devra contenir :

une description de son rôle ;
ses dépendances ;
ses événements ;
ses services ;
les endpoints exposés ;
les règles métier principales.

La documentation sera maintenue en parallèle du code.

23. Versionnement

Nous appliquerons le Semantic Versioning.

Exemple

v1.0.0

v1.1.0

v1.2.0

v2.0.0
MAJOR : changements incompatibles.
MINOR : nouvelles fonctionnalités compatibles.
PATCH : corrections de bugs.
24. Vision à long terme

La plateforme devra pouvoir évoluer sans refonte majeure.

Les objectifs de la V2 et au-delà incluent :

architecture orientée événements plus poussée ;
prise en charge de nouveaux fournisseurs de paiement ;
paiements récurrents et abonnements ;
liens de paiement ;
portail développeur complet ;
gestion multi-devises et multi-pays ;
moteur de détection de fraude ;
évolution éventuelle vers des microservices si le volume de transactions le justifie.