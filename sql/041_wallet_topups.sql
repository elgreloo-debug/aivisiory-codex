-- Local payment contract; no live provider activation and no initial/free balance.
CREATE TABLE IF NOT EXISTS wallet_topups (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 wallet_id BIGINT UNSIGNED NOT NULL,
 idempotency_key VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 amount_cents BIGINT NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'USD',
 state VARCHAR(24) NOT NULL DEFAULT 'PENDING',
 provider_order_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
 provider_capture_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 completed_at DATETIME NULL,
 UNIQUE KEY uq_topup_key(wallet_id,idempotency_key),
 UNIQUE KEY uq_topup_order(provider_order_id),
 UNIQUE KEY uq_topup_capture(provider_capture_id),
 KEY idx_topup_wallet(wallet_id,id),
 CONSTRAINT fk_topup_wallet FOREIGN KEY(wallet_id) REFERENCES wallet_accounts(id),
 CHECK(amount_cents >= 1000 AND amount_cents <= 100000000),
 CHECK(currency = 'USD'),
 CHECK(state IN ('PENDING','COMPLETED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
