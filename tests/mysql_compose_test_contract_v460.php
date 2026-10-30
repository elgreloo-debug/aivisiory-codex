<?php
declare(strict_types=1);
$compose=file_get_contents(__DIR__.'/../infra/compose.integration.yml');
$gate=file_get_contents(__DIR__.'/../scripts/integration_gate_v453.py');
$restore=file_get_contents(__DIR__.'/integration/pdo_restore_v453.php');
$runner=file_get_contents(__DIR__.'/../scripts/run_mysql_test_stack.ps1');
foreach([
 'configurable MySQL image'=>'${AIVISIORY_TEST_MYSQL_IMAGE:-mysql:8.4}',
 'phpMyAdmin image'=>'image: phpmyadmin:5.2.3-apache',
 'phpMyAdmin points to MySQL'=>'PMA_HOST: mysql',
 'internal-only test network'=>'internal: true',
 'ephemeral database storage'=>'/var/lib/mysql:size=512m',
 'test runner requires integration profile'=>'profiles: [integration]',
 'browser runner requires browser profile'=>'profiles: [browser]',
 'web has app-scoped database user'=>'AIVISIORY_DB_USER: aivisiory_test',
 'runner has separate admin user'=>'AIVISIORY_DB_USER: aivisiory_test_admin',
 'phpMyAdmin uses app-scoped user'=>'PMA_USER: aivisiory_test',
] as $label=>$needle) if(!str_contains($compose,$needle)) throw new RuntimeException('Missing Compose contract: '.$label);
if(!str_contains($gate,"getenv('AIVISIORY_DOCKER_TEST_RUNNER')=='YES'")||!str_contains($gate,'mysql:host=mysql;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4')) throw new RuntimeException('Docker runner DSN is not explicitly gated');
if(!str_contains($restore,"getenv('AIV_TEST_ALLOW_DESTRUCTIVE')!=='YES'")||!str_contains($restore,'aivisiory_integration_restore_test')) throw new RuntimeException('Restore drill is not explicitly disposable-gated');
if(!str_contains($runner,'New-TestSecret')) throw new RuntimeException('Windows runner does not generate test-only credentials');
echo "PASS static disposable MySQL/phpMyAdmin/Apache/browser test-stack contract\n";
