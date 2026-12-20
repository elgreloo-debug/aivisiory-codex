ALTER TABLE google_connections
 MODIFY consent_source ENUM('LEGACY','GSC','GA4','BOTH') NOT NULL DEFAULT 'LEGACY',
 ADD KEY idx_google_grant(google_subject,disconnected_at),
 ADD UNIQUE KEY uq_google_connection_owner(id,tenant_id,project_id,user_id);

ALTER TABLE google_resource_bindings ADD COLUMN user_id BIGINT UNSIGNED NULL;

UPDATE google_resource_bindings b
JOIN google_connections c ON c.id=b.connection_id AND c.tenant_id=b.tenant_id AND c.project_id=b.project_id
SET b.user_id=c.user_id;

ALTER TABLE google_resource_bindings
 MODIFY user_id BIGINT UNSIGNED NOT NULL,
 ADD UNIQUE KEY uq_google_personal_resource(tenant_id,project_id,user_id,resource_type),
 ADD FOREIGN KEY (connection_id,tenant_id,project_id,user_id) REFERENCES google_connections(id,tenant_id,project_id,user_id),
 DROP INDEX uq_google_resource;
