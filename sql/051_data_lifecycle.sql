ALTER TABLE users ADD COLUMN deleted_at DATETIME NULL;
CREATE TABLE data_legal_holds (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 scope ENUM('PROJECT','ACCOUNT') NOT NULL,
 subject_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NULL,
 reason_code ENUM('LEGAL_REQUEST','DISPUTE','SECURITY_REVIEW','OPERATOR_REVIEW') NOT NULL,
 created_by_admin_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 released_at DATETIME NULL,
 released_by_admin_id BIGINT UNSIGNED NULL,
 active_marker TINYINT GENERATED ALWAYS AS (IF(released_at IS NULL,1,NULL)) STORED,
 UNIQUE KEY uq_active_data_hold(scope,subject_id,active_marker),
 KEY idx_hold_tenant(tenant_id,released_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Retained minimal audit has no cascading FK and carries no hostname/email/content.
CREATE TABLE data_deletion_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NULL,
 scope ENUM('PROJECT','ACCOUNT') NOT NULL,
 subject_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 actor_admin_id BIGINT UNSIGNED NULL,
 action ENUM('PROJECT_PURGED','ACCOUNT_CLOSED','HOLD_SET','HOLD_RELEASED') NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 plan_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 result_json JSON NOT NULL,
 recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_data_deletion_request(scope,subject_id,request_key),
 KEY idx_data_event_scope(tenant_id,scope,subject_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Low-frequency privacy operations share a mutex, including hold set/release.
CREATE TABLE data_lifecycle_mutex(id TINYINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO data_lifecycle_mutex(id) VALUES(1);
-- A stale application membership check must not create orphan rows after purge.
ALTER TABLE offline_analysis_jobs ADD CONSTRAINT fk_lifecycle_offline_project FOREIGN KEY(project_id) REFERENCES projects(id);
ALTER TABLE offline_analysis_job_inputs ADD CONSTRAINT fk_lifecycle_input_project FOREIGN KEY(project_id) REFERENCES projects(id);
ALTER TABLE seo_page_checks ADD CONSTRAINT fk_lifecycle_check_project FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id);
ALTER TABLE seo_jobs ADD CONSTRAINT fk_lifecycle_seo_job_project FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id);
ALTER TABLE growth_actions ADD CONSTRAINT fk_lifecycle_growth_project FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id);
