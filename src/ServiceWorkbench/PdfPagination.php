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
  // Rebalance only the last pair. Never introduce another break inside a paragraph.
  $last=count($pages)-1;
  if($last>0&&$capacity>=20&&count($pages[$last])<8){
   $prev=$last-1;
   $ids=$pageGroups[$prev];
   $tail=count($pages[$last]);
   $count=count($ids);
   if(end($ids)!==$pageGroups[$last][0]){
    $context=0;
    $cut=null;
    for($i=0;$i<$count;$i++){
     $nonempty=trim($pages[$prev][$i])!=='';
     $remaining=$count-$i+$tail;
     if($context===0&&$i>=intdiv($capacity,2)&&$nonempty&&$ids[$i]!==$ids[$i-1]
        &&$remaining>=8&&$remaining<=$capacity)$cut=$i;
     if($nonempty)$context=max(0,$context-1);
     if(($ids[$i+1]??null)!==$ids[$i])$context=max($context,$keep[$ids[$i]]??0);
    }
    if($cut!==null){
     $pages[$last]=array_merge(array_splice($pages[$prev],$cut),$pages[$last]);
     $pageGroups[$last]=array_merge(array_splice($pageGroups[$prev],$cut),$pageGroups[$last]);
     while(trim(end($pages[$prev]))===''){array_pop($pages[$prev]);array_pop($pageGroups[$prev]);}
    }
   }
  }
  // Work backwards so moving a short finding never adds a page. A heading
  // stays with the values below it when the next page has enough free space.
  for($next=$last;$next>0;$next--){
   $prev=$next-1;
   $ids=$pageGroups[$prev];
   $first=$pageGroups[$next][0];
   if(($keep[$first]??0)>0||end($ids)===$first)continue;
   $cut=null;
   $context=0;
   foreach($ids as $i=>$id){
    if(($keep[$id]??0)>0&&($ids[$i-1]??null)!==$id){
     // Do not detach the first finding from its parent section title.
     if($context===0)$cut=$i>=max(1,intdiv($capacity,3))?$i:null;
    }
    if(trim($pages[$prev][$i])!=='')$context=max(0,$context-1);
    if(($ids[$i+1]??null)!==$id)$context=max($context,$keep[$id]??0);
   }
   if($cut===null||count($ids)-$cut+count($pages[$next])>$capacity)continue;
   $pages[$next]=array_merge(array_splice($pages[$prev],$cut),$pages[$next]);
   $pageGroups[$next]=array_merge(array_splice($pageGroups[$prev],$cut),$pageGroups[$next]);
   while(trim(end($pages[$prev]))===''){array_pop($pages[$prev]);array_pop($pageGroups[$prev]);}
  }
  return [$pages,$pageGroups];
 }
}
