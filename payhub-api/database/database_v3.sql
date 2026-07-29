CREATE DATABASE IF NOT EXISTS payhub
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE payhub;


-- =====================================================
-- 1. ROLES & PERMISSIONS
-- =====================================================

CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) UNIQUE NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) UNIQUE NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(role_id, permission_id),
    FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
    FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE
);


-- =====================================================
-- 2. ENTREPRISES & UTILISATEURS
-- =====================================================

CREATE TABLE companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    phone VARCHAR(50),
    country VARCHAR(100) DEFAULT 'BDI',
    website VARCHAR(255),
    logo VARCHAR(255),
    default_currency VARCHAR(10) DEFAULT 'EUR',
    timezone VARCHAR(50) DEFAULT 'UTC',
    tax_number VARCHAR(100) NULL,
    address TEXT NULL,
    city VARCHAR(100) NULL,
    postal_code VARCHAR(20) NULL,
    status ENUM('pending', 'active', 'inactive', 'suspended') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    INDEX idx_companies_status(status),
    INDEX idx_companies_email(email)
);

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,
    company_id BIGINT UNSIGNED NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    first_name VARCHAR(100),
    last_name VARCHAR(100),
    email VARCHAR(150) UNIQUE NOT NULL,
    phone VARCHAR(50) NULL,
    password VARCHAR(255) NOT NULL,
    two_factor_enabled BOOLEAN DEFAULT FALSE,
    two_factor_secret VARCHAR(255) NULL,
    email_verified_at TIMESTAMP NULL,
    phone_verified_at TIMESTAMP NULL,
    remember_token VARCHAR(100) NULL,
    preferences JSON NULL,
    status ENUM('active', 'inactive', 'blocked') DEFAULT 'active',
    last_login_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(role_id) REFERENCES roles(id),
    INDEX idx_users_email(email),
    INDEX idx_users_company_status(company_id, status)
);

-- =====================================================
-- COMPANY USERS (Bridge table)
-- =====================================================

CREATE TABLE company_users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY(role_id) REFERENCES roles(id),
    UNIQUE KEY uk_company_user(company_id, user_id)
);

-- =====================================================
-- COMPANY SETTINGS
-- =====================================================

CREATE TABLE company_settings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    timezone VARCHAR(50) DEFAULT 'UTC',
    currency VARCHAR(10) DEFAULT 'EUR',
    language VARCHAR(10) DEFAULT 'fr',
    webhook_url VARCHAR(255) NULL,
    callback_url VARCHAR(255) NULL,
    default_provider_id BIGINT UNSIGNED NULL,
    theme VARCHAR(50) DEFAULT 'light',
    notifications_enabled BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(default_provider_id) REFERENCES providers(id) ON DELETE SET NULL
);

-- =====================================================
-- SESSIONS & TOKENS
-- =====================================================

CREATE TABLE personal_access_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tokenable_type VARCHAR(255) NOT NULL,
    tokenable_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    token VARCHAR(64) UNIQUE NOT NULL,
    abilities TEXT NULL,
    last_used_at TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX(tokenable_type, tokenable_id)
);

CREATE TABLE refresh_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    token VARCHAR(255) UNIQUE NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    revoked BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_refresh_tokens_token(token)
);


-- =====================================================
-- API KEYS
-- =====================================================

CREATE TABLE api_keys (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    public_key VARCHAR(255) UNIQUE NOT NULL,
    secret_hash VARCHAR(255) NOT NULL,
    secret_last_four VARCHAR(10),
    environment ENUM('sandbox', 'production') DEFAULT 'sandbox',
    status ENUM('active', 'revoked') DEFAULT 'active',
    last_used_at TIMESTAMP NULL,
    last_rotated_at TIMESTAMP NULL,
    rotated_from_id BIGINT UNSIGNED NULL,
    ip_whitelist JSON NULL,
    permissions JSON NULL,
    rate_limit INT NULL,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(rotated_from_id) REFERENCES api_keys(id) ON DELETE SET NULL,
    INDEX idx_api_keys_public_env(public_key, environment, status)
);


-- =====================================================
-- 3. WALLET SYSTEM
-- =====================================================

CREATE TABLE wallets (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    currency VARCHAR(10) DEFAULT 'EUR',
    balance DECIMAL(18,4) DEFAULT 0,
    ledger_balance DECIMAL(18,4) DEFAULT 0,
    frozen_amount DECIMAL(18,4) DEFAULT 0,
    last_transaction_at TIMESTAMP NULL,
    status ENUM('active', 'frozen') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_company_currency(company_id, currency)
);

