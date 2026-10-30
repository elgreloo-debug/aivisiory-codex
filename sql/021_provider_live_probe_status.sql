-- Allow an explicitly authenticated read-only API probe to report connected.
ALTER TABLE platform_provider_diagnostics MODIFY COLUMN status ENUM('error','incomplete','not_tested','connected') NOT NULL;
