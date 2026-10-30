@echo off
setlocal
REM Use a DISPOSABLE database only. Create database aivisiory_integration_test manually first.
REM Example XAMPP: C:\xampp\php\php.exe (change PHP_EXE below if needed).
if "%PHP_EXE%"=="" set "PHP_EXE=C:\xampp\php\php.exe"
if "%AIVISIORY_DSN%"=="" (
 echo ERROR: Set AIVISIORY_DSN=mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4
 exit /b 2
)
if not "%AIVISIORY_DISPOSABLE_DB%"=="YES" (
 echo ERROR: Set AIVISIORY_DISPOSABLE_DB=YES to acknowledge disposable database
 exit /b 2
)
"%PHP_EXE%" "%~dp0assert_disposable_mysql_v228.php" || exit /b 1
"%PHP_EXE%" "%~dp0migrate.php" --plan || exit /b 1
"%PHP_EXE%" "%~dp0migrate.php" --apply || exit /b 1
"%PHP_EXE%" "%~dp0mysql_integration_smoke_v177.php" || exit /b 1
"%PHP_EXE%" "%~dp0mysql_wallet_tenant_v225.php" || exit /b 1
echo PASS: XAMPP integration checks
