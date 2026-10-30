<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SqlMigrationSplitter.php';
use AIVisiory\Infrastructure\SqlMigrationSplitter;
function check(bool $ok,string $why):void {if(!$ok) throw new RuntimeException($why);}
$root=dirname(__DIR__);
$files=glob($root.'/sql/[0-9][0-9][0-9]_*.sql');
check(count($files)>=28,'at least 28 migrations');
$total=0;
foreach($files as $file) {$statements=SqlMigrationSplitter::statements((string)file_get_contents($file));check(count($statements)>0,basename($file));$total+=count($statements);}
check(count(SqlMigrationSplitter::statements("-- note\nCREATE TABLE x (s VARCHAR(10) DEFAULT ';'); /* comment */\nCREATE TABLE y (x INT);"))===2,'quoted semicolon');
foreach(["CREATE TABLE x (s TEXT", "CREATE TABLE x (s TEXT); /* unclosed", "-- only comment\n"] as $bad) {
    try { SqlMigrationSplitter::statements($bad);throw new RuntimeException('accepted invalid SQL'); } catch (RuntimeException $e) {check($e->getMessage()!=='accepted invalid SQL','must reject malformed SQL');}
}
echo "PASS: parsed ".count($files)." migration files, $total statements; malformed SQL rejected\n";
