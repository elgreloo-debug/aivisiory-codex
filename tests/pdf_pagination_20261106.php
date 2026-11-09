<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/PdfPagination.php';
use AIVisiory\ServiceWorkbench\PdfPagination;
$n=0;
function paginationCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach(range(0,70) as $size){$lines=array_map('strval',range(1,max(1,$size)));if(!$size)$lines=[];$groups=array_keys($lines);foreach([7,47] as $capacity){[$p,$g]=PdfPagination::split($lines,$groups,[], $capacity);paginationCheck(array_merge([], ...$p)===$lines,'all lines preserved');paginationCheck(array_merge([], ...$g)===$groups,'all structure IDs preserved');foreach($p as $page)paginationCheck(count($page)<=$capacity&&count($page)>0,'bounded nonempty pages');}}
$lines=array_map('strval',range(1,52));$groups=array_keys($lines);[$p,$g]=PdfPagination::split($lines,$groups,[46=>2]);paginationCheck(count($p[0])===46&&array_slice($p[1],0,3)===['47','48','49'],'orphan header moves with following lines');
$lines=['a','b','c','d','head','head wrapped','source','evidence'];$groups=[0,1,2,3,4,4,5,6];[$p,$g]=PdfPagination::split($lines,$groups,[4=>2],7);paginationCheck($p===[['a','b','c','d'],['head','head wrapped','source','evidence']],'wrapped heading kept with context');
$lines=['a','b','c','d','header','','source','evidence'];[$p]=PdfPagination::split($lines,range(0,7),[4=>2],7);paginationCheck($p[1]===['header','','source','evidence'],'blank lines do not count as context');
$lines=array_fill(0,60,'long heading');[$p,$g]=PdfPagination::split($lines,array_fill(0,60,0),[0=>2]);paginationCheck(array_map('count',$p)===[47,13],'oversized heading terminates with bounded pages');
echo "PASS $n pagination assertions\n";
