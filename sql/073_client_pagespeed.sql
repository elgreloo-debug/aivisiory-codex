CREATE TABLE IF NOT EXISTS client_pagespeed_keys (
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 sealed_key VARBINARY(512) NOT NULL,
 checked_at DATETIME NULL,
 next_run DATETIME NULL,
 PRIMARY KEY (tenant_id,project_id,user_id),
 FOREIGN KEY (tenant_id,project_id,user_id)
 REFERENCES project_memberships(tenant_id,project_id,user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
