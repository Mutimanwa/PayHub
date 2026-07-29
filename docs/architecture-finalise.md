# Architecture finale PayHub

## Structure retenue

- Domain : contient les bounded contexts métier
- Application : orchestre les cas d’usage et les contrôleurs
- Infrastructure : implémentations techniques et intégrations externes
- Shared : composants réutilisables transverses
- Core : abstractions et logique commune

## Dossiers principaux

app/
├── Domain/
│   ├── Identity/Models
│   ├── Merchant/
│   ├── Payment/
│   ├── Provider/
│   ├── Webhook/
│   ├── Reporting/
│   ├── Audit/
│   ├── Notification/
│   └── Developer/
├── Application/
│   ├── Http/Controllers
│   ├── Console
│   ├── Jobs
│   ├── Events
│   ├── Listeners
│   └── Commands
├── Infrastructure/
│   ├── Database
│   ├── Cache
│   ├── Queue
│   ├── Mail
│   ├── PaymentProviders
│   ├── Storage
│   └── Security
├── Shared/
│   ├── DTO
│   ├── Helpers
│   ├── Traits
│   ├── Exceptions
│   ├── Enums
│   └── Support
└── Core
