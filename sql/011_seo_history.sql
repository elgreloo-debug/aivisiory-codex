-- Apply after migrations 001–010. Each report belongs to one tenant, project and URL.
CREATE TABLE IF NOT EXISTS seo_page_checks (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 http_status SMALLINT UNSIGNED NOT NULL,
 issues SMALLINT UNSIGNED NOT NULL,
 passed SMALLINT UNSIGNED NOT NULL,
 report_json JSON NOT NULL,
 INDEX idx_seo_history_scope (tenant_id,project_id,url_id,id),
 INDEX idx_seo_history_tenant_time (tenant_id,checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
