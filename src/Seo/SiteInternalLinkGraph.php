<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/ComparisonUrl.php';
require_once __DIR__.'/SiteGraphDiagnostics.php';
/** Graph of explicitly provided, authorized project pages; no crawling or invented link status. */
final class SiteInternalLinkGraph {
 public static function analyze(array $pages):array {
  if(!array_is_list($pages)||count($pages)<2||count($pages)>100)throw new \InvalidArgumentException('INVALID_GRAPH_PAGES');
  $index=[];
  foreach($pages as $page){
   if(!is_array($page)||!is_string($page['url']??null)||!is_array($page['links']??null)||!array_is_list($page['links'])||count($page['links'])>20000|| (array_key_exists('is_root',$page) && !is_bool($page['is_root'])))throw new \InvalidArgumentException('INVALID_GRAPH_PAGE');
   $url=self::normalize($page['url']);if(isset($index[$url]))throw new \InvalidArgumentException('DUPLICATE_GRAPH_PAGE');
   $index[$url]=['url'=>$page['url'],'links'=>$page['links']];
  }
  $incoming=array_fill_keys(array_keys($index),0);$outgoing=array_fill_keys(array_keys($index),0);$edges=[];$adj=array_fill_keys(array_keys($index),[]);$unselectedInternal=[];$externalTargets=[];
  foreach($index as $from=>$page){
   $unique=[];
   foreach($page['links'] as $link){
    if(!is_string($link)||strlen($link)>2048)throw new \InvalidArgumentException('INVALID_GRAPH_LINK');
    try{$to=self::normalize($link);}catch(\InvalidArgumentException){continue;}
    if(!isset($index[$to])){
     // These are out-of-sample targets, not broken links. Classify by exact URL origin.
     $fromParts=parse_url($from);$toParts=parse_url($to);
     $fromOrigin=strtolower($fromParts['scheme'].'://'.$fromParts['host']).':'.($fromParts['port']??($fromParts['scheme']==='https'?443:80));
     $toOrigin=strtolower($toParts['scheme'].'://'.$toParts['host']).':'.($toParts['port']??($toParts['scheme']==='https'?443:80));
     if($fromOrigin===$toOrigin)$unselectedInternal[$from][$to]=true;
     else $externalTargets[$from][$to]=true;
     continue;
    }
    if(isset($unique[$to]))continue;
    $unique[$to]=true;$adj[$from][]=$to;$incoming[$to]++;$outgoing[$from]++;$edges[]=['from'=>$page['url'],'to'=>$index[$to]['url']];
   }
  }
  $orphans=[];$deadEnds=[];
  foreach($index as $key=>$page){if($incoming[$key]===0)$orphans[]=$page['url'];if($outgoing[$key]===0)$deadEnds[]=$page['url'];}
  // Weak components describe connectivity within this supplied sample only.
  $undirected=array_fill_keys(array_keys($index),[]);
  foreach($adj as $from=>$targets)foreach($targets as $to){$undirected[$from][$to]=true;$undirected[$to][$from]=true;}
  $components=[];$visited=[];
  foreach(array_keys($index) as $start){
   if(isset($visited[$start]))continue;
   $queue=[$start];$visited[$start]=true;$members=[];
   for($i=0;$i<count($queue);$i++){$node=$queue[$i];$members[]=$index[$node]['url'];foreach($undirected[$node] as $neighbor=>$_)if(!isset($visited[$neighbor])){$visited[$neighbor]=true;$queue[]=$neighbor;}}
   sort($members,SORT_STRING);$components[]=$members;
  }
  usort($components,static fn($a,$b)=>count($b)<=>count($a) ?: strcmp($a[0],$b[0]));
  // No homepage is inferred. Depth exists only when the caller supplies an explicit root.
  $depth=[];$parent=[];$roots=[];
  foreach($pages as $page)if(($page['is_root']??false)===true)$roots[]=self::normalize($page['url']);
  if(count($roots)>1)throw new \InvalidArgumentException('MULTIPLE_GRAPH_ROOTS');
  if($roots){$queue=[$roots[0]];$depth[$roots[0]]=0;for($i=0;$i<count($queue);$i++)foreach($adj[$queue[$i]] as $next)if(!isset($depth[$next])){$depth[$next]=$depth[$queue[$i]]+1;$parent[$next]=$queue[$i];$queue[]=$next;}}
  $unreachable=[];if($roots)foreach($index as $key=>$page)if(!isset($depth[$key]))$unreachable[]=$page['url'];
  // Explicit evidence paths make a depth finding reproducible, rather than an unexplained score.
  $paths=[];
  if($roots)foreach($depth as $node=>$distance){
   $route=[$node];$cursor=$node;
   while(isset($parent[$cursor])){$cursor=$parent[$cursor];array_unshift($route,$cursor);}
   $paths[$node]=$route;
  }
  $directed=SiteGraphDiagnostics::analyze($adj);
  return ['service'=>'internal_linking' ,'source'=>'USER_SUPPLIED_PROJECT_PAGE_LINKS','status'=>'LOCAL_GRAPH_REVIEW','billable'=>false,'result'=>['page_count'=>count($index),'edge_count'=>count($edges),'unselected_same_origin_targets'=>array_map(static fn(array $targets):array=>array_keys($targets),$unselectedInternal),'external_targets'=>array_map(static fn(array $targets):array=>array_keys($targets),$externalTargets),'edges'=>$edges,'incoming_links'=>$incoming,'outgoing_links'=>$outgoing,'zero_incoming_pages'=>$orphans,'zero_outgoing_pages'=>$deadEnds,'connected_components'=>$components,'component_count'=>count($components),'directed_graph_diagnostics'=>$directed,'root_url'=>$roots?$index[$roots[0]]['url']:null,'depth_from_root'=>$depth,'shortest_paths_from_root'=>$paths,'unreachable_from_root'=>$unreachable],'limitations'=>['Only supplied pages and absolute URLs were compared; zero incoming does not prove a site-wide orphan.','No crawl, HTTP status, indexation or Google ranking was verified.','Depth is measured only from an explicitly marked root; components reflect only the supplied sample.','Directed cycles are navigation structure observations, not SEO penalties.','Unselected same-origin targets are not proven broken links; external targets are not verified.']];
 }
 private static function normalize(string $url):string {try{return ComparisonUrl::key($url);}catch(\InvalidArgumentException){throw new \InvalidArgumentException('INVALID_GRAPH_URL');}}
}
