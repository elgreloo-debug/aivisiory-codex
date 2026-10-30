-- Add explicit audit event for Google sign-in unlink (not GSC/GA4 disconnect).
ALTER TABLE login_events MODIFY event_type ENUM('registered','login','linked','unlinked') NOT NULL;
