-- Operator-owned network captures stay separate from local supplied-HTML and paid operations.
CREATE TABLE network_analysis_runs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 input_sha256 BINARY(32) NOT NULL,
 state ENUM('CAPTURING','COMPLETE','FAILED') NOT NULL,
 source ENUM('NETWORK_HTTP','CONTROLLED_HTTP_TEST') NOT NULL,
 analyzer_version VARCHAR(40) NOT NULL,
 issues INT UNSIGNED NULL,
 report_json JSON NULL,
 error_code VARCHAR(40) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 completed_at DATETIME NULL,
 UNIQUE KEY uq_network_request(tenant_id,project_id,user_id,request_key),
 KEY idx_network_project(tenant_id,project_id,id),
 KEY idx_network_url(tenant_id,project_id,url_id,id),
 FOREIGN KEY(url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id),
 FOREIGN KEY(user_id) REFERENCES users(id),
 CHECK((state='COMPLETE' AND report_json IS NOT NULL AND issues IS NOT NULL AND error_code IS NULL) OR (state<>'COMPLETE' AND report_json IS NULL AND issues IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
