Cahier des charges fonctionnel
Projet

Nom provisoire : PayHub API (à définir)

Type de projet :
Plateforme SaaS de passerelle de paiement (Payment Gateway) multi-entreprises développée avec Laravel 12.

1. Que veut-on construire ?

Nous voulons construire une plateforme de paiement centralisée permettant à des entreprises (e-commerce, écoles, hôpitaux, ERP, applications mobiles, etc.) d'intégrer un seul API afin d'accepter plusieurs moyens de paiement sans avoir à développer une intégration spécifique pour chaque fournisseur.

La plateforme jouera le rôle de Payment Gateway.

Elle sera responsable de :

l'authentification des entreprises ;
la création des transactions ;
la communication avec les fournisseurs de paiement ;
la réception des confirmations (webhooks) ;
le suivi des paiements ;
les remboursements ;
la génération de rapports ;
la journalisation ;
la sécurité.

La plateforme ne détiendra pas directement les fonds. Les paiements seront exécutés par les fournisseurs partenaires (Orange Money, Lumicash, Stripe, banques, etc.).

2. Pourquoi construire cette plateforme ?

Aujourd'hui, lorsqu'une entreprise souhaite accepter plusieurs moyens de paiement, elle doit intégrer chaque fournisseur séparément.

Par exemple :

Une boutique en ligne

↓

Orange Money API

↓

Lumicash API

↓

Stripe API

↓

PayPal API

↓

Visa API

Chaque fournisseur possède :

sa propre documentation ;
son système d'authentification ;
ses formats de données ;
ses webhooks ;
ses contraintes techniques.

Cela augmente fortement le coût et le temps de développement.

Notre plateforme résout ce problème en proposant une API unique.

Le développeur intégrera uniquement notre API.

Notre plateforme se chargera ensuite de communiquer avec les fournisseurs appropriés.

3. Quels sont les objectifs ?
Objectif principal

Créer une passerelle de paiement moderne, sécurisée, modulaire et évolutive.

Objectifs spécifiques
centraliser les paiements ;
simplifier l'intégration pour les développeurs ;
gérer plusieurs entreprises ;
connecter plusieurs fournisseurs ;
standardiser les réponses API ;
assurer la sécurité des transactions ;
fournir des rapports détaillés ;
permettre l'ajout de nouveaux fournisseurs sans modifier le cœur du système.
4. Qui utilisera la plateforme ?

Nous identifions plusieurs catégories d'utilisateurs.

Super Administrateur

Il gère la plateforme.

Responsabilités :

gérer les entreprises ;
gérer les fournisseurs de paiement ;
consulter les transactions ;
surveiller les performances ;
gérer les commissions ;
consulter les journaux d'audit ;
superviser la sécurité.
Entreprise (Merchant)

Elle utilise la plateforme pour recevoir des paiements.

Exemples :

boutique e-commerce ;
école ;
université ;
pharmacie ;
hôpital ;
ERP ;
application mobile ;
plateforme SaaS.

Elle peut :

créer des paiements ;
consulter ses transactions ;
récupérer ses clés API ;
configurer ses webhooks ;
gérer ses collaborateurs ;
exporter ses rapports.
Développeur

Il intègre la plateforme dans une application.

Il peut :

générer des clés API ;
consulter la documentation ;
utiliser l'environnement Sandbox ;
tester les endpoints ;
consulter les journaux techniques.
Client final

C'est l'utilisateur qui effectue un paiement.

Il peut :

lancer un paiement ;
suivre son statut ;
recevoir une confirmation.

Il n'aura pas accès au back-office.

5. Que pourra faire chaque utilisateur ?
Fonctionnalité	Super Admin	Entreprise	Développeur	Client
Gérer les entreprises	✔	✖	✖	✖
Gérer les utilisateurs	✔	✔	✖	✖
Générer des API Keys	✔	✔	✔	✖
Effectuer un paiement	✖	✔ (via API)	✔ (tests)	✔
Consulter les paiements	✔	✔	✔ (sandbox)	✔ (si autorisé)
Configurer les webhooks	✔	✔	✔	✖
Voir les rapports	✔	✔	✖	✖
Consulter les logs	✔	✔ (limités)	✔ (techniques)	✖
Gérer les fournisseurs	✔	✖	✖	✖
6. Quels sont les cas particuliers ?

Le système devra gérer notamment :

Paiement refusé

Le fournisseur rejette la transaction.

Paiement en attente

Le client n'a pas encore confirmé son paiement.

Paiement expiré

Le délai de confirmation est dépassé.

Double notification (Webhook)

Le fournisseur envoie deux fois la même confirmation.

La plateforme devra ignorer les doublons.

Panne d'un fournisseur

Si un fournisseur est indisponible :

journaliser l'erreur ;
notifier l'entreprise ;
prévoir une stratégie de reprise ou un basculement si possible.
Remboursement

Une entreprise souhaite rembourser une transaction.

Le système devra conserver un historique complet.

Rotation des clés API

Une entreprise renouvelle ses identifiants.

Les anciennes clés doivent être révoquées.

Limitation du débit

Empêcher les abus grâce au Rate Limiting.

7. Quelles sont les limites ?

Le projet ne sera pas une banque.

Il ne :

stockera pas les fonds des clients ;
n'émettra pas de cartes bancaires ;
ne créera pas de comptes bancaires ;
ne réalisera pas de compensation interbancaire ;
ne remplacera pas les fournisseurs de paiement.

La plateforme sera une passerelle d'orchestration entre les entreprises et les prestataires de paiement.

8. Comment le projet évoluera ?

L'architecture est pensée pour accompagner la croissance.

Phase 1
API Gateway
Entreprises
Paiements
Orange Money
Lumicash
Tableau de bord
Rapports
Phase 2
Stripe
PayPal
Visa
Mastercard
Sandbox développeur
Documentation interactive
Phase 3
Gestion multi-devises
Remboursements avancés
Paiements récurrents (abonnements)
Liens de paiement
Facturation
Portail développeur
Phase 4
Détection de fraude
Scoring des risques
Webhooks avancés
Files d'attente distribuées
Monitoring temps réel
Architecture orientée événements
Phase 5
Évolution vers des microservices si le volume de transactions le justifie.
9. Principes d'architecture

Le projet reposera sur les principes suivants :

API First : toute fonctionnalité est pensée d'abord comme une API.
Modularité : chaque domaine métier est isolé.
Extensibilité : ajout d'un nouveau fournisseur sans modifier le moteur de paiement.
Sécurité : authentification forte, signatures HMAC, journalisation et contrôle des accès.
Traçabilité : chaque transaction et chaque action sont historisées.
Scalabilité : utilisation de files d'attente, d'événements et d'une architecture prête à évoluer.