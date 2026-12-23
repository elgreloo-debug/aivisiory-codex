-- 0 queued, 1 claimed (uncertain on crash), 2 accepted by mail(), 3 obsolete, 4 rejected.
ALTER TABLE account_mail_outbox
 ADD COLUMN mail_state TINYINT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN mail_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 ADD COLUMN mail_next_at DATETIME NULL,
 ADD COLUMN mail_claimed_at DATETIME NULL,
 ADD COLUMN mail_accepted_at DATETIME NULL,
 ADD KEY idx_php_mail (mail_state,local_exported_at,id),
 ADD CHECK (mail_state BETWEEN 0 AND 4);
