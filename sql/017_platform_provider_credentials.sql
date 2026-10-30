-- Owner-managed encrypted credentials; never return ciphertext in browser output.
CREATE TABLE IF NOT EXISTS platform_provider_credentials (
 provider VARCHAR(32) NOT NULL PRIMARY KEY,
 secret_ciphertext TEXT NOT NULL,
 key_fingerprint CHAR(16) NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (updated_by) REFERENCES platform_administrators(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS platform_provider_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 provider VARCHAR(32) NOT NULL,
 admin_id BIGINT UNSIGNED NOT NULL,
 action ENUM('SET','REMOVE') NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (admin_id) REFERENCES platform_administrators(id),
 KEY idx_provider_time (provider,occurred_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
