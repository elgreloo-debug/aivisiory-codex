CREATE TABLE IF NOT EXISTS research_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  project_id BIGINT UNSIGNED NOT NULL,
  hostname VARCHAR(253) NOT NULL,
  kind TINYINT UNSIGNED NOT NULL,
  request_hash BINARY(32) NOT NULL UNIQUE,
  payload JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  due_at DATETIME NULL,
  INDEX research_scope(tenant_id,user_id,project_id,kind,id),
  INDEX research_due(kind,due_at,id),
  FOREIGN KEY(tenant_id,project_id,user_id) REFERENCES project_memberships(tenant_id,project_id,user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
