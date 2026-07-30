<?php

/**
 * Énumération des permissions du système
 * Utilisé pour la gestion des rôles et permissions
 */
namespace App\Shared\Enums;

enum PermissionEnum: string
{
    // Permissions générales
    case VIEW_DASHBOARD = 'view_dashboard';
    
    // Permissions des entreprises
    case VIEW_COMPANIES = 'view_companies';
    case CREATE_COMPANY = 'create_company';
    case UPDATE_COMPANY = 'update_company';
    case DELETE_COMPANY = 'delete_company';
    case SUSPEND_COMPANY = 'suspend_company';
    
    // Permissions des utilisateurs
    case VIEW_USERS = 'view_users';
    case CREATE_USER = 'create_user';
    case UPDATE_USER = 'update_user';
    case DELETE_USER = 'delete_user';
    
    // Permissions des rôles
    case VIEW_ROLES = 'view_roles';
    case CREATE_ROLE = 'create_role';
    case UPDATE_ROLE = 'update_role';
    case DELETE_ROLE = 'delete_role';
    case ASSIGN_PERMISSIONS = 'assign_permissions';
    
    // Permissions des paiements
    case VIEW_PAYMENTS = 'view_payments';
    case CREATE_PAYMENT = 'create_payment';
    case CANCEL_PAYMENT = 'cancel_payment';
    case REFUND_PAYMENT = 'refund_payment';
    case EXPORT_PAYMENTS = 'export_payments';
    
    // Permissions des API Keys
    case VIEW_API_KEYS = 'view_api_keys';
    case CREATE_API_KEY = 'create_api_key';
    case REVOKE_API_KEY = 'revoke_api_key';
    case ROTATE_API_KEY = 'rotate_api_key';
    
    // Permissions des fournisseurs
    case VIEW_PROVIDERS = 'view_providers';
    case CREATE_PROVIDER = 'create_provider';
    case UPDATE_PROVIDER = 'update_provider';
    case DELETE_PROVIDER = 'delete_provider';
    case CONFIGURE_PROVIDER = 'configure_provider';
    
    // Permissions des webhooks
    case VIEW_WEBHOOKS = 'view_webhooks';
    case CREATE_WEBHOOK = 'create_webhook';
    case UPDATE_WEBHOOK = 'update_webhook';
    case DELETE_WEBHOOK = 'delete_webhook';
    case RETRY_WEBHOOK = 'retry_webhook';
    
    // Permissions des rapports
    case VIEW_REPORTS = 'view_reports';
    case GENERATE_REPORTS = 'generate_reports';
    case EXPORT_REPORTS = 'export_reports';
    
    // Permissions des notifications
    case VIEW_NOTIFICATIONS = 'view_notifications';
    case SEND_NOTIFICATIONS = 'send_notifications';
    
    // Permissions d'audit
    case VIEW_AUDIT_LOGS = 'view_audit_logs';
    case EXPORT_AUDIT_LOGS = 'export_audit_logs';
    
