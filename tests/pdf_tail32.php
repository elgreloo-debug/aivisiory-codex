<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/PdfPagination.php';
use AIVisiory\ServiceWorkbench\PdfPagination;
function verifyTail(array $lengths,array $keep=[],bool $requireBalance=true):void {
 $lines=$ids=[];
 foreach($lengths as $i=>$n){
  $keep[$i]??=0;
  foreach(range(1,$n) as $j){$lines[]="$i-$j";$ids[]=$i;}
 }
 [$pages,$groups]=PdfPagination::split($lines,$ids,$keep);
 if(array_merge(...$pages)!==$lines||array_merge(...$groups)!==$ids||max(array_map('count',$pages))>47)
  throw new RuntimeException('Text, group order or capacity changed');
 if($requireBalance&&count(end($pages))<8)throw new RuntimeException('Short final page');
 foreach($groups as $p=>$row)foreach($row as $j=>$id){
  if(($row[$j-1]??null)===$id)continue;
  if($lengths[$id]<=47&&count(array_keys($row,$id,true))!==$lengths[$id])throw new RuntimeException('Split paragraph');
  if($p<count($pages)-1&&$j+$lengths[$id]+$keep[$id]>count($row)&&$lengths[$id]+$keep[$id]<=47)throw new RuntimeException('Orphan heading');
 }
}
verifyTail(array_fill(0,48,1));
verifyTail([25,10,1,3,4,3,3],[2=>2]);
verifyTail([47,1],[],false);
verifyTail([95],[],false);
verifyTail([47,27,8,1,8,5],[3=>2]);
echo "PASS final pages, unsplittable paragraphs, headings and group order\n";
