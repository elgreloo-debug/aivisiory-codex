-- Private, idempotent in-app notices. No email or external notification transport.
CREATE TABLE IF NOT EXISTS user_notifications (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 event_key VARCHAR(160) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 event_type ENUM('report_ready','support_reply') NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 read_at DATETIME NULL,
 UNIQUE KEY uq_user_notification_event(tenant_id,user_id,event_key),
 KEY idx_user_notification_inbox(tenant_id,user_id,read_at,created_at,id),
 CONSTRAINT fk_user_notification_member FOREIGN KEY(tenant_id,user_id) REFERENCES tenant_memberships(tenant_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
