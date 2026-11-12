-- Preserve existing lifecycle events; distinguish import cleanup from project/account deletion.
ALTER TABLE data_deletion_events MODIFY COLUMN action
 ENUM('PROJECT_PURGED','ACCOUNT_CLOSED','HOLD_SET','HOLD_RELEASED','IMPORT_EXPIRED','IMPORT_METADATA_PURGED') NOT NULL;
