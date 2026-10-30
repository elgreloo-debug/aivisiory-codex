-- Apply after 001_foundation.sql. MySQL 8 / MariaDB InnoDB; not yet integration-tested.
CREATE TABLE IF NOT EXISTS recommendations (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 finding_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 check_id VARCHAR(100) NOT NULL,
 severity ENUM('critical','high','medium','low') NOT NULL,
 status ENUM('OPEN','IN_PROGRESS','USER_MARKED_FIXED','VERIFIED_FIXED','STILL_PRESENT','NOT_APPLICABLE') NOT NULL DEFAULT 'OPEN',
 priority_score SMALLINT UNSIGNED NOT NULL,
 content_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_finding(tenant_id,project_id,url_id,finding_key),
 UNIQUE KEY uq_recommendation_scope(id,tenant_id,project_id,url_id),
 KEY idx_recommendations_page(tenant_id,project_id,url_id,status,priority_score,id),
 FOREIGN KEY (url_id,tenant_id,project_id) REFERENCES project_urls(id,tenant_id,project_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS recommendation_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 recommendation_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 project_id BIGINT UNSIGNED NOT NULL,
 url_id BIGINT UNSIGNED NOT NULL,
 event_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 actor_user_id BIGINT UNSIGNED NULL,
 event_type ENUM('CREATED','USER_MARKED_FIXED','RECHECK_VERIFIED','RECHECK_STILL_PRESENT','REOPENED') NOT NULL,
 evidence_json LONGTEXT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_recommendation_event(recommendation_id,event_key),
 KEY idx_events_scope(tenant_id,project_id,url_id,created_at,id),
 FOREIGN KEY (recommendation_id,tenant_id,project_id,url_id) REFERENCES recommendations(id,tenant_id,project_id,url_id),
 FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
