-- Groq queue and consent snapshots; production execution remains disabled by policy.
CREATE TABLE groq_execution_jobs (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 service_id VARCHAR(100) NOT NULL, language CHAR(2) NOT NULL,
 snapshot_json JSON NOT NULL, snapshot_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state ENUM('QUOTED','QUEUED','RUNNING','SUCCEEDED','CANCELLED','REVIEW_REQUIRED') NOT NULL DEFAULT 'QUOTED',
 operation_id BIGINT UNSIGNED NULL, report_id BIGINT UNSIGNED NULL,
 claim_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NOT NULL, confirmed_at DATETIME NULL, started_at DATETIME NULL, completed_at DATETIME NULL,
 error_code VARCHAR(64) NULL,
 UNIQUE KEY uq_groq_request(tenant_id,project_id,user_id,request_key),
 UNIQUE KEY uq_groq_operation(operation_id), UNIQUE KEY uq_groq_report(report_id),
 KEY idx_groq_queue(state,created_at,id),KEY idx_groq_recovery(state,started_at),KEY idx_groq_scope(tenant_id,user_id,project_id),
 CONSTRAINT fk_groq_project FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id),
 CONSTRAINT fk_groq_operation FOREIGN KEY(operation_id) REFERENCES billable_operations(id),
 CONSTRAINT fk_groq_report FOREIGN KEY(report_id) REFERENCES service_runs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
