@echo off
setlocal DisableDelayedExpansion
cd /d "%~dp0"
chcp 65001 >nul
set "PHP_EXE=php.exe"
where php.exe >nul 2>nul
if errorlevel 1 set "PHP_EXE=C:\xampp\php\php.exe"
"%PHP_EXE%" -r "exit(PHP_VERSION_ID>=80100 && extension_loaded('curl') && function_exists('proc_open') ? 0 : 1);"
if errorlevel 1 (
 echo Required: PHP 8.1+ with curl and proc_open in PATH or C:\xampp\php.
 pause
 exit /b 1
)
if "%~1"=="" goto default_check
if /i "%~1"=="google" goto google_prompt
set "AIVISIORY_LOCAL_GOOGLE_JSON=%~f1"
set "AIVISIORY_ENV=test"
echo Google OAuth check. Open http://localhost:8787/google only while this window is running.
echo Press Ctrl+C to stop. If the server stops, do not continue.
"%PHP_EXE%" -d display_errors=0 -d log_errors=0 -S 127.0.0.1:8787 scripts/local_provider_check.php 2>nul
echo Local server stopped. Check that port 8787 is available.
pause
exit /b 1
:google_prompt
set "AIVISIORY_ENV=test"
set "AIVISIORY_LOCAL_GOOGLE_JSON=:env:"
echo Google OAuth. Enter the credentials only here. Keep this window open.
powershell.exe -NoProfile -Command "$ErrorActionPreference='Stop'; $env:AIVISIORY_GOOGLE_CLIENT_ID=(Read-Host 'Client ID').Trim(); $s=Read-Host 'Client Secret' -AsSecureString; $env:AIVISIORY_GOOGLE_CLIENT_SECRET=([System.Net.NetworkCredential]::new('', $s)).Password; Write-Host 'Open http://localhost:8787/google and press Ctrl+C here to stop'; try { & $env:PHP_EXE -d display_errors=0 -d log_errors=0 -S 127.0.0.1:8787 scripts/local_provider_check.php 2>$null } finally { Remove-Item Env:AIVISIORY_GOOGLE_CLIENT_SECRET; $s.Dispose() }"
echo Local server stopped. Check port 8787 if startup failed.
pause
exit /b 1
:default_check
echo After PHP reports that the server has started, open http://localhost:8787/
echo Stop with Ctrl+C. Do not enter credentials if startup fails.
"%PHP_EXE%" -d display_errors=0 -d log_errors=0 -S 127.0.0.1:8787 scripts/local_provider_check.php
pause