    // Permissions système
    case VIEW_SYSTEM_LOGS = 'view_system_logs';
    case CONFIGURE_SYSTEM = 'configure_system';
    case MANAGE_BACKUP = 'manage_backup';
    
    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match($this) {
            self::VIEW_DASHBOARD => 'Voir le tableau de bord',
            
            self::VIEW_COMPANIES => 'Voir les entreprises',
            self::CREATE_COMPANY => 'Créer une entreprise',
            self::UPDATE_COMPANY => 'Modifier une entreprise',
            self::DELETE_COMPANY => 'Supprimer une entreprise',
            self::SUSPEND_COMPANY => 'Suspendre une entreprise',
            
            self::VIEW_USERS => 'Voir les utilisateurs',
            self::CREATE_USER => 'Créer un utilisateur',
            self::UPDATE_USER => 'Modifier un utilisateur',
            self::DELETE_USER => 'Supprimer un utilisateur',
            
            self::VIEW_ROLES => 'Voir les rôles',
            self::CREATE_ROLE => 'Créer un rôle',
            self::UPDATE_ROLE => 'Modifier un rôle',
            self::DELETE_ROLE => 'Supprimer un rôle',
            self::ASSIGN_PERMISSIONS => 'Assigner des permissions',
            
            self::VIEW_PAYMENTS => 'Voir les paiements',
            self::CREATE_PAYMENT => 'Créer un paiement',
            self::CANCEL_PAYMENT => 'Annuler un paiement',
            self::REFUND_PAYMENT => 'Rembourser un paiement',
            self::EXPORT_PAYMENTS => 'Exporter les paiements',
            
            self::VIEW_API_KEYS => 'Voir les clés API',
            self::CREATE_API_KEY => 'Créer une clé API',
            self::REVOKE_API_KEY => 'Révoquer une clé API',
            self::ROTATE_API_KEY => 'Faire une rotation de clé',
            
            self::VIEW_PROVIDERS => 'Voir les fournisseurs',
            self::CREATE_PROVIDER => 'Créer un fournisseur',
            self::UPDATE_PROVIDER => 'Modifier un fournisseur',
            self::DELETE_PROVIDER => 'Supprimer un fournisseur',
            self::CONFIGURE_PROVIDER => 'Configurer un fournisseur',
            
            self::VIEW_WEBHOOKS => 'Voir les webhooks',
            self::CREATE_WEBHOOK => 'Créer un webhook',
            self::UPDATE_WEBHOOK => 'Modifier un webhook',
            self::DELETE_WEBHOOK => 'Supprimer un webhook',
            self::RETRY_WEBHOOK => 'Relancer un webhook',
            
            self::VIEW_REPORTS => 'Voir les rapports',
            self::GENERATE_REPORTS => 'Générer des rapports',
            self::EXPORT_REPORTS => 'Exporter des rapports',
            
            self::VIEW_NOTIFICATIONS => 'Voir les notifications',
            self::SEND_NOTIFICATIONS => 'Envoyer des notifications',
            
            self::VIEW_AUDIT_LOGS => 'Voir les journaux d\'audit',
            self::EXPORT_AUDIT_LOGS => 'Exporter les journaux d\'audit',
            
            self::VIEW_SYSTEM_LOGS => 'Voir les journaux système',
            self::CONFIGURE_SYSTEM => 'Configurer le système',
            self::MANAGE_BACKUP => 'Gérer les sauvegardes',
        };
    }

    /**
     * Retourne le groupe de la permission
     */
    public function group(): string
    {
        return match($this) {
            self::VIEW_DASHBOARD => 'Dashboard',
            
            self::VIEW_COMPANIES, self::CREATE_COMPANY, self::UPDATE_COMPANY, 
            self::DELETE_COMPANY, self::SUSPEND_COMPANY => 'Entreprises',
            
            self::VIEW_USERS, self::CREATE_USER, self::UPDATE_USER, self::DELETE_USER => 'Utilisateurs',
            
            self::VIEW_ROLES, self::CREATE_ROLE, self::UPDATE_ROLE, 
            self::DELETE_ROLE, self::ASSIGN_PERMISSIONS => 'Rôles et Permissions',
            
            self::VIEW_PAYMENTS, self::CREATE_PAYMENT, self::CANCEL_PAYMENT, 
            self::REFUND_PAYMENT, self::EXPORT_PAYMENTS => 'Paiements',
            
            self::VIEW_API_KEYS, self::CREATE_API_KEY, self::REVOKE_API_KEY, 
            self::ROTATE_API_KEY => 'Clés API',
            
            self::VIEW_PROVIDERS, self::CREATE_PROVIDER, self::UPDATE_PROVIDER, 
            self::DELETE_PROVIDER, self::CONFIGURE_PROVIDER => 'Fournisseurs',
            
            self::VIEW_WEBHOOKS, self::CREATE_WEBHOOK, self::UPDATE_WEBHOOK, 
            self::DELETE_WEBHOOK, self::RETRY_WEBHOOK => 'Webhooks',
            
            self::VIEW_REPORTS, self::GENERATE_REPORTS, self::EXPORT_REPORTS => 'Rapports',
            
            self::VIEW_NOTIFICATIONS, self::SEND_NOTIFICATIONS => 'Notifications',
            
            self::VIEW_AUDIT_LOGS, self::EXPORT_AUDIT_LOGS => 'Audit',
            
            self::VIEW_SYSTEM_LOGS, self::CONFIGURE_SYSTEM, self::MANAGE_BACKUP => 'Système',
        };
    }
}