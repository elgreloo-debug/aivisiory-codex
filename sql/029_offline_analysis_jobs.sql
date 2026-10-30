-- Offline verified jobs. This table does not authorize billing or provider dispatch.
CREATE TABLE IF NOT EXISTS offline_analysis_jobs (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 job_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 service_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 status VARCHAR(20) CHARACTER SET ascii NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 0,
 snapshot_json LONGTEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_offline_job_scope (user_id,project_id,job_id),
 KEY idx_offline_job_project (user_id,project_id,created_at),
 CHECK (JSON_VALID(snapshot_json)),
 CHECK (revision <= 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
