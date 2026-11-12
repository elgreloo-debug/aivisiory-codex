-- Immutable content hashes from this point forward. Legacy baselines are explicitly labelled.
CREATE TABLE IF NOT EXISTS schema_migration_integrity (
 filename VARCHAR(190) NOT NULL PRIMARY KEY,
 sha256 CHAR(64) NOT NULL,
 origin VARCHAR(32) NOT NULL,
 recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
