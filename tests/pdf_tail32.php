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

// The following page used to begin with currency and revenue, separated
// from the check that explained which observations they referred to.
function verifySection(int $tail,int $expected):void {
 $lines=$groups=$keep=[];
 for($i=0;$i<47+$tail;$i++){
  $lines[]="line-$i";
  $groups[]=$i;
  $keep[$i]=in_array($i,[44,50],true)?2:0;
 }
 [$pages,$parts]=PdfPagination::split($lines,$groups,$keep);
 if(count($pages)!==2||array_merge(...$parts)!==$groups||array_merge(...$pages)!==$lines||
    count($pages[0])!==$expected||count($pages[1])>47)
  throw new RuntimeException("Finding detached from its values at tail $tail");
}
verifySection(37,44);
verifySection(44,44);
verifySection(45,47);
echo "PASS complete findings when space permits, fixed page count and capacity\n";
// A long recommendations section fits on page two but must never leave
// its parent heading behind as the last line of the previous page.
$ids=range(0,54);
$lines=array_map(static fn($i)=>"row-$i",$ids);
foreach([[20=>1],[19=>1,20=>1]] as $keep){
 [$pages,$parts]=PdfPagination::split($lines,$ids,$keep);
 $expected=isset($keep[19])?19:20;
 if(count($pages)!==2||count($pages[0])!==$expected||array_merge(...$parts)!==$ids)
  throw new RuntimeException('Recommendations or parent heading split');
}
echo "PASS long recommendations and parent context\n";
