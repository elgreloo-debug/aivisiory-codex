-- Apply after 001_foundation.sql. Draft for local MySQL/MariaDB validation.
CREATE TABLE IF NOT EXISTS login_attempts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 identity_digest BINARY(32) NOT NULL,
 attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 succeeded TINYINT(1) NOT NULL DEFAULT 0,
 KEY idx_attempts_digest_time(identity_digest,attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- SECURITY GATE: server-side rate limiter using this table is NOT YET implemented.
-- Never store raw passwords, emails or IP addresses in this table.
