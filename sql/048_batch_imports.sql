-- Bounded temporary import state; canonical inputs are discarded after completion/cancellation.
CREATE TABLE IF NOT EXISTS service_import_sessions (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 service_id VARCHAR(32) NOT NULL, metadata_json JSON NOT NULL, metadata_sha256 BINARY(32) NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'OPEN', next_sequence INT UNSIGNED NOT NULL DEFAULT 0,
 row_count INT UNSIGNED NOT NULL DEFAULT 0, byte_count INT UNSIGNED NOT NULL DEFAULT 0,
 chain_sha256 CHAR(64) CHARACTER SET ascii NOT NULL, aggregate_json JSON NULL,
 report_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NOT NULL,
 UNIQUE KEY uq_import_request(tenant_id,project_id,user_id,request_key),
 KEY idx_import_user_state(user_id,state,expires_at),
 CONSTRAINT fk_import_project FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id),
 CONSTRAINT fk_import_user FOREIGN KEY(user_id) REFERENCES users(id),
 CONSTRAINT fk_import_report FOREIGN KEY(report_id) REFERENCES service_runs(id) ON DELETE SET NULL,
 CHECK (row_count<=50000), CHECK (byte_count<=33554432),
 CHECK (state IN ('OPEN','COMPLETED','CANCELLED','EXPIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS service_import_row_keys (
 session_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 row_sha256 BINARY(32) NOT NULL,
 PRIMARY KEY(session_id,row_sha256),
 CONSTRAINT fk_import_key_session FOREIGN KEY(session_id) REFERENCES service_import_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS service_import_chunks (
 session_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sequence_no INT UNSIGNED NOT NULL, payload_sha256 BINARY(32) NOT NULL,
 PRIMARY KEY(session_id,sequence_no),
 CONSTRAINT fk_import_chunk_session FOREIGN KEY(session_id) REFERENCES service_import_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB;
