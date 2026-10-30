-- Immutable bounded user-supplied page-set analysis; no remote source or paid dispatch.
CREATE TABLE page_set_reports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 input_sha256 BINARY(32) NOT NULL,
 scope_sha256 BINARY(32) NOT NULL,
 source VARCHAR(32) NOT NULL DEFAULT 'USER_SUPPLIED_PAGE_SET',
 analyzer_version VARCHAR(32) NOT NULL,
 issues INT UNSIGNED NOT NULL,
 report_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_page_set_request(tenant_id,project_id,user_id,request_key),
 KEY idx_page_set_project(tenant_id,project_id,id),
 KEY idx_page_set_scope(tenant_id,project_id,scope_sha256,id),
 KEY idx_page_set_user_rate(tenant_id,project_id,user_id,created_at),
 FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id),
 FOREIGN KEY(user_id) REFERENCES users(id),
 CHECK(source='USER_SUPPLIED_PAGE_SET')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
