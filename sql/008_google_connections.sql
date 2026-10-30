-- Google OAuth connections: no token in browser; encrypted server-side.
CREATE TABLE IF NOT EXISTS google_connections (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL, project_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
 google_subject VARCHAR(255) NOT NULL, google_email VARCHAR(254) NULL,
 access_token_enc TEXT NOT NULL, refresh_token_enc TEXT NULL,
 expires_at DATETIME NOT NULL, scopes VARCHAR(500) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 disconnected_at DATETIME NULL,
 UNIQUE KEY uq_google_project_subject(tenant_id,project_id,google_subject),
 UNIQUE KEY uq_google_connection_scope(id,tenant_id,project_id),
 FOREIGN KEY (project_id,tenant_id) REFERENCES projects(id,tenant_id),
 FOREIGN KEY (tenant_id,user_id) REFERENCES tenant_memberships(tenant_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS google_resource_bindings (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,project_id BIGINT UNSIGNED NOT NULL,connection_id BIGINT UNSIGNED NOT NULL,
 resource_type ENUM('GSC','GA4') NOT NULL,resource_id VARCHAR(512) NOT NULL,display_name VARCHAR(512) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_google_resource(tenant_id,project_id,resource_type),
 FOREIGN KEY (connection_id,tenant_id,project_id) REFERENCES google_connections(id,tenant_id,project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
