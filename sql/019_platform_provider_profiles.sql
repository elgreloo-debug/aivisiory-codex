-- Multi-field provider configuration: all values encrypted, only owner can edit.
CREATE TABLE IF NOT EXISTS platform_provider_profiles (
 provider VARCHAR(32) NOT NULL PRIMARY KEY,
 config_ciphertext TEXT NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (updated_by) REFERENCES platform_administrators(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS platform_provider_profile_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(32) NOT NULL,
 admin_id BIGINT UNSIGNED NOT NULL,
 action ENUM('SET','REMOVE') NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (admin_id) REFERENCES platform_administrators(id),
 KEY idx_provider_time (provider,occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
