-- Diagnostic status is explicitly not evidence of a successful live connection.
CREATE TABLE IF NOT EXISTS platform_provider_diagnostics (
 provider VARCHAR(32) NOT NULL PRIMARY KEY,
 status ENUM('error','incomplete','not_tested') NOT NULL,
 error_code VARCHAR(64) NOT NULL,
 detail VARCHAR(700) NOT NULL,
 checked_by BIGINT UNSIGNED NOT NULL,
 checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_provider_diag_time (checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
