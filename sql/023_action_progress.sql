-- MySQL 8 only. Per-user progress, scoped to an existing project URL.
CREATE TABLE IF NOT EXISTS seo_action_progress (
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 finding_id VARCHAR(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 status ENUM('NOT_STARTED','IN_PROGRESS','DONE','DISMISSED') NOT NULL,
 fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,project_id,url_id,user_id,finding_id),
 KEY idx_action_progress_user (user_id,updated_at),
 FOREIGN KEY (url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id),
 FOREIGN KEY (tenant_id,project_id,user_id) REFERENCES project_memberships(tenant_id,project_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
