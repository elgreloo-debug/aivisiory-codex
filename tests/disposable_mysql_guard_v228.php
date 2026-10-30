<?php
declare(strict_types=1);
// Test that the destructive migration launcher cannot run before read-only DB guard.
$root=dirname(__DIR__);
$unix=file_get_contents($root.'/scripts/run_mysql_integration_v225.sh');
$windows=file_get_contents($root.'/scripts/run_xampp_integration_v225.cmd');
$guard=file_get_contents($root.'/scripts/assert_disposable_mysql_v228.php');
$checks=[
 'unix guard precedes apply'=>strpos($unix,'assert_disposable_mysql_v228.php')!==false && strpos($unix,'assert_disposable_mysql_v228.php')<strpos($unix,'migrate.php --apply'),
 'windows guard precedes apply'=>strpos($windows,'assert_disposable_mysql_v228.php')!==false && strpos($windows,'assert_disposable_mysql_v228.php')<strpos($windows,'migrate.php" --apply'),
 'guard validates live database'=>str_contains($guard,'SELECT DATABASE()') && str_contains($guard,"\$name !== 'aivisiory_integration_test'"),
 'guard requires consent'=>str_contains($guard,"getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES'"),
 'guard requires MySQL'=>str_contains($guard,"str_starts_with(\$dsn,'mysql:')"),
 'guard fails closed'=>str_contains($guard,'exit(77)'),
];
foreach($checks as $label=>$pass){echo ($pass?'PASS ':'FAIL ').$label."\n";if(!$pass)exit(1);}
