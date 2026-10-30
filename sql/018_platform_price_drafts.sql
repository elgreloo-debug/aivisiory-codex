-- Offline price drafts ONLY. No runtime quote reads this table until explicit release gate.
CREATE TABLE IF NOT EXISTS platform_service_price_drafts (
 service_id VARCHAR(64) NOT NULL PRIMARY KEY, cost_micro_usd BIGINT UNSIGNED NOT NULL, price_micro_usd BIGINT UNSIGNED NOT NULL,
 target_margin_bps SMALLINT UNSIGNED NOT NULL, revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 updated_by BIGINT UNSIGNED NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_price_draft_owner FOREIGN KEY (updated_by) REFERENCES platform_administrators(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS platform_price_draft_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, service_id VARCHAR(64) NOT NULL, actor_id BIGINT UNSIGNED NOT NULL,
 old_revision BIGINT UNSIGNED NULL, new_revision BIGINT UNSIGNED NOT NULL, occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_price_audit_owner FOREIGN KEY (actor_id) REFERENCES platform_administrators(id),
 KEY idx_price_audit_service_time (service_id,occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
