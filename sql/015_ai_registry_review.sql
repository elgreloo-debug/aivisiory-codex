-- Offline-only registry proposal workflow. Run after existing migrations.
-- This schema does NOT deploy registry changes or authorize AI provider calls.
CREATE TABLE IF NOT EXISTS ai_registry_admin_permissions (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 can_propose TINYINT(1) NOT NULL DEFAULT 0,
 can_review TINYINT(1) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ai_registry_review_state (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 base_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT chk_registry_singleton CHECK (id=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ai_registry_proposals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 author_id BIGINT UNSIGNED NOT NULL,
 reason VARCHAR(500) NOT NULL,
 base_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 proposed_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 proposal_json JSON NOT NULL,
 status ENUM('PENDING_REVIEW','APPROVED_OFFLINE_ONLY','REJECTED') NOT NULL DEFAULT 'PENDING_REVIEW',
 reviewer_id BIGINT UNSIGNED NULL,
 reviewed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_registry_proposals_status (status,id),
 KEY idx_registry_proposals_author (author_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ai_registry_review_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 proposal_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 event_type ENUM('PROPOSED','APPROVED_OFFLINE_ONLY','REJECTED') NOT NULL,
 payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_registry_events_proposal (proposal_id,id),
 CONSTRAINT fk_registry_events_proposal FOREIGN KEY (proposal_id) REFERENCES ai_registry_proposals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Seed ai_registry_review_state.id=1 with the SHA256 of the actual, server-owned
-- registry document using ModelRegistryChange::propose's base_sha256 convention.
-- Do not create active admins or silently seed trusted hashes here.
