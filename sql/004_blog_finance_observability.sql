-- MySQL/MariaDB InnoDB, apply after 003. No API secrets in database.
ALTER TABLE blog_posts ADD COLUMN hero_image_path VARCHAR(255) NULL,
 ADD COLUMN hero_alt VARCHAR(255) NULL,
 ADD COLUMN editorial_status ENUM('draft','reviewed','approved') NOT NULL DEFAULT 'draft',
 ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
CREATE TABLE IF NOT EXISTS provider_catalog (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, provider_key VARCHAR(80) NOT NULL UNIQUE,
 display_name VARCHAR(160) NOT NULL, unit_name VARCHAR(60) NOT NULL,
 quota_kind ENUM('tokens','requests','credits','unknown') NOT NULL DEFAULT 'unknown',
 enabled TINYINT(1) NOT NULL DEFAULT 0, status ENUM('VERIFIED','DEMO','NEEDS_CONNECTION','STALE') NOT NULL DEFAULT 'NEEDS_CONNECTION',
 checked_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS provider_usage_daily (
 provider_id BIGINT UNSIGNED NOT NULL, usage_day DATE NOT NULL,
 consumed_units DECIMAL(24,6) NOT NULL DEFAULT 0, reported_remaining_units DECIMAL(24,6) NULL,
 remaining_observed_at DATETIME NULL, source_label VARCHAR(120) NOT NULL,
 PRIMARY KEY(provider_id,usage_day), FOREIGN KEY(provider_id) REFERENCES provider_catalog(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS service_price_versions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, service_key VARCHAR(80) NOT NULL,
 provider_id BIGINT UNSIGNED NULL, currency CHAR(3) NOT NULL DEFAULT 'USD',
 estimated_provider_cost DECIMAL(18,6) NOT NULL, other_variable_cost DECIMAL(18,6) NOT NULL DEFAULT 0,
 customer_price DECIMAL(18,6) NOT NULL, target_gross_margin DECIMAL(6,4) NOT NULL DEFAULT 0.7000,
 source_reference VARCHAR(500) NOT NULL, status ENUM('DRAFT','VERIFIED','STALE') NOT NULL DEFAULT 'DRAFT',
 effective_at DATETIME NOT NULL, UNIQUE KEY uq_price_version(service_key,effective_at),
 FOREIGN KEY(provider_id) REFERENCES provider_catalog(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Reported remaining units can be NULL: never manufacture token balance.
-- Price versions are estimates; immutable operation quotes and ledger are separate, not yet implemented.
