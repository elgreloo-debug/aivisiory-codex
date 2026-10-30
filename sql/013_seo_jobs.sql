-- Apply after 012. No monetary reservation or charge is performed.
CREATE TABLE IF NOT EXISTS seo_jobs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 status ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 locked_until DATETIME NULL,
 worker_token CHAR(64) NULL,
 check_id BIGINT UNSIGNED NULL,
 error_code VARCHAR(48) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_seo_jobs_claim (status,available_at,id),
 KEY idx_seo_jobs_owner (tenant_id,project_id,url_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
