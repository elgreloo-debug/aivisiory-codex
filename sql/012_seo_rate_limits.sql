-- v75: atomic per-window limits for preliminary page checks.
CREATE TABLE IF NOT EXISTS seo_check_limits (
 scope_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 window_start BIGINT UNSIGNED NOT NULL,
 request_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY (scope_key, window_start),
 KEY idx_seo_check_limits_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Housekeeping (daily): DELETE FROM seo_check_limits WHERE window_start < UNIX_TIMESTAMP() - 172800;
