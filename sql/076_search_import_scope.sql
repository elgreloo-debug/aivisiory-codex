-- Session-specific digests only. A null dimension represents an unsplit total.
ALTER TABLE service_import_row_keys
 ADD COLUMN gsc_scope BINARY(32) NULL,
 ADD COLUMN gsc_device BINARY(32) NULL,
 ADD COLUMN gsc_country BINARY(32) NULL,
 ADD KEY idx_batch_gsc_scope (session_id,gsc_scope);
ALTER TABLE large_dataset_rows
 ADD COLUMN gsc_scope BINARY(32) NULL,
 ADD COLUMN gsc_device BINARY(32) NULL,
 ADD COLUMN gsc_country BINARY(32) NULL,
 ADD KEY idx_large_gsc_scope (dataset_id,gsc_scope);
