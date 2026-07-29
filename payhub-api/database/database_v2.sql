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

updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP 
ON UPDATE CURRENT_TIMESTAMP

);


CREATE TABLE permissions (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

name VARCHAR(100) UNIQUE NOT NULL,

description TEXT NULL,

created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP 
ON UPDATE CURRENT_TIMESTAMP

);



CREATE TABLE role_permissions (

role_id BIGINT UNSIGNED NOT NULL,

permission_id BIGINT UNSIGNED NOT NULL,

PRIMARY KEY(role_id, permission_id),

FOREIGN KEY(role_id)
REFERENCES roles(id)
ON DELETE CASCADE,

FOREIGN KEY(permission_id)
REFERENCES permissions(id)
ON DELETE CASCADE

);



-- =====================================================
-- 2. ENTREPRISES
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

status ENUM(
'pending',
'active',
'inactive',
'suspended'
)
DEFAULT 'pending',


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP 
ON UPDATE CURRENT_TIMESTAMP

);



-- =====================================================
-- USERS
-- =====================================================


CREATE TABLE users (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

company_id BIGINT UNSIGNED NULL,

role_id BIGINT UNSIGNED NOT NULL,


first_name VARCHAR(100),

last_name VARCHAR(100),

email VARCHAR(150) UNIQUE NOT NULL,

password VARCHAR(255) NOT NULL,


status ENUM(
'active',
'inactive',
'blocked'
)
DEFAULT 'active',


last_login_at TIMESTAMP NULL,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
ON UPDATE CURRENT_TIMESTAMP,


FOREIGN KEY(company_id)
REFERENCES companies(id)
ON DELETE CASCADE,


FOREIGN KEY(role_id)
REFERENCES roles(id)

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


environment ENUM(
'sandbox',
'production'
)
DEFAULT 'sandbox',


status ENUM(
'active',
'revoked'
)
DEFAULT 'active',


last_used_at TIMESTAMP NULL,


expires_at TIMESTAMP NULL,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


FOREIGN KEY(company_id)
REFERENCES companies(id)
ON DELETE CASCADE

);



-- =====================================================
-- 3. WALLET SYSTEM
-- =====================================================


CREATE TABLE wallets (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED NOT NULL,


currency VARCHAR(10) DEFAULT 'EUR',


balance DECIMAL(18,4)
DEFAULT 0,


ledger_balance DECIMAL(18,4)
DEFAULT 0,


status ENUM(
'active',
'frozen'
)
DEFAULT 'active',


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
ON UPDATE CURRENT_TIMESTAMP,


FOREIGN KEY(company_id)
REFERENCES companies(id)
ON DELETE CASCADE,


UNIQUE(company_id,currency)

);



CREATE TABLE wallet_transactions (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


wallet_id BIGINT UNSIGNED NOT NULL,


payment_id BIGINT UNSIGNED NULL,


type ENUM(
'credit',
'debit',
'fee',
'refund',
'payout'
),


amount DECIMAL(18,4) NOT NULL,


balance_before DECIMAL(18,4),


balance_after DECIMAL(18,4),


description TEXT,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


FOREIGN KEY(wallet_id)
REFERENCES wallets(id)

);



-- =====================================================
-- 4. PROVIDERS
-- =====================================================


CREATE TABLE providers (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


name VARCHAR(100) NOT NULL,


slug VARCHAR(100) UNIQUE NOT NULL,


type ENUM(
'mobile_money',
'card',
'bank'
),


supports_refund BOOLEAN DEFAULT FALSE,


supports_webhook BOOLEAN DEFAULT TRUE,


status ENUM(
'active',
'inactive'
)
DEFAULT 'active',


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);



CREATE TABLE provider_methods (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


provider_id BIGINT UNSIGNED NOT NULL,


name VARCHAR(100),


code VARCHAR(100),


FOREIGN KEY(provider_id)
REFERENCES providers(id)
ON DELETE CASCADE

);



CREATE TABLE company_providers (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED NOT NULL,


provider_id BIGINT UNSIGNED NOT NULL,


credentials JSON,


mode ENUM(
'sandbox',
'production'
)
DEFAULT 'sandbox',


status ENUM(
'active',
'inactive'
)
DEFAULT 'active',


FOREIGN KEY(company_id)
REFERENCES companies(id),


FOREIGN KEY(provider_id)
REFERENCES providers(id)

);



