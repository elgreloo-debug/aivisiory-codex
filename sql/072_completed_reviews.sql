ALTER TABLE seo_action_progress ADD KEY idx_recent_completed
 (tenant_id,project_id,user_id,status,updated_at,url_id,finding_id);
