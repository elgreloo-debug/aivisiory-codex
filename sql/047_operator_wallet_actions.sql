-- Append-only operator decisions, independent from financial ledger events.
CREATE TABLE IF NOT EXISTS operator_wallet_actions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 admin_id BIGINT UNSIGNED NOT NULL,
 operation_id BIGINT UNSIGNED NOT NULL,
 request_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 action VARCHAR(32) CHARACTER SET ascii NOT NULL,
 amount_cents BIGINT UNSIGNED NOT NULL DEFAULT 0,
 reason VARCHAR(2000) NOT NULL,
 result_json JSON NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_operator_action (admin_id,request_key),
 KEY idx_operator_operation (operation_id,id),
 CONSTRAINT fk_operator_wallet_admin FOREIGN KEY(admin_id) REFERENCES platform_administrators(id),
 CONSTRAINT fk_operator_wallet_operation FOREIGN KEY(operation_id) REFERENCES billable_operations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
