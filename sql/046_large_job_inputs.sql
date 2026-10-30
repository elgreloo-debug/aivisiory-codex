-- Large durable inputs use a separate bounded store; legacy 64 KiB rows remain readable.
CREATE TABLE IF NOT EXISTS offline_analysis_job_large_inputs (
 user_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 job_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 input_json LONGTEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(user_id,project_id,job_id),
 CONSTRAINT fk_large_input_job FOREIGN KEY(user_id,project_id,job_id)
 REFERENCES offline_analysis_jobs(user_id,project_id,job_id) ON DELETE CASCADE,
 CONSTRAINT ck_large_input_json CHECK(JSON_VALID(input_json)),
 CONSTRAINT ck_large_input_bytes CHECK(OCTET_LENGTH(input_json)<=2097152)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
