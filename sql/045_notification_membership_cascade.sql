-- Remove private in-app notices when the owning tenant membership is deleted.
ALTER TABLE user_notifications DROP FOREIGN KEY fk_user_notification_member;
ALTER TABLE user_notifications ADD CONSTRAINT fk_user_notification_member
 FOREIGN KEY(tenant_id,user_id) REFERENCES tenant_memberships(tenant_id,user_id) ON DELETE CASCADE;
