-- Capture-derived links, scoped to an existing project URL; run after migration 039.
CREATE TABLE IF NOT EXISTS seo_page_link_snapshots (
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 links_json MEDIUMTEXT NOT NULL,
 captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,project_id,url_id),
 CONSTRAINT fk_link_snapshot_url FOREIGN KEY (url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
