-- Run after 029_offline_analysis_jobs.sql; no wallet operations.
CREATE TABLE IF NOT EXISTS offline_analysis_job_results (
 user_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 job_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 result_json LONGTEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id,project_id,job_id),
 CONSTRAINT fk_offline_result_job FOREIGN KEY (user_id,project_id,job_id)
 REFERENCES offline_analysis_jobs(user_id,project_id,job_id) ON DELETE CASCADE,
 CHECK (JSON_VALID(result_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