CREATE TABLE wallet_transactions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wallet_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    type ENUM('credit', 'debit', 'fee', 'refund', 'payout'),
    amount DECIMAL(18,4) NOT NULL,
    balance_before DECIMAL(18,4),
    balance_after DECIMAL(18,4),
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(wallet_id) REFERENCES wallets(id),
    INDEX idx_wallet_transactions_wallet_created(wallet_id, created_at DESC),
    INDEX idx_wallet_transactions_type(type)
);


-- =====================================================
-- 4. PROVIDERS
-- =====================================================

CREATE TABLE providers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) UNIQUE NOT NULL,
    type ENUM('mobile_money', 'card', 'bank'),
    supports_refund BOOLEAN DEFAULT FALSE,
    supports_webhook BOOLEAN DEFAULT TRUE,
    supports_recurring BOOLEAN DEFAULT FALSE,
    config_schema JSON NULL,
    logo_url VARCHAR(255) NULL,
    docs_url VARCHAR(255) NULL,
    support_email VARCHAR(150) NULL,
    priority INT DEFAULT 0,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    INDEX idx_providers_slug(slug),
    INDEX idx_providers_status(status)
);

CREATE TABLE provider_methods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100),
    code VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE CASCADE,
    UNIQUE KEY uk_provider_code(provider_id, code)
);

CREATE TABLE company_providers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NOT NULL,
    credentials JSON,
    mode ENUM('sandbox', 'production') DEFAULT 'sandbox',
    status ENUM('active', 'inactive') DEFAULT 'active',
    priority INT DEFAULT 0,
    is_default BOOLEAN DEFAULT FALSE,
    fallback_priority INT NULL,
    last_health_check TIMESTAMP NULL,
    health_status ENUM('healthy', 'degraded', 'unhealthy') DEFAULT 'healthy',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id),
    FOREIGN KEY(provider_id) REFERENCES providers(id),
    UNIQUE KEY uk_company_provider(company_id, provider_id),
    INDEX idx_company_providers_status(status)
);

CREATE TABLE provider_credentials (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_provider_id BIGINT UNSIGNED NOT NULL,
    client_id VARCHAR(255) NULL,
    client_secret VARCHAR(255) NULL,
    api_key VARCHAR(255) NULL,
    api_secret VARCHAR(255) NULL,
    webhook_secret VARCHAR(255) NULL,
    merchant_id VARCHAR(255) NULL,
    additional_config JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_provider_id) REFERENCES company_providers(id) ON DELETE CASCADE
);

CREATE TABLE provider_status_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED NOT NULL,
    old_status VARCHAR(50),
    new_status VARCHAR(50) NOT NULL,
    reason TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE CASCADE
);


-- =====================================================
-- 5. PAYMENT ENGINE
-- =====================================================

CREATE TABLE payment_methods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(50) UNIQUE NOT NULL,
    type ENUM('card', 'mobile_money', 'bank', 'wallet', 'crypto') NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    config JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_payment_methods_code(code)
);

CREATE TABLE payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    provider_id BIGINT UNSIGNED NULL,
    payment_method_id BIGINT UNSIGNED NULL,
    reference VARCHAR(100) UNIQUE NOT NULL,
    external_reference VARCHAR(100),
    provider_transaction_id VARCHAR(255),
    amount DECIMAL(15,2) NOT NULL,
    fee DECIMAL(15,2) DEFAULT 0,
    net_amount DECIMAL(15,2),
    currency VARCHAR(10) DEFAULT 'EUR',
    environment ENUM('sandbox', 'production') DEFAULT 'sandbox',
    status ENUM('created', 'pending', 'processing', 'success', 'failed', 'cancelled', 'refunded') DEFAULT 'created',
    customer_name VARCHAR(150),
    customer_email VARCHAR(150),
    customer_phone VARCHAR(50),
    idempotency_key VARCHAR(255),
    metadata JSON,
    expires_at TIMESTAMP NULL,
    redirect_url VARCHAR(255) NULL,
    callback_url VARCHAR(255) NULL,
    user_agent TEXT NULL,
    ip_address VARCHAR(45) NULL,
    processing_time_ms INT NULL,
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id),
    FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE SET NULL,
    FOREIGN KEY(payment_method_id) REFERENCES payment_methods(id) ON DELETE SET NULL,
    INDEX idx_payments_company_status_created(company_id, status, created_at DESC),
    INDEX idx_payments_reference(reference),
    INDEX idx_payments_external_reference(external_reference),
    INDEX idx_payments_provider_transaction(provider_transaction_id),
    INDEX idx_payments_customer_email(customer_email),
    INDEX idx_payments_paid_at(paid_at)
);

CREATE TABLE payment_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(255),
    quantity INT DEFAULT 1,
    unit_price DECIMAL(15,2),
    total_price DECIMAL(15,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE
);

CREATE TABLE payment_metadata (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    key VARCHAR(100) NOT NULL,
    value TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE,
    UNIQUE KEY uk_payment_metadata(payment_id, key)
);

