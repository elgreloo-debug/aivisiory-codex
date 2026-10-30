# MySQL 8 test stack handoff — v465

## Preferred route: Windows with Docker Desktop

1. Install/start Docker Desktop with the WSL 2 backend. Confirm Docker Desktop shows the engine as running.
2. Extract the current AIVisiory v465 project ZIP to a local folder. Open PowerShell in that folder.
3. Check the engine and Compose client:

   ```powershell
   docker info
   docker compose version
   ```

4. Start the isolated test stack and run migrations, SQL integration, PHP, Apache and Chromium checks:

   ```powershell
   .\scripts\run_mysql_test_stack.ps1
   ```

   The script creates temporary test passwords, uses a separate disposable MySQL 8 database, binds ports to localhost, and saves new evidence under `verification/v465/`. It does not call live AI, Google or payment APIs. Do not point it at production data or credentials.

5. Review the output and reports in `verification/v465/`. phpMyAdmin is at `http://127.0.0.1:8081/`; Apache is at `http://127.0.0.1:8080/aivisiory/en/`.
6. When finished, stop the containers from the project folder:

   ```powershell
   docker compose -f infra/compose.integration.yml down
   ```

   MySQL data is held in a temporary container filesystem. The script leaves the stack running so results can be reviewed until it is stopped.

If a port is already occupied, choose unused loopback ports before starting, for example:

```powershell
$env:AIVISIORY_TEST_MYSQL_PORT = '33316'
$env:AIVISIORY_TEST_WEB_PORT = '8090'
$env:AIVISIORY_TEST_PHPMYADMIN_PORT = '8091'
.\scripts\run_mysql_test_stack.ps1
```

## Linux/WSL alternative

Use a VM or machine with Docker Engine, Compose v2, cgroups, mount namespaces and Unix sockets enabled. From the repository root run:

```bash
./scripts/run_mysql_test_stack.sh
```

## If Docker Desktop is unavailable

Use a disposable Linux VM or a self-hosted CI runner with Docker Engine. Keep it isolated from production, permit Docker daemon sockets and container mounts, and destroy its test database/VM after acceptance. The current managed ChatGPT workspace denies those kernel/runtime capabilities, so further apt installs here cannot make this stack run.

Do not expose the Docker daemon over an unauthenticated TCP port or weaken the Docker socket permissions. A remote MySQL endpoint alone is insufficient for the complete acceptance run because this stack also needs Apache, phpMyAdmin and Selenium Chromium containers.

## Current evidence

- Compose configuration parse: PASS.
- Offline gate: 22 suites PASS; 275 PHP files linted, 0 errors.
- Full standalone PHP suite: 385 PASS, 0 FAIL.
- Runtime stack: BLOCKED in this sandbox before containers start; no database migrations were executed.
- 349-factor full end-to-end certification: 0/349; local fixtures are not certification.
