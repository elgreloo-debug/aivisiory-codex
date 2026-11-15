-- Cover project/state counts used by the opt-in shared queue admission budget.
-- Secondary indexes only; no row data changes, deletion or feature activation.
ALTER TABLE offline_analysis_jobs ADD KEY idx_offline_shared_budget (project_id,status);
ALTER TABLE seo_jobs ADD KEY idx_seo_shared_budget (project_id,status);
ALTER TABLE groq_execution_jobs ADD KEY idx_groq_shared_budget (project_id,state);
