# AIVisiory v339 — authorized CSV export of stored service reports

## Delivered
- `src/ServiceWorkbench/Csv.php`: bounded, nested-record-to-CSV serializer with formula injection escaping, strict size and depth caps.
- `public/api/local_reports.php`: `GET report_kind=service&report_id=N&format=csv` fetches report through existing tenant/user/project authorization before returning CSV; no untrusted path or filename is accepted.
- `public/analysis_workspace.php`: CSV link next to the existing PDF link for saved service reports.
- `public/assets/js/service-workbench.js`: refresh CSV link after saving a new report.
- `tests/test_service_csv_export_v339.php`: verifies flattening, spreadsheet formula escaping, complexity limits.

## Limitations / remaining work
- MySQL access, real session and tenant isolation, browser download and JS link behavior are not end-to-end tested here.
- Existing 349 factor algorithms and 35 services are not all complete; this change does not change their readiness status.
- Production finance, payments, OAuth and API providers remain unverified.