CREATE TABLE payment_status_histories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    old_status VARCHAR(50),
    new_status VARCHAR(50),
    reason TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_payment_status_history_payment(payment_id)
);

CREATE TABLE payment_splits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    recipient_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    percentage DECIMAL(5,2) NULL,
    status ENUM('pending', 'completed', 'failed') DEFAULT 'pending',
    completed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE,
    INDEX idx_payment_splits_payment(payment_id)
);

CREATE TABLE refunds (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,
    payment_id BIGINT UNSIGNED NOT NULL,
    reference VARCHAR(100) UNIQUE NOT NULL,
    amount DECIMAL(15,2),
    reason TEXT NULL,
    status ENUM('pending', 'success', 'failed') DEFAULT 'pending',
    provider_refund_id VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id),
    INDEX idx_refunds_payment_status(payment_id, status),
    INDEX idx_refunds_reference(reference)
);

CREATE TABLE payouts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) UNIQUE NOT NULL,
    company_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(15,2),
    currency VARCHAR(10),
    payout_method ENUM('bank', 'mobile_money') NOT NULL,
    destination_details JSON NOT NULL,
    status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
    processed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_payouts_company_status(company_id, status)
);


-- =====================================================
-- 6. SUBSCRIPTIONS (V2)
-- =====================================================

CREATE TABLE subscriptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    customer_id VARCHAR(255) NOT NULL,
    plan_id VARCHAR(255) NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    currency VARCHAR(10) DEFAULT 'EUR',
    interval VARCHAR(20) NOT NULL,
    interval_count INT DEFAULT 1,
    status ENUM('active', 'past_due', 'cancelled', 'expired') DEFAULT 'active',
    starts_at TIMESTAMP NOT NULL,
    expires_at TIMESTAMP NULL,
    cancelled_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_subscriptions_customer(customer_id),
    INDEX idx_subscriptions_status(status)
);

CREATE TABLE subscription_invoices (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    subscription_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    invoice_number VARCHAR(100) UNIQUE NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    status ENUM('draft', 'sent', 'paid', 'overdue', 'cancelled') DEFAULT 'draft',
    due_date TIMESTAMP NULL,
    paid_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_subscription_invoices_status(status)
);


-- =====================================================
-- 7. FEES
-- =====================================================

CREATE TABLE fee_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NULL,
    provider_id BIGINT UNSIGNED NULL,
    percentage DECIMAL(5,2) DEFAULT 0,
    fixed_amount DECIMAL(15,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE CASCADE,
    INDEX idx_fee_rules_company(company_id)
);


-- =====================================================
-- 8. WEBHOOKS
-- =====================================================

CREATE TABLE merchant_webhook_endpoints (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    url VARCHAR(255),
    secret TEXT,
    environment ENUM('sandbox', 'production') DEFAULT 'sandbox',
    events JSON,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE
);

CREATE TABLE merchant_webhook_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    payment_id BIGINT UNSIGNED NULL,
    event VARCHAR(100),
    payload JSON,
    response_code INT NULL,
    response_body LONGTEXT NULL,
    error_message TEXT NULL,
    attempts INT DEFAULT 1,
    next_retry_at TIMESTAMP NULL,
    status ENUM('pending', 'delivered', 'failed') DEFAULT 'pending',
    delivered_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_webhook_deliveries_status_retry(status, next_retry_at)
);

CREATE TABLE webhook_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    payload JSON NOT NULL,
    status ENUM('pending', 'processing', 'delivered', 'failed') DEFAULT 'pending',
    attempts INT DEFAULT 0,
    max_attempts INT DEFAULT 5,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_webhook_events_company_status(company_id, status)
);

CREATE TABLE provider_webhooks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED,
    payment_id BIGINT UNSIGNED,
    event VARCHAR(100),
    payload JSON,
    status ENUM('received', 'processed', 'failed') DEFAULT 'received',
    received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE CASCADE,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_provider_webhooks_provider(provider_id)
);


-- =====================================================
-- 9. NOTIFICATIONS
-- =====================================================

CREATE TABLE notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    payment_id BIGINT UNSIGNED NULL,
    type VARCHAR(50) NOT NULL,
    channel VARCHAR(50) NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    subject VARCHAR(255) NULL,
    message TEXT NULL,
    status ENUM('pending', 'sent', 'delivered', 'failed', 'retry') DEFAULT 'pending',
    sent_at TIMESTAMP NULL,
    delivered_at TIMESTAMP NULL,
    error_message TEXT NULL,
    attempts INT DEFAULT 0,
    max_attempts INT DEFAULT 3,
    next_retry_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_notifications_company_status(company_id, status)
);

CREATE TABLE notification_templates (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    type VARCHAR(50) NOT NULL,
    channel VARCHAR(50) NOT NULL,
    subject VARCHAR(255) NULL,
    body TEXT NOT NULL,
    is_default BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_notification_template(company_id, name)
);


