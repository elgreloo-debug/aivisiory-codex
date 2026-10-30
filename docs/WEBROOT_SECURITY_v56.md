# Webroot hardening — v56

## Supported local XAMPP setup
Keep the project at `C:\xampp\_n\htdocs\aivisiory`. The root `.htaccess` is now a restrictive compatibility dispatcher. Apache must have `mod_rewrite` enabled and `AllowOverride All` for this directory. Test `http://localhost/aivisiory/ru/`.

## Recommended production deployment
Point the Apache `DocumentRoot` **directly at `.../aivisiory/public`**, keep all other directories outside it. Configure the public base path appropriately (the current application has a hard-coded `/aivisiory` base and is not yet production-domain ready). Do not upload `docs/`, `tests/`, SQL migrations, private content or credentials to the webroot.

## Security smoke checks (run against an actual Apache instance)
Expected HTTP 403: `/aivisiory/src/Db.php`, `/aivisiory/config/example.php`, `/aivisiory/sql/`, `/aivisiory/docs/README.md`, `/aivisiory/README.md`, `/aivisiory/public/router.php`, `/aivisiory/.env`, `/aivisiory/TEST_RESULTS.json`.
Expected HTTP 200 (when dependencies are configured): `/aivisiory/ru/`, `/aivisiory/assets/css/public.css`.
Expected HTTP 404: `/aivisiory/ru/nonexistent-path`.

## Remaining caveats
This is a **static source review**, not a live Apache penetration test. A misconfigured Apache with disabled overrides bypasses `.htaccess`; production must enforce the restriction in the virtual-host configuration. Registration, wallet, dashboard, admin and external integrations remain incomplete.
