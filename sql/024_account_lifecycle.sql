-- Preserve existing accounts: only new password registrations require verification.
ALTER TABLE users ADD COLUMN email_verified_at DATETIME NULL,
 ADD COLUMN email_verification_required TINYINT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN credentials_version BIGINT UNSIGNED NOT NULL DEFAULT 1;
CREATE TABLE account_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 purpose VARCHAR(16) NOT NULL,
 token_hash BINARY(32) NOT NULL,
 expires_at DATETIME NOT NULL,
 consumed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_account_token_hash(token_hash),
 KEY idx_account_tokens_user(user_id,purpose,consumed_at),
 KEY idx_account_tokens_expiry(expires_at),
 FOREIGN KEY(user_id) REFERENCES users(id),
 CHECK(purpose IN ('verify','reset'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE account_mail_outbox (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 payload_ciphertext MEDIUMBLOB NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 local_exported_at DATETIME NULL,
 KEY idx_account_mail_pending(local_exported_at,id),
 FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE account_action_limits (
 scope_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 window_start BIGINT UNSIGNED NOT NULL,
 attempts INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(scope_hash,window_start),
 KEY idx_account_limits_window(window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
