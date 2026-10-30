$ErrorActionPreference = 'Stop'
$Root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
Set-Location $Root

function New-TestSecret([int]$Length = 32) {
    $Bytes = New-Object byte[] $Length
    $Generator = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    try { $Generator.GetBytes($Bytes) } finally { $Generator.Dispose() }
    return ([BitConverter]::ToString($Bytes)).Replace('-', '').ToLowerInvariant()
}

docker compose version | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'Docker Compose v2 is required. Start Docker Desktop and retry.' }

if (-not $env:AIVISIORY_TEST_ROOT_PASSWORD) { $env:AIVISIORY_TEST_ROOT_PASSWORD = New-TestSecret 24 }
if (-not $env:AIVISIORY_TEST_DB_PASSWORD) { $env:AIVISIORY_TEST_DB_PASSWORD = New-TestSecret 24 }
if (-not $env:AIVISIORY_TEST_ADMIN_PASSWORD) { $env:AIVISIORY_TEST_ADMIN_PASSWORD = New-TestSecret 24 }
if (-not $env:AIVISIORY_TEST_RATE_SECRET) { $env:AIVISIORY_TEST_RATE_SECRET = New-TestSecret 32 }
if (-not $env:AIVISIORY_TEST_MYSQL_PORT) { $env:AIVISIORY_TEST_MYSQL_PORT = '33306' }
if (-not $env:AIVISIORY_TEST_WEB_PORT) { $env:AIVISIORY_TEST_WEB_PORT = '8080' }
if (-not $env:AIVISIORY_TEST_PHPMYADMIN_PORT) { $env:AIVISIORY_TEST_PHPMYADMIN_PORT = '8081' }

New-Item -ItemType Directory -Force -Path 'verification/v465' | Out-Null
$Compose = @('compose', '-f', 'infra/compose.integration.yml')
& docker @Compose up -d --build
if ($LASTEXITCODE -ne 0) { throw 'Docker Compose could not start the local MySQL/phpMyAdmin/Apache stack.' }

$Healthy = $false
for ($Try = 0; $Try -lt 90; $Try++) {
    $MysqlId = (& docker @Compose ps -q mysql).Trim()
    $WebId = (& docker @Compose ps -q web).Trim()
    $MysqlState = if ($MysqlId) { (& docker inspect --format '{{.State.Health.Status}}' $MysqlId 2>$null).Trim() } else { '' }
    $WebState = if ($WebId) { (& docker inspect --format '{{.State.Health.Status}}' $WebId 2>$null).Trim() } else { '' }
    if ($MysqlState -eq 'healthy' -and $WebState -eq 'healthy') { $Healthy = $true; break }
    Start-Sleep -Seconds 2
}
if (-not $Healthy) {
    & docker @Compose ps
    throw 'MySQL or Apache did not become healthy. Inspect docker compose logs.'
}

& docker compose --profile integration -f infra/compose.integration.yml run --build --rm test-runner
if ($LASTEXITCODE -ne 0) { throw 'PHP or MySQL integration tests failed. Reports are in verification/v465.' }
& docker compose --profile browser -f infra/compose.integration.yml run --build --rm browser-tests
if ($LASTEXITCODE -ne 0) { throw 'Chromium browser tests failed. See verification/v465/browser_apache_smoke_v465.json.' }

Write-Host 'PASS: disposable MySQL 8, PHP, Apache, offline, integration and browser checks completed.'
Write-Host "phpMyAdmin: http://127.0.0.1:$env:AIVISIORY_TEST_PHPMYADMIN_PORT/ (user aivisiory_test)"
Write-Host "Apache: http://127.0.0.1:$env:AIVISIORY_TEST_WEB_PORT/aivisiory/en/"
Write-Host 'The stack remains available for review. Stop it with: docker compose -f infra/compose.integration.yml down'
