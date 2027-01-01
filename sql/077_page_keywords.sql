-- Personal keyword selections for a specific project URL. Empty lists retain
-- their revision to prevent an old browser tab from undoing a removal.
CREATE TABLE page_keywords (
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 revision BIGINT UNSIGNED NOT NULL,
 keywords_json JSON NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id,project_id,user_id,url_id),
 KEY idx_page_keywords_user (user_id),
 FOREIGN KEY (tenant_id,project_id,user_id) REFERENCES project_memberships(tenant_id,project_id,user_id),
 FOREIGN KEY (url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id),
 CHECK (revision > 0),
 CHECK (JSON_TYPE(keywords_json)='ARRAY' AND JSON_LENGTH(keywords_json)<=50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
