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
   // Leading/trailing separators must not create an empty page.
   while($start<$total&&trim($lines[$start])==='')$start++;
   if($start===$total)break;
   $end=min($start+$capacity,$total);
   // Move only blocks that fit on one page. Oversized paragraphs may continue.
   do{$moved=false;
    for($at=$start+1;$at<$end;$at++){
     $group=$groups[$at];
     if(!isset($keep[$group])||$starts[$group]!==$at)continue;
     $following=$keep[$group];
     $needed=$ends[$group];$remaining=$following;
     while($needed<$total&&$remaining>0){if(trim($lines[$needed])!=='')$remaining--;$needed++;}
     // A near-page-long paragraph may have to split to keep the heading above it.
     if($following===0&&($keep[$groups[$start]]??0)>0){
      $context=$keep[$groups[$start]];
      for($k=$ends[$groups[$start]];$k<$at&&$context>0;$k++)if(trim($lines[$k])!=="")$context--;
      if($context>0)continue;
     }
     if($needed>$end&&$needed-$starts[$group]<=$capacity&&$starts[$group]>$start){$end=$starts[$group];$moved=true;break;}
    }
   }while($moved);
   while($end>$start+1&&trim($lines[$end-1])==='')$end--;
   $pages[]=array_slice($lines,$start,$end-$start);$pageGroups[]=array_slice($groups,$start,$end-$start);
  }
  return [$pages,$pageGroups];
 }
}
