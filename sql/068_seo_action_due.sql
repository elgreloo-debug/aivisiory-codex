-- A personal calendar deadline belongs to the existing action fingerprint.
ALTER TABLE seo_action_progress ADD COLUMN due_on DATE NULL;
