-- Durable trusted input for offline jobs; never store credentials or provider secrets.
-- Run after migration 029. Data retention/deletion policy must be enforced by deployment.
CREATE TABLE IF NOT EXISTS offline_analysis_job_inputs (
 user_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 job_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 input_json LONGTEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,project_id,job_id),
 CHECK (JSON_VALID(input_json)),
 CHECK (OCTET_LENGTH(input_json) <= 65536)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
