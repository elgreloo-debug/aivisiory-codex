-- Bound the latest-report lookup to a single account within a project.
ALTER TABLE service_runs ADD KEY idx_service_owner_latest (tenant_id,project_id,user_id,service_id,id);
