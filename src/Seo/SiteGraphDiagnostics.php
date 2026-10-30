<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Directed graph diagnostics for an explicitly supplied sample, without crawling. */
final class SiteGraphDiagnostics {
 public static function analyze(array $adj):array {
  $nodes=array_keys($adj);$known=array_fill_keys($nodes,true);
  foreach($adj as $from=>$targets){if(!is_array($targets))throw new \InvalidArgumentException('INVALID_ADJACENCY');foreach($targets as $to)if(!is_string($to)||!isset($known[$to]))throw new \InvalidArgumentException('INVALID_GRAPH_EDGE');}
  $reverse=array_fill_keys($nodes,[]);
  foreach($adj as $from=>$targets)foreach(array_unique($targets) as $to)$reverse[$to][]=$from;
  $visited=[];$order=[];
  foreach($nodes as $start){if(isset($visited[$start]))continue;$visited[$start]=true;$stack=[[$start,0]];
   while($stack){$last=count($stack)-1;[$node,$pos]=$stack[$last];$neighbors=$adj[$node];if($pos<count($neighbors)){$next=$neighbors[$pos];$stack[$last][1]++;if(!isset($visited[$next])){$visited[$next]=true;$stack[]=[$next,0];}}else{$order[]=$node;array_pop($stack);}}
  }
  $visited=[];$components=[];
  foreach(array_reverse($order) as $start){if(isset($visited[$start]))continue;$visited[$start]=true;$stack=[$start];$group=[];
   while($stack){$node=array_pop($stack);$group[]=$node;foreach($reverse[$node] as $next)if(!isset($visited[$next])){$visited[$next]=true;$stack[]=$next;}}
   sort($group,SORT_STRING);$components[]=$group;
  }
  usort($components,static fn(array $a,array $b)=>count($b)<=>count($a) ?: strcmp($a[0],$b[0]));
  $cycles=[];foreach($components as $group)if(count($group)>1||in_array($group[0],$adj[$group[0]],true))$cycles[]=$group;
  return ['strongly_connected_components'=>$components,'strong_component_count'=>count($components),'cyclic_groups'=>$cycles,'cyclic_group_count'=>count($cycles)];
 }
}
