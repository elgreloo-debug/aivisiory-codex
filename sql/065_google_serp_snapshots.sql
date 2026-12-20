CREATE TABLE IF NOT EXISTS google_serp_snapshots (
  request_hash BINARY(32) PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  hostname VARCHAR(253) NOT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  task_id VARCHAR(64) UNIQUE,
  measured_at DATETIME NULL,
  cost_usd DECIMAL(10,6) NULL,
  report JSON NULL,
  INDEX serp_scope(tenant_id,user_id,project_id,measured_at),
  FOREIGN KEY(tenant_id,project_id,user_id) REFERENCES project_memberships(tenant_id,project_id,user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