-- =====================================================
-- 10. MONITORING
-- =====================================================

CREATE TABLE api_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED,
    api_key_id BIGINT UNSIGNED,
    method VARCHAR(10),
    endpoint VARCHAR(255),
    ip_address VARCHAR(50),
    response_code INT,
    duration_ms INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE SET NULL,
    FOREIGN KEY(api_key_id) REFERENCES api_keys(id) ON DELETE SET NULL,
    INDEX idx_api_requests_company_created(company_id, created_at DESC),
    INDEX idx_api_requests_response_code(response_code)
);

CREATE TABLE audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED,
    user_id BIGINT UNSIGNED,
    action VARCHAR(100),
    resource VARCHAR(100),
    resource_id BIGINT,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    payload JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE SET NULL,
    FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_audit_logs_company(company_id),
    INDEX idx_audit_logs_user(user_id),
    INDEX idx_audit_logs_action(action),
    INDEX idx_audit_logs_created(created_at DESC)
);

CREATE TABLE provider_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider_id BIGINT UNSIGNED,
    payment_id BIGINT UNSIGNED,
    request JSON,
    response JSON,
    http_code INT,
    duration_ms INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(provider_id) REFERENCES providers(id) ON DELETE CASCADE,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE SET NULL,
    INDEX idx_provider_logs_provider_created(provider_id, created_at DESC),
    INDEX idx_provider_logs_payment(payment_id)
);


-- =====================================================
-- 11. REPORTING
-- =====================================================

CREATE TABLE report_cache (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    report_type VARCHAR(50) NOT NULL,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    data JSON NOT NULL,
    generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_report_cache(company_id, report_type, period_start, period_end)
);

CREATE TABLE daily_summaries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    total_payments INT DEFAULT 0,
    total_amount DECIMAL(18,2) DEFAULT 0,
    total_fees DECIMAL(18,2) DEFAULT 0,
    total_refunds INT DEFAULT 0,
    refund_amount DECIMAL(18,2) DEFAULT 0,
    success_rate DECIMAL(5,2) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    UNIQUE KEY uk_daily_summary(company_id, date)
);


-- =====================================================
-- 12. FRAUD DETECTION (V2)
-- =====================================================

CREATE TABLE fraud_rules (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    condition_type VARCHAR(50) NOT NULL,
    condition_value TEXT NOT NULL,
    action ENUM('block', 'flag', 'allow') NOT NULL,
    priority INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(company_id) REFERENCES companies(id) ON DELETE CASCADE,
    INDEX idx_fraud_rules_company(company_id)
);

CREATE TABLE fraud_alerts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id BIGINT UNSIGNED NOT NULL,
    rule_id BIGINT UNSIGNED NOT NULL,
    score DECIMAL(5,2) NULL,
    status ENUM('pending', 'reviewed', 'confirmed_fraud') DEFAULT 'pending',
    reviewed_by BIGINT UNSIGNED NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(payment_id) REFERENCES payments(id) ON DELETE CASCADE,
    FOREIGN KEY(rule_id) REFERENCES fraud_rules(id) ON DELETE CASCADE,
    INDEX idx_fraud_alerts_payment(payment_id)
);


-- =====================================================
-- 13. VIEWS
-- =====================================================

CREATE VIEW payment_daily_summary AS
SELECT 
    company_id,
    DATE(created_at) AS date,
    COUNT(*) AS total_payments,
    SUM(amount) AS total_amount,
    SUM(fee) AS total_fees,
    SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS successful_payments,
    SUM(CASE WHEN status = 'success' THEN amount ELSE 0 END) AS successful_amount,
    AVG(CASE WHEN status = 'success' THEN 1 ELSE 0 END) * 100 AS success_rate
FROM payments
WHERE status IN ('success', 'failed')
GROUP BY company_id, DATE(created_at);


-- =====================================================
-- 14. TRIGGERS
-- =====================================================

DELIMITER //

-- Trigger: Audit automatique des paiements
CREATE TRIGGER audit_payment_status_change
AFTER UPDATE ON payments
FOR EACH ROW
BEGIN
    IF OLD.status != NEW.status THEN
        INSERT INTO payment_status_histories (
            payment_id, old_status, new_status, created_at
        ) VALUES (
            NEW.id, OLD.status, NEW.status, NOW()
        );
    END IF;
END//

-- Trigger: Mise à jour du solde du wallet
CREATE TRIGGER update_wallet_balance_after_transaction
AFTER INSERT ON wallet_transactions
FOR EACH ROW
BEGIN
    UPDATE wallets 
    SET balance = balance + NEW.amount,
        last_transaction_at = NOW(),
        updated_at = NOW()
    WHERE id = NEW.wallet_id;
END//

DELIMITER ;