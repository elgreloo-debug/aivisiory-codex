<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Visual-line pagination preserving tagged paragraph ids and bounded heading context. */
final class PdfPagination {
 public static function split(array $lines,array $groups,array $keep,int $capacity=47):array {
  if($capacity<3||count($lines)!==count($groups))throw new \InvalidArgumentException('INVALID_PDF_LAYOUT');
  $starts=[];$ends=[];foreach($groups as $i=>$group){$starts[$group]??=$i;$ends[$group]=$i+1;}
  $pages=[];$pageGroups=[];$total=count($lines);
  for($start=0;$start<$total;$start=$end){
   $end=min($start+$capacity,$total);
   // Move only blocks that fit on one page. Oversized paragraphs may continue.
   do{$moved=false;
    foreach($keep as $group=>$following){
     if(!isset($starts[$group])||$starts[$group]<$start||$starts[$group]>=$end)continue;
     $needed=$ends[$group];$remaining=$following;
     while($needed<$total&&$remaining>0){if(trim($lines[$needed])!=='')$remaining--;$needed++;}
     if($needed>$end&&$needed-$starts[$group]<=$capacity&&$starts[$group]>$start){$end=$starts[$group];$moved=true;break;}
    }
   }while($moved);
   $pages[]=array_slice($lines,$start,$end-$start);$pageGroups[]=array_slice($groups,$start,$end-$start);
  }
  return [$pages,$pageGroups];
 }
}
