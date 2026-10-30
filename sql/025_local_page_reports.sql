-- Local supplied-HTML snapshots must never be mistaken for LIVE_HTML observations.
CREATE TABLE local_page_reports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 input_sha256 BINARY(32) NOT NULL,
 analyzer_version VARCHAR(32) NOT NULL,
 source VARCHAR(32) NOT NULL DEFAULT 'USER_SUPPLIED_HTML',
 issues INT UNSIGNED NOT NULL,
 report_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_local_request(tenant_id,project_id,user_id,request_key),
 KEY idx_local_project(tenant_id,project_id,id),
 KEY idx_local_user_rate(tenant_id,project_id,user_id,created_at),
 FOREIGN KEY(url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id),
 FOREIGN KEY(user_id) REFERENCES users(id),
 CHECK(source='USER_SUPPLIED_HTML')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
