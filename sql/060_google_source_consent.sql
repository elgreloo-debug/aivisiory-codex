-- Preserve previous project connections and their foreign keys.
ALTER TABLE google_connections
 ADD COLUMN consent_source ENUM('LEGACY','GSC','GA4') NOT NULL DEFAULT 'LEGACY',
 ADD UNIQUE KEY uq_google_source_subject (tenant_id,project_id,google_subject,consent_source),
 DROP INDEX uq_google_project_subject;
