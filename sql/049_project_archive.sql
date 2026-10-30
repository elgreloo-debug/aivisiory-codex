-- Reversible lifecycle state: archive hides a project from normal work without
-- deleting reports, financial history, evidence or audit records.
ALTER TABLE projects ADD COLUMN archived_at DATETIME NULL AFTER created_at;
ALTER TABLE projects ADD COLUMN archived_by_user_id BIGINT UNSIGNED NULL AFTER archived_at;
ALTER TABLE projects ADD KEY idx_projects_active_scope(tenant_id,archived_at,id);
ALTER TABLE projects ADD CONSTRAINT fk_projects_archived_by FOREIGN KEY(archived_by_user_id) REFERENCES users(id);
