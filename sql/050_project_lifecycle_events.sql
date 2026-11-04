-- Minimal application audit trail, retained independently of mutable project rows.
-- No cascading foreign keys: restoring/deleting a project must not erase events.
-- Retention, anonymization and tamper-resistant storage remain deployment policy.
CREATE TABLE project_lifecycle_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('ARCHIVED','RESTORED') NOT NULL,
 before_archived_at DATETIME NULL,
 after_archived_at DATETIME NULL,
 before_archived_by_user_id BIGINT UNSIGNED NULL,
 after_archived_by_user_id BIGINT UNSIGNED NULL,
 recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY idx_project_lifecycle_scope(tenant_id,project_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
