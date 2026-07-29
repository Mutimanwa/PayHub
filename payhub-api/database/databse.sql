-- =====================================================
-- PAYHUB PAYMENT GATEWAY DATABASE
-- Version : 2.0 (Production Ready)
-- SGBD : MySQL 8+ / MariaDB 10.5+
-- =====================================================

CREATE DATABASE IF NOT EXISTS payhub
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE payhub;

-- -----------------------------------------------------
-- 1. SECURITE & AUTORISATIONS
-- -----------------------------------------------------
CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(role_id, permission_id),
    FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE
);

-- -----------------------------------------------------
-- 2. ENTREPRISES, UTILISATEURS & PORTEFEUILLES
-- -----------------------------------------------------
CREATE TABLE companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(30) NULL,
    country VARCHAR(100) DEFAULT 'BDI',
    website VARCHAR(255) NULL,
    logo VARCHAR(255) NULL,
    status ENUM('pending', 'active', 'inactive', 'suspended') DEFAULT 'pending',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_companies_status (status)
);

CREATE TABLE wallets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'USD',
    balance DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    ledger_balance DECIMAL(18,4) NOT NULL DEFAULT 0.0000, -- Solde en attente de compensation
    status ENUM('active', 'frozen') DEFAULT 'active',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_company_currency (company_id, currency)
);

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    status ENUM('active', 'inactive', 'blocked') DEFAULT 'active',
    last_login_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(role_id) REFERENCES roles(id)
);

CREATE TABLE api_keys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    public_key VARCHAR(255) NOT NULL UNIQUE,
    secret_key VARCHAR(255) NOT NULL,
    environment ENUM('sandbox', 'production') DEFAULT 'sandbox',
    status ENUM('active', 'revoked') DEFAULT 'active',
    expires_at TIMESTAMP NULL,
    last_used_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_api_keys_lookup (public_key, environment, status)
);

-- -----------------------------------------------------
-- 3. FOURNISSEURS DE PAIEMENT & CONFIGURATION
-- -----------------------------------------------------
CREATE TABLE providers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    type ENUM('mobile_money', 'card', 'bank') NOT NULL,
    supports_refund BOOLEAN DEFAULT FALSE,
    supports_webhook BOOLEAN DEFAULT TRUE,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE company_providers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NOT NULL,
    merchant_id VARCHAR(255) NULL,
    client_id VARCHAR(255) NULL,
    client_secret VARCHAR(255) NULL,
    api_key VARCHAR(255) NULL,
    webhook_secret VARCHAR(255) NULL,
    mode ENUM('sandbox', 'production') DEFAULT 'sandbox',
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(provider_id) REFERENCES providers(id)
);

-- -----------------------------------------------------
-- 4. CORE PAYMENT ENGINE & RETRAITS
-- -----------------------------------------------------
CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    company_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NULL,
    reference VARCHAR(100) NOT NULL UNIQUE, -- Référence marchande payhub (ex: pay_123456)
    external_reference VARCHAR(100) NULL, -- Référence propre à l'application du marchand
    provider_transaction_id VARCHAR(255) NULL, -- ID chez M-Pesa / Stripe / Orange
    
    amount DECIMAL(15,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'USD',
    fee DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    net_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    
    payment_method VARCHAR(50) NULL,
    environment ENUM('sandbox', 'production') NOT NULL DEFAULT 'sandbox',
    status ENUM('created', 'pending', 'processing', 'success', 'failed', 'cancelled', 'refunded') DEFAULT 'created',
    
    customer_name VARCHAR(150) NULL,
    customer_email VARCHAR(150) NULL,
    customer_phone VARCHAR(50) NULL,
    
    idempotency_key VARCHAR(255) NULL,
    metadata JSON NULL, -- Données personnalisées transmises par l'entreprise
    
    expires_at TIMESTAMP NULL,
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY(company_id) REFERENCES companies(id),
    FOREIGN KEY(provider_id) REFERENCES providers(id),
    INDEX idx_payments_lookup (company_id, environment, status),
    INDEX idx_payments_idempotency (company_id, idempotency_key)
);

CREATE TABLE payment_status_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    old_status VARCHAR(50) NULL,
    new_status VARCHAR(50) NOT NULL,
    reason TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE
);

CREATE TABLE refunds (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    payment_id BIGINT UNSIGNED NOT NULL,
    reference VARCHAR(100) NOT NULL UNIQUE,
    amount DECIMAL(15,2) NOT NULL,
    reason TEXT NULL,
    status ENUM('pending', 'success', 'failed') DEFAULT 'pending',
    provider_refund_id VARCHAR(255) NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id)
);

CREATE TABLE payouts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    company_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    currency VARCHAR(10) NOT NULL DEFAULT 'USD',
    payout_method ENUM('bank', 'mobile_money') NOT NULL,
    destination_details JSON NOT NULL, -- Numéro IBAN ou compte Mobile Money
    status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
    processed_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id)
);

-- -----------------------------------------------------
-- 5. WEBHOOK ENGINE (SORTANTS & ENTRANTS)
-- -----------------------------------------------------

-- Endpoints enregistrés par les entreprises clients
CREATE TABLE merchant_webhook_endpoints (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    url VARCHAR(255) NOT NULL,
    secret VARCHAR(255) NOT NULL, -- Clé de signature HMAC
    environment ENUM('sandbox', 'production') DEFAULT 'sandbox',
    events JSON NOT NULL, -- Ex: ["payment.success", "payment.failed"]
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE
);

