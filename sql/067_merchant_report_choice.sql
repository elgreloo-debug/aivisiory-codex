-- Append only. Existing GSC and GA4 enum values retain their ordinals.
ALTER TABLE project_report_choices MODIFY COLUMN source ENUM('gsc','ga4','merchant') NOT NULL;
