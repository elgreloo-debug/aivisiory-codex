# XAMPP Setup (owner's Windows environment)

Target path from the accepted master prompt: `C:\xampp\_n\htdocs\aivisiory`; local URL: `http://localhost/aivisiory`. This is an installation guide, not a claim that XAMPP was run in this Linux sandbox.

1. Keep a copy of the current project and database; unpack the release into the target path. Apache DocumentRoot/base path must preserve `/aivisiory/`; ensure mod_rewrite and `.htaccess` are enabled.
2. Use PHP 8.x with DOM, mbstring, PDO MySQL, curl/zip as required by current modules. Do not install Composer/Node or a different framework.
3. Verify actual MySQL version with `SELECT VERSION(), @@version_comment;`; do not assume MariaDB equals MySQL.
4. Create a dedicated disposable test DB and user (not production). Supply DSN/user/password through environment or private local config outside the public tree. Never put secrets in ZIP.
5. Run `php scripts/migrate.php --plan`, inspect, then `--apply` only against the disposable DB; run `--status` and repeat apply. Production migration requires separate authorization and a tested backup.
6. Run `python3 scripts/offline_gate_v453.py`; set the integration gate's exact disposable DSN/opt-in variables only for isolated tests. Read its destructive restore warning first.
7. Start local PHP HTTP or Apache and test `/aivisiory/`, `/aivisiory/ru`, `/aivisiory/ua`, login, wallet and public routes. Do not expose source, SQL, tests, configs or audit files publicly.
8. Live OAuth, paid API and payment calls remain disabled until separate approval.
