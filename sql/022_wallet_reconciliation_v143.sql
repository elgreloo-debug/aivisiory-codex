-- Apply after 005_wallet_ledger.sql; mandatory for manual reconciliation.
CREATE TABLE IF NOT EXISTS wallet_reconciliation_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 wallet_id BIGINT UNSIGNED NOT NULL,
 operation_id BIGINT UNSIGNED NOT NULL,
 reviewer VARCHAR(100) NOT NULL,
 evidence TEXT NOT NULL,
 charged_cents BIGINT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_reconciliation_operation (operation_id),
 CONSTRAINT fk_reconciliation_wallet FOREIGN KEY (wallet_id) REFERENCES wallet_accounts(id),
 CONSTRAINT fk_reconciliation_operation FOREIGN KEY (operation_id) REFERENCES billable_operations(id),
 CHECK (charged_cents >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
