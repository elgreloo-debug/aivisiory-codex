-- Persist project-scoped keyword/link comparisons so customers can reopen evidence.
CREATE TABLE project_comparison_reports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 target_url_id BIGINT UNSIGNED NOT NULL,
 base_report_id BIGINT UNSIGNED NOT NULL,
 comparison_mode ENUM('keywords','links') NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 input_sha256 BINARY(32) NOT NULL,
 source ENUM('USER_SUPPLIED_KEYWORD_TARGETS','USER_SUPPLIED_PROJECT_PAGE_LINKS') NOT NULL,
 report_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_project_comparison_request(tenant_id,project_id,user_id,request_key),
 KEY idx_project_comparison_history(tenant_id,project_id,target_url_id,id),
 KEY idx_project_comparison_rate(tenant_id,project_id,user_id,created_at),
 FOREIGN KEY(project_id,tenant_id) REFERENCES projects(id,tenant_id),
 FOREIGN KEY(user_id) REFERENCES users(id),
 FOREIGN KEY(target_url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
