-- Separate quota and retained rows; standard batch-import constraints remain unchanged.
CREATE TABLE large_datasets (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 service_id ENUM('gsc','ga4') NOT NULL, metadata_json JSON NOT NULL, metadata_sha256 BINARY(32) NOT NULL,
 source_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 state ENUM('OPEN','COMPLETED') NOT NULL DEFAULT 'OPEN',
 row_count INT UNSIGNED NOT NULL DEFAULT 0, byte_count INT UNSIGNED NOT NULL DEFAULT 0,
 next_sequence INT UNSIGNED NOT NULL DEFAULT 0, aggregate_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_large_request(tenant_id,project_id,user_id,request_key),
 KEY idx_large_user(user_id,state,id), KEY idx_large_project(project_id,tenant_id),
 CONSTRAINT fk_large_project FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id),
 CONSTRAINT fk_large_user FOREIGN KEY(user_id) REFERENCES users(id),
 CHECK(row_count<=1000000), CHECK(byte_count<=268435456), CHECK(next_sequence<=4096)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE large_dataset_rows (
 dataset_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 row_no INT UNSIGNED NOT NULL, identity_sha256 BINARY(32) NOT NULL,
 row_json JSON NOT NULL,
 PRIMARY KEY(dataset_id,row_no), UNIQUE KEY uq_large_identity(dataset_id,identity_sha256),
 CONSTRAINT fk_large_row_dataset FOREIGN KEY(dataset_id) REFERENCES large_datasets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE large_dataset_chunks (
 dataset_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sequence_no INT UNSIGNED NOT NULL, payload_sha256 BINARY(32) NOT NULL,
 PRIMARY KEY(dataset_id,sequence_no),
 CONSTRAINT fk_large_chunk_dataset FOREIGN KEY(dataset_id) REFERENCES large_datasets(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE data_deletion_events MODIFY COLUMN action
 ENUM('PROJECT_PURGED','ACCOUNT_CLOSED','HOLD_SET','HOLD_RELEASED','IMPORT_EXPIRED','IMPORT_METADATA_PURGED','LARGE_DATASET_DELETED') NOT NULL;
