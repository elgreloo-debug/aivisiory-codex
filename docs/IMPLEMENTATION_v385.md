# v385 — ServiceWorkbench report ownership isolation

## Code change
- `src/ServiceWorkbench/Store.php::get`: report SELECT now scopes by tenant, project **and requesting user**.
- `src/ServiceWorkbench/Store.php::page`: report list and count now scope by tenant, project **and requesting user**.
- Existing membership verification and write idempotency scope retained.

## Tests and limitations
- `tests/test_service_run_user_isolation_v385.php`: static SQL and parameter binding assertions.
- Full ServiceWorkbench integration test blocked by PHP_DOM_EXTENSION_REQUIRED.
- No PDO MySQL driver or database integration verified. Verify product requirements: if reports are intended to be shared among project members, implement an explicit, permission-checked sharing policy instead of removing user scope.
