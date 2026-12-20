-- Preferences only. Access and refresh tokens never enter this table.
CREATE TABLE project_report_choices (
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 source ENUM('gsc','ga4') NOT NULL,
 resource_key VARCHAR(2048) NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,project_id,user_id,source),
 FOREIGN KEY (tenant_id,project_id,user_id)
 REFERENCES project_memberships(tenant_id,project_id,user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
