-- A provider response identity cannot settle more than one Groq job.
ALTER TABLE groq_execution_jobs ADD COLUMN provider_request_id_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD UNIQUE KEY uq_groq_provider_request(provider_request_id_sha256);
