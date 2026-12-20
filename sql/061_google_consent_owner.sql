-- Keep encrypted tokens and existing binding IDs. Two members of the same
-- project must never reuse each other's refresh token for the same Google sub.
ALTER TABLE google_connections
 ADD UNIQUE KEY uq_google_owner_source (tenant_id,project_id,user_id,google_subject,consent_source),
 DROP INDEX uq_google_source_subject;
