-- v38: schema contract only. Must be applied and exercised against MySQL before billing activation.
CREATE TABLE IF NOT EXISTS wallet_accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'USD',
 available_cents BIGINT NOT NULL DEFAULT 0,
 reserved_cents BIGINT NOT NULL DEFAULT 0,
 version BIGINT UNSIGNED NOT NULL DEFAULT 0,
 UNIQUE KEY uq_wallet_user_currency (user_id,currency),
 CHECK (available_cents >= 0), CHECK (reserved_cents >= 0), CHECK (currency='USD')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS billable_operations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 wallet_id BIGINT UNSIGNED NOT NULL,
 service_id VARCHAR(100) NOT NULL,
 idempotency_key VARCHAR(128) NOT NULL,
 quote_snapshot_json JSON NOT NULL,
 quote_cents BIGINT NOT NULL,
 reserved_cents BIGINT NOT NULL DEFAULT 0,
 charged_cents BIGINT NOT NULL DEFAULT 0,
 state VARCHAR(24) NOT NULL DEFAULT 'QUOTED',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_wallet_idempotency (wallet_id,idempotency_key),
 KEY idx_operations_wallet_state (wallet_id,state,id),
 CONSTRAINT fk_operations_wallet FOREIGN KEY (wallet_id) REFERENCES wallet_accounts(id),
 CHECK (quote_cents > 0), CHECK (reserved_cents >= 0), CHECK (charged_cents >= 0),
 CHECK (charged_cents <= quote_cents)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS wallet_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 wallet_id BIGINT UNSIGNED NOT NULL,
 operation_id BIGINT UNSIGNED NULL,
 event_key VARCHAR(160) NOT NULL,
 event_type VARCHAR(32) NOT NULL,
 available_delta_cents BIGINT NOT NULL,
 reserved_delta_cents BIGINT NOT NULL,
 external_reference VARCHAR(190) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_ledger_event (wallet_id,event_key),
 KEY idx_ledger_wallet_id (wallet_id,id),
 CONSTRAINT fk_ledger_wallet FOREIGN KEY (wallet_id) REFERENCES wallet_accounts(id),
 CONSTRAINT fk_ledger_operation FOREIGN KEY (operation_id) REFERENCES billable_operations(id),
 CHECK (available_delta_cents <> 0 OR reserved_delta_cents <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS payment_webhook_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(32) NOT NULL,
 provider_event_id VARCHAR(190) NOT NULL,
 verification_state VARCHAR(24) NOT NULL DEFAULT 'RECEIVED',
 payload_sha256 CHAR(64) NOT NULL,
 received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 processed_at DATETIME NULL,
 UNIQUE KEY uq_provider_event (provider,provider_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
