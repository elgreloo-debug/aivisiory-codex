<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/JsonDatasetChunk.php';
require_once __DIR__.'/../src/ServiceWorkbench/Analytics.php';
use AIVisiory\ServiceWorkbench\{JsonDatasetChunk as J,Analytics};
$n=0;function chunkCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$rows=J::decode('[{"clicks":1e0,"n":9007199254740993,"huge":123456789012345678901234567890,"text":"Україна"}]');
chunkCheck(is_float($rows[0]['clicks'])&&$rows[0]['clicks']===1.0,'exponent retains PHP numeric type');chunkCheck($rows[0]['n']===9007199254740993,'integer notrounded inbrowser');chunkCheck($rows[0]['huge']==='123456789012345678901234567890','larger integers notrounded');chunkCheck($rows[0]['text']==='Україна','Unicode preserved');
$raw='[{"date":"2026-10-20","query":"x","url":"https://example.org/a","clicks":1e0,"impressions":2,"position":3}]';
try{Analytics::gsc(['start'=>'2026-10-01','end'=>'2026-10-31','rows'=>J::decode($raw)]);throw new LogicException('numeric literal silently coerced');}catch(InvalidArgumentException $e){chunkCheck($e->getMessage()==='INVALID_INTEGER','same validation asCLI,not reserialized JS number');}
foreach(['{}','[]','[1]','[[]]','[{}]',str_repeat(' ',200001)] as $bad)try{J::decode($bad);throw new LogicException('bad shape accepted');}catch(InvalidArgumentException $e){chunkCheck(true,'shape/size rejected');}
try{J::decode('[{"x":1},]');throw new LogicException('bad syntax accepted');}catch(JsonException $e){chunkCheck(true,'strict JSON syntax');}
$row=json_encode(['text'=>str_repeat('x',199987)]);$raw='['.$row.']';chunkCheck(strlen($raw)===200000&&count(J::decode($raw))===1,'exact raw byte bound');
chunkCheck(count(J::decode(json_encode(array_fill(0,500,['x'=>1]))))===500,'exact500 rows accepted');
try{J::decode(json_encode(array_fill(0,501,['x'=>1])));throw new LogicException('501 rows accepted');}catch(InvalidArgumentException $e){chunkCheck($e->getMessage()==='INVALID_ROWS','501 rows rejected');}
echo "PASS $n raw JSON dataset chunk assertions\n";
