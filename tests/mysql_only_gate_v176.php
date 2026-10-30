<?php
declare(strict_types=1);
$compose=file_get_contents(__DIR__.'/../infra/compose.integration.yml');
$gate=file_get_contents(__DIR__.'/../scripts/mysql_only_gate_v176.php');
if (!preg_match('/^\s*image:\s*\$\{AIVISIORY_TEST_MYSQL_IMAGE:-mysql:8\.4\}\s*$/m',$compose)) throw new RuntimeException('Missing configurable integration MySQL image');
if (!str_contains($compose,'PMA_HOST: mysql')) throw new RuntimeException('phpMyAdmin is not bound to the disposable MySQL service');
if (!str_contains($gate,'MySqlServerPolicy::accepts(')) throw new RuntimeException('Missing shared server policy');
echo "PASS MySQL integration image and compatible server check\n";
