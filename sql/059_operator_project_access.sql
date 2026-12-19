-- No implicit grants to existing operators. No customer membership is created.
CREATE TABLE IF NOT EXISTS operator_project_access (
 operator_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY(operator_id,project_id),
 KEY idx_access_project(project_id,tenant_id),
 FOREIGN KEY(operator_id) REFERENCES platform_administrators(id) ON DELETE CASCADE,
 FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historical numeric references survive removal of an assignment or project.
CREATE TABLE IF NOT EXISTS operator_project_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor_id BIGINT UNSIGNED NOT NULL,
 operator_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 action ENUM('GRANT','REVOKE') NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_operator_events(operator_id,id),
 KEY idx_project_events(project_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
