-- Optional names belong to the existing user preferences and follow account erasure.
ALTER TABLE user_preferences
 ADD COLUMN first_name VARCHAR(80) NOT NULL DEFAULT '',
 ADD COLUMN last_name VARCHAR(80) NOT NULL DEFAULT '';
