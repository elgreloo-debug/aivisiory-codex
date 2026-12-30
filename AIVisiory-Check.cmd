@echo off
setlocal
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
echo After PHP reports that the server has started, open http://localhost:8787/
echo Stop with Ctrl+C. Do not enter credentials if startup fails.
"%PHP_EXE%" -d display_errors=0 -d log_errors=0 -S 127.0.0.1:8787 scripts/local_provider_check.php
pause
