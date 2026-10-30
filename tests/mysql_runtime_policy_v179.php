<?php
declare(strict_types=1);
require_once __DIR__.'/../src/MySqlServerPolicy.php';
use AIVisiory\Infrastructure\MySqlServerPolicy;
$cases=[
 ['8.4.7','MySQL Community Server - GPL',true],
 ['8.0.44','MySQL Community Server - GPL',true],
 ['8.0.46-0ubuntu0.24.04.3','Ubuntu',true],
 ['8.0.46-0ubuntu0.24.04.3','(Ubuntu)',true],
 ['5.7.44','MySQL Community Server - GPL',true],
 ['9.0.1','MySQL Community Server',true],
 ['10.0.1','MySQL Server - Commercial',true],
 ['10.11.14','',false],
 ['10.11.14','Debian 12',false],
 ['8.4.7-commercial','MySQL Enterprise Server - Commercial',true],
 ['8.0.44-MariaDB','MariaDB Server',false],
 ['10.11.14-MariaDB','Debian 12',false],
 ['5.5.5-10.6.22-MariaDB','MariaDB Server',false],
 ['10.5.27-MariaDB','MariaDB Server',false],
 ['11.4.2-MariaDB','MariaDB Server',false],
 ['8.4.7','Percona Server (GPL), Release 1',true],
 ['8.0.42','TiDB Server',false],
 ['8.0.42','OceanBase Server',false],
 ['5.6.51','MySQL Community Server',false],
 ['8.4','MySQL Community Server',false],
 ['','',false],
];
foreach ($cases as [$v,$comment,$expected]) if (MySqlServerPolicy::accepts($v,$comment)!==$expected) throw new RuntimeException('Policy case failed: '.$v.' / '.$comment);
$source=file_get_contents(__DIR__.'/../src/Db.php');
if (!str_contains($source,'MySqlServerPolicy::assertConnection($db)')) throw new RuntimeException('Runtime connection does not enforce vendor policy');
echo 'PASS MySQL-compatible server policy (MySQL/Percona 5.7+; MariaDB rejected): '.count($cases).' cases; enforced on Db::connect'.PHP_EOL;
