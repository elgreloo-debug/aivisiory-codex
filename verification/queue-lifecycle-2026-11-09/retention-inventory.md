# Read-only retention inventory

77 base tables; no business/legal duration inferred. This inventory does not authorize automatic deletion.

| Table | Scope columns | Project policy | Account policy |
| --- | --- | --- | --- |
| account_action_limits |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| account_mail_outbox | user_id | NOT_PROJECT_SCOPED | ERASE_AUTH_OR_CONNECTION |
| account_tokens | user_id | NOT_PROJECT_SCOPED | ERASE_AUTH_OR_CONNECTION |
| ai_registry_admin_permissions | user_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| ai_registry_proposals |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| ai_registry_review_events |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| ai_registry_review_state |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| billable_operations |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| blog_posts |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| data_deletion_events | tenant_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| data_legal_holds | tenant_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| data_lifecycle_mutex |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| demo_service_prices | tenant_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| google_connections | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | ERASE_AUTH_OR_CONNECTION |
| google_login_identities | user_id | NOT_PROJECT_SCOPED | ERASE_AUTH_OR_CONNECTION |
| google_resource_bindings | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | ERASE_AUTH_OR_CONNECTION |
| growth_actions | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| impact_daily_metrics | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| large_dataset_chunks |  | DERIVED_CHILD | RETENTION_REVIEW_REQUIRED |
| large_dataset_rows |  | DERIVED_CHILD | RETENTION_REVIEW_REQUIRED |
| large_datasets | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| local_page_reports | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| login_attempts |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| login_events | tenant_id, user_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| network_analysis_runs | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| offline_analysis_job_inputs | project_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| offline_analysis_job_large_inputs | project_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| offline_analysis_job_results | project_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| offline_analysis_jobs | project_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| offline_job_billing_links | project_id, user_id | PROTECTED | RETENTION_REVIEW_REQUIRED |
| operator_wallet_actions |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| page_set_reports | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| payment_webhook_events |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_admin_audit |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_administrators |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_price_draft_audit |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_provider_audit |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_provider_credentials |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_provider_diagnostics |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_provider_profile_audit |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_provider_profiles |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| platform_service_price_drafts |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| project_comparison_reports | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| project_lifecycle_events | project_id, tenant_id | PROTECTED | RETENTION_REVIEW_REQUIRED |
| project_memberships | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | REVOKE_ACCESS |
| project_urls | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| projects | tenant_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| provider_catalog |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| provider_usage_daily |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| recommendation_events | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| recommendations | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| schema_migration_integrity |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| schema_migrations |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| seo_action_progress | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| seo_check_limits |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| seo_jobs | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| seo_page_checks | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| seo_page_link_snapshots | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| seo_page_text_snapshots | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| service_alerts | project_id, tenant_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| service_import_chunks |  | DERIVED_CHILD | RETENTION_REVIEW_REQUIRED |
| service_import_row_keys |  | DERIVED_CHILD | RETENTION_REVIEW_REQUIRED |
| service_import_sessions | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| service_monitor_rules | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| service_price_versions |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| service_runs | project_id, tenant_id, user_id | CONFIRMED_PROJECT_PURGE | RETENTION_REVIEW_REQUIRED |
| support_ticket_messages | tenant_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| support_tickets | tenant_id, user_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| tenant_memberships | tenant_id, user_id | NOT_PROJECT_SCOPED | REVOKE_ACCESS |
| tenants |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| user_notifications | tenant_id, user_id | DERIVED_CHILD | ERASE_AUTH_OR_CONNECTION |
| user_preferences | user_id | NOT_PROJECT_SCOPED | ERASE_AUTH_OR_CONNECTION |
| users |  | NOT_PROJECT_SCOPED | PSEUDONYMIZE_LOGIN |
| wallet_accounts | user_id | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| wallet_ledger |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| wallet_reconciliation_audit |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
| wallet_topups |  | NOT_PROJECT_SCOPED | RETENTION_REVIEW_REQUIRED |