-- =====================================================
-- 5. PAYMENT ENGINE
-- =====================================================


CREATE TABLE payments (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


uuid CHAR(36) UNIQUE NOT NULL,


company_id BIGINT UNSIGNED NOT NULL,


provider_id BIGINT UNSIGNED NULL,


reference VARCHAR(100) UNIQUE NOT NULL,


external_reference VARCHAR(100),


provider_transaction_id VARCHAR(255),


amount DECIMAL(15,2) NOT NULL,


fee DECIMAL(15,2) DEFAULT 0,


net_amount DECIMAL(15,2),


currency VARCHAR(10) DEFAULT 'EUR',


environment ENUM(
'sandbox',
'production'
)
DEFAULT 'sandbox',


status ENUM(
'created',
'pending',
'processing',
'success',
'failed',
'cancelled',
'refunded'
)
DEFAULT 'created',


customer_name VARCHAR(150),


customer_email VARCHAR(150),


customer_phone VARCHAR(50),


idempotency_key VARCHAR(255),


metadata JSON,


paid_at TIMESTAMP NULL,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


FOREIGN KEY(company_id)
REFERENCES companies(id)

);



CREATE TABLE payment_items (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


payment_id BIGINT UNSIGNED NOT NULL,


name VARCHAR(255),


quantity INT DEFAULT 1,


unit_price DECIMAL(15,2),


total_price DECIMAL(15,2),


FOREIGN KEY(payment_id)
REFERENCES payments(id)
ON DELETE CASCADE

);



CREATE TABLE payment_status_histories (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


payment_id BIGINT UNSIGNED NOT NULL,


old_status VARCHAR(50),


new_status VARCHAR(50),


reason TEXT,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


FOREIGN KEY(payment_id)
REFERENCES payments(id)
ON DELETE CASCADE

);



CREATE TABLE refunds (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


payment_id BIGINT UNSIGNED NOT NULL,


reference VARCHAR(100),


amount DECIMAL(15,2),


status ENUM(
'pending',
'success',
'failed'
),


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


FOREIGN KEY(payment_id)
REFERENCES payments(id)

);



CREATE TABLE payouts (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED NOT NULL,


amount DECIMAL(15,2),


currency VARCHAR(10),


method VARCHAR(50),


destination JSON,


status VARCHAR(50),


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,


FOREIGN KEY(company_id)
REFERENCES companies(id)

);



-- =====================================================
-- 6. FEES
-- =====================================================


CREATE TABLE fee_rules (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED NULL,


provider_id BIGINT UNSIGNED NULL,


percentage DECIMAL(5,2) DEFAULT 0,


fixed_amount DECIMAL(15,2) DEFAULT 0,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);



-- =====================================================
-- 7. WEBHOOKS
-- =====================================================


CREATE TABLE merchant_webhook_endpoints (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED NOT NULL,


url VARCHAR(255),


secret VARCHAR(255),


events JSON,


active BOOLEAN DEFAULT TRUE,


FOREIGN KEY(company_id)
REFERENCES companies(id)

);



CREATE TABLE merchant_webhook_deliveries (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED,


payment_id BIGINT UNSIGNED,


event VARCHAR(100),


payload JSON,


status VARCHAR(50),


attempts INT DEFAULT 0,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);



CREATE TABLE provider_webhooks (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


provider_id BIGINT UNSIGNED,


payment_id BIGINT UNSIGNED,


event VARCHAR(100),


payload JSON,


status VARCHAR(50),


received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);



-- =====================================================
-- 8. MONITORING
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


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);



CREATE TABLE audit_logs (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


company_id BIGINT UNSIGNED,


user_id BIGINT UNSIGNED,


action VARCHAR(100),


resource VARCHAR(100),


resource_id BIGINT,


payload JSON,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);



CREATE TABLE provider_logs (

id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,


provider_id BIGINT UNSIGNED,


payment_id BIGINT UNSIGNED,


request JSON,


response JSON,


http_code INT,


duration_ms INT,


created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

);