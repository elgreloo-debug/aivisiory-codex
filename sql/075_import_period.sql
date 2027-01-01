-- Only successful private Google imports have an indexed reporting period.
-- The virtual field does not duplicate report contents.
ALTER TABLE service_runs
 ADD COLUMN import_period_end VARCHAR(10) GENERATED ALWAYS AS (
  CASE WHEN service_id IN ('ga4','gsc') AND state='PARTIAL' AND source='USER_IMPORTED'
    AND CHAR_LENGTH(report_json->>'$.detail.period.end')=10
  THEN report_json->>'$.detail.period.end' END
 ) VIRTUAL,
 ADD KEY idx_import_period (tenant_id,project_id,user_id,service_id,import_period_end,id);
