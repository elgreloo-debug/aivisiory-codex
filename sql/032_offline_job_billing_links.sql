-- Migration 032: link an existing, already-reserved wallet operation to one offline job.
-- This migration does NOT activate automatic charging or external providers.
CREATE TABLE IF NOT EXISTS offline_job_billing_links (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 job_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 operation_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_billing_job (user_id,project_id,job_id),
 UNIQUE KEY uq_billing_operation (operation_id),
 CONSTRAINT fk_billing_job FOREIGN KEY (user_id,project_id,job_id)
 REFERENCES offline_analysis_jobs(user_id,project_id,job_id) ON DELETE RESTRICT,
 CONSTRAINT fk_billing_operation FOREIGN KEY (operation_id)
 REFERENCES billable_operations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
