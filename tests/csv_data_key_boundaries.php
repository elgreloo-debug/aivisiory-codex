<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
use AIVisiory\ServiceWorkbench\Csv;
$checks=0;
function csvBoundaryCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
$record=['groups'=>['a.b'=>1,'a'=>['b'=>2],''=>3,str_repeat('Я',250)=>4],'formula'=>'=1+1'];
$csv=Csv::render($record);$stream=fopen('php://temp','w+');fwrite($stream,$csv);rewind($stream);$rows=[];while(($row=fgetcsv($stream,0,',','"',''))!==false)$rows[]=$row;fclose($stream);
foreach([['groups["a.b"]','1'],['groups.a.b','2'],['groups[""]','3'],['groups["'.str_repeat('Я',250).'"]','4'],['formula',"'=1+1"]] as $expected)csvBoundaryCheck(in_array($expected,$rows,true),'data-key path or formula must be preserved');
csvBoundaryCheck(count(array_unique(array_column(array_slice($rows,1),0)))===5,'all field paths distinct');
csvBoundaryCheck(substr_count(Csv::render(['items'=>array_fill(0,10000,1)]),"\n")===10001,'exact10000 leaf budget');
try{Csv::render(['items'=>array_fill(0,10001,1)]);throw new LogicException('leaf limit missed');}catch(InvalidArgumentException $e){csvBoundaryCheck($e->getMessage()==='REPORT_TOO_COMPLEX','10001st leaf rejected');}
try{Csv::render([str_repeat('x',2049)=>1]);throw new LogicException('key limit missed');}catch(InvalidArgumentException $e){csvBoundaryCheck($e->getMessage()==='INVALID_REPORT_FIELD','2049-byte key rejected');}
$record=array_fill(0,800,1);for($i=0;$i<4;$i++)$record=[str_repeat('x',2000)=>$record];
try{Csv::render($record);throw new LogicException('output budget missed');}catch(InvalidArgumentException $e){csvBoundaryCheck($e->getMessage()==='REPORT_TOO_LARGE','repeated long paths cannot expand export beyond4MiB');}
echo "PASS $checks CSV path/size boundary assertions\n";
