-- Google sign-in identities are distinct from GSC/GA4 OAuth grants.
CREATE TABLE IF NOT EXISTS google_login_identities (
 google_sub VARCHAR(255) NOT NULL PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL UNIQUE,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS login_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 tenant_id BIGINT UNSIGNED NOT NULL,
 method ENUM('google','password') NOT NULL,
 event_type ENUM('registered','login','linked') NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_login_events_tenant(tenant_id,created_at),
 FOREIGN KEY(user_id) REFERENCES users(id),
 FOREIGN KEY(tenant_id,user_id) REFERENCES tenant_memberships(tenant_id,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
