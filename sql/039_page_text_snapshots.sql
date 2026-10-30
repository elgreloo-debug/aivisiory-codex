-- Project-scoped text snapshots, populated only by an authorized capture workflow.
-- Do not store arbitrary user-submitted text as trusted capture evidence.
CREATE TABLE IF NOT EXISTS seo_page_text_snapshots (
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 visible_text MEDIUMTEXT NOT NULL,
 captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,project_id,url_id),
 CONSTRAINT fk_text_snapshot_url FOREIGN KEY (url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
