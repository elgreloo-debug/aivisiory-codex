@echo off
setlocal DisableDelayedExpansion
set "PHP_EXE=C:\xampp_n\php\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=C:\xampp\php\php.exe"
if not exist "%PHP_EXE%" set "PHP_EXE=php.exe"
if "%~1"=="" (
  "%PHP_EXE%" "%~dp0google_probe.php"
) else (
  "%PHP_EXE%" "%~dp0google_probe.php" "%~f1"
)
if errorlevel 1 pause
endlocal