-- Webhooks envoyés par PayHub aux entreprises
CREATE TABLE merchant_webhook_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    event VARCHAR(100) NOT NULL,
    payload JSON NOT NULL,
    response_code INT NULL,
    response_body TEXT NULL,
    attempts INT DEFAULT 1,
    status ENUM('pending', 'delivered', 'failed') DEFAULT 'pending',
    next_retry_at TIMESTAMP NULL,
    delivered_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id),
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL
);

-- Webhooks reçus des fournisseurs (M-Pesa, Orange, etc.)
CREATE TABLE provider_webhooks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    event VARCHAR(100) NULL,
    payload JSON NOT NULL,
    status ENUM('received', 'processed', 'failed') DEFAULT 'received',
    received_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_id) REFERENCES providers(id),
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL
);

-- -----------------------------------------------------
-- 6. AUDIT & LOGS
-- -----------------------------------------------------
CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NULL,
    user_id BIGINT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    resource VARCHAR(100) NOT NULL,
    resource_id BIGINT NULL,
    ip_address VARCHAR(50) NULL,
    user_agent TEXT NULL,
    payload JSON NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE provider_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    request JSON NOT NULL,
    response JSON NULL,
    duration_ms INT NULL,
    http_code INT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_id) REFERENCES providers(id),
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL
);

-- -----------------------------------------------------
-- 7. TABLES COMPLEMENTAIRES 
-- -----------------------------------------------------
-- Paramètres spécifiques à une entreprise
CREATE TABLE company_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    timezone VARCHAR(64) DEFAULT 'UTC',
    currency VARCHAR(10) DEFAULT 'USD',
    language VARCHAR(10) DEFAULT 'fr',
    webhook_url VARCHAR(255) NULL,
    callback_url VARCHAR(255) NULL,
    theme VARCHAR(50) DEFAULT 'default',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE
);

-- Ligne d'éléments d'un paiement (panier, facturation)
CREATE TABLE payment_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    description VARCHAR(255) NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    unit_price DECIMAL(15,2) NOT NULL,
    total_price DECIMAL(15,2) NOT NULL,
    metadata JSON NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE
);

-- Paires clé/valeur additionnelles pour un paiement (si besoin)
CREATE TABLE payment_metadata (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    `key` VARCHAR(191) NOT NULL,
    `value` TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE,
    UNIQUE KEY uk_payment_meta (payment_id, `key`)
);

-- Notifications vers les entreprises / utilisateurs
CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    `type` VARCHAR(50) NOT NULL, -- email, sms, webhook, push
    recipient VARCHAR(255) NOT NULL,
    status ENUM('pending','sent','failed') DEFAULT 'pending',
    sent_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id),
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL
);

CREATE TABLE notification_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    notification_id BIGINT UNSIGNED NOT NULL,
    attempt INT DEFAULT 1,
    response_code INT NULL,
    response_body TEXT NULL,
    success BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(notification_id) REFERENCES notifications(id) ON DELETE CASCADE
);

-- Tentatives d'appel des webhooks fournisseurs (détail)
CREATE TABLE webhook_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_webhook_id BIGINT UNSIGNED NOT NULL,
    attempt INT DEFAULT 1,
    response_code INT NULL,
    response_body TEXT NULL,
    success BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_webhook_id) REFERENCES provider_webhooks(id) ON DELETE CASCADE
);

-- Cache / pré-calcul des rapports
CREATE TABLE reports_cache (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NULL,
    report_type VARCHAR(100) NOT NULL,
    params JSON NULL,
    cached_data JSON NOT NULL,
    generated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE SET NULL,
    INDEX idx_reports_company (company_id, report_type)
);

-- -----------------------------------------------------
-- DATA INITIALES
-- -----------------------------------------------------
INSERT INTO roles (name, description) VALUES
('super_admin', 'Administrateur global de la plateforme PayHub'),
('merchant_admin', 'Administrateur de l entreprise client'),
('developer', 'Développeur API de l entreprise'),
('accountant', 'Gestionnaire financier'),
('viewer', 'Utilisateur en lecture seule');

-- Permissions initiales
INSERT INTO permissions (name, description) VALUES
('create_payment', 'Créer des paiements'),
('refund_payment', 'Effectuer des remboursements'),
('create_api_key', 'Générer des clés API'),
('view_reports', 'Consulter les rapports'),
('manage_users', 'Gérer les utilisateurs'),
('manage_providers', 'Gérer les fournisseurs de paiement'),
('manage_webhooks', 'Gérer les webhooks'),
('view_audit', 'Consulter le journal d audit'),
('manage_notifications', 'Gérer les notifications');

-- Mapping roles -> permissions
-- super_admin : toutes les permissions
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.name = 'super_admin';

-- merchant_admin : droits opérationnels pour commerçant
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name = 'merchant_admin' AND p.name IN (
    'create_payment','refund_payment','create_api_key','view_reports','manage_providers','manage_webhooks','manage_notifications'
);

-- developer : accès API / documentation / webhooks
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name = 'developer' AND p.name IN ('create_api_key','view_reports','manage_webhooks');

-- accountant : rapports et remboursements
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name = 'accountant' AND p.name IN ('view_reports','refund_payment');

-- viewer : lecture seule
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name = 'viewer' AND p.name IN ('view_reports');

INSERT INTO providers (name, slug, type, supports_refund) VALUES
('Orange Money', 'orange-money', 'mobile_money', FALSE),
('Lumicash', 'lumicash', 'mobile_money', FALSE),
('Ecocash', 'ecocash', 'mobile_money', FALSE),
('Stripe', 'stripe', 'card', TRUE),
('Bank Transfer', 'bank-transfer', 'bank', FALSE);