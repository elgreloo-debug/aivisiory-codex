# v397 — Protected project comparisons and captured link graph

- POST `/project-seo-comparison` (CSRF, authenticated session, project ownership, saved report ID) supports `mode=keywords` (B26/B27) and `mode=links` (E01 sampled graph). Fields: `project_id`, `url_id`, `check_id`, `comparison_ids` JSON integer array; keyword mode additionally `keywords_by_id` JSON map and optional `competitors` JSON array.
- Captured HTML link targets are extracted locally and saved after successful page checks using project/tenant/user membership revalidation in SQL. SQL migration `040_page_link_snapshots.sql` must be applied after 039.
- Graph reads recheck both tenant and project membership inside SQL, reject missing snapshots, and never trust arbitrary client-submitted link graphs.
- E01 includes selected-page graph context only; no sitewide orphan claims. Comparison responses are explicitly unbilled and not persisted.
- Tests are local static/contract checks. Actual MySQL transactions, DOM extraction and browser HTTP route remain untested in this environment.
