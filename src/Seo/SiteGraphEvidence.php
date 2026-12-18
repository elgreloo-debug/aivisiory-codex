<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/TextOverlap.php';
require_once __DIR__.'/../ServiceWorkbench/Input.php';
require_once __DIR__.'/CanonicalFactorCatalog.php';
use AIVisiory\ServiceWorkbench\Input;
use AIVisiory\Crawl\UrlReference;

/** Bounded supplied inventory. No fetching, inferred coverage, semantic similarity or indexing claims. */
final class SiteGraphEvidence {
 public const VERSION='site-graph-20261105';
 public const FACTORS=['A18','A19','E06','E07','E10','A30','B20'];
 public const MAX_PAGES=5000;
 public const MAX_EDGES=50000;
 private static function keys(array $row,array $allowed):void {
  if(array_diff(array_keys($row),$allowed))throw new \InvalidArgumentException('UNKNOWN_GRAPH_FIELD');
 }
 public static function analyze(array $input):array {
  self::keys($input,['root','observed_at','inventory_complete','pages','edges']);
  $root=Input::url($input['root']??null);$origin=UrlReference::origin($root);
  $time=Input::stamp($input['observed_at']??null);$complete=$input['inventory_complete']??null;
  if(!is_bool($complete))throw new \InvalidArgumentException('INVALID_GRAPH_COMPLETENESS');
  $pages=Input::rows($input['pages']??null,self::MAX_PAGES,true);
  $edges=Input::rows($input['edges']??null,self::MAX_EDGES,true);
  $texts=[];$nodes=[];$incoming=[];$outgoing=[];$hashes=[];$missingHashes=0;
  foreach($pages as $page){
   self::keys($page,['url','content_sha256','content_text']);$url=Input::url($page['url']??null);
   if(UrlReference::origin($url)!==$origin)throw new \InvalidArgumentException('GRAPH_ORIGIN_MISMATCH');
   if(isset($nodes[$url]))throw new \InvalidArgumentException('DUPLICATE_GRAPH_PAGE');
   if(array_key_exists("content_text",$page))$texts[$url]=$page["content_text"];
   $nodes[$url]=true;$incoming[$url]=0;$outgoing[$url]=[];
   if(array_key_exists('content_sha256',$page)){
    $hash=$page['content_sha256'];if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \InvalidArgumentException('INVALID_GRAPH_HASH');
    $hashes[$hash][]=$url;
   }else $missingHashes++;
  }
  if($nodes&&!isset($nodes[$root]))throw new \InvalidArgumentException('GRAPH_ROOT_MISSING');
  $seen=[];$frontier=[];$duplicates=0;
  foreach($edges as $edge){
   self::keys($edge,['from','to']);$from=Input::url($edge['from']??null);$to=Input::url($edge['to']??null);
   if(!isset($nodes[$from]))throw new \InvalidArgumentException('GRAPH_SOURCE_MISSING');
   if(UrlReference::origin($to)!==$origin)throw new \InvalidArgumentException('GRAPH_ORIGIN_MISMATCH');
   $key=$from."\n".$to;if(isset($seen[$key])){$duplicates++;continue;}$seen[$key]=true;
   // Missing targets are a frontier, never a broken link or an inventoried node.
   if(!isset($nodes[$to])){$frontier[$to]=true;continue;}
   $outgoing[$from][]=$to;
   // A self-link does not establish an inbound discovery path.
   if($to!==$from)$incoming[$to]++;
  }
  $closed=$complete&&!$frontier&&count($nodes)>0;
  $depth=[];$queue=[];
  if($nodes){$depth[$root]=0;$queue[]=$root;}
  for($at=0;$at<count($queue);$at++)foreach($outgoing[$queue[$at]] as $next)if(!array_key_exists($next,$depth)){$depth[$next]=$depth[$queue[$at]]+1;$queue[]=$next;}
  $orphans=[];$unreachable=[];$distribution=[];
  foreach($nodes as $url=>$_){
   if($url!==$root&&$incoming[$url]===0)$orphans[]=$url;
   if(!isset($depth[$url]))$unreachable[]=$url;
   $distribution[$url]=['incoming_unique_pages'=>$incoming[$url],'outgoing_unique_targets'=>count($outgoing[$url]),'shortest_depth'=>$depth[$url]??null];
  }
  sort($orphans,SORT_STRING);sort($unreachable,SORT_STRING);ksort($depth,SORT_STRING);ksort($distribution,SORT_STRING);
  $groups=[];foreach($hashes as $hash=>$urls)if(count($urls)>1){sort($urls,SORT_STRING);$groups[$hash]=$urls;}ksort($groups,SORT_STRING);
  $inventoryUrls=array_keys($nodes);sort($inventoryUrls,SORT_STRING);
  $basis=['inventory_sha256'=>hash('sha256',json_encode($inventoryUrls,JSON_THROW_ON_ERROR)), 'root'=>$root,'observed_at'=>$time,'input_sha256'=>hash('sha256',json_encode($input,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION)),'inventory_declared_complete'=>$complete,'closed_inventory'=>$closed,'provided_pages'=>count($nodes),'unique_edges'=>count($seen),'duplicate_edges_ignored'=>$duplicates,'frontier_targets'=>count($frontier),'measurement_version'=>self::VERSION];
  $limit='Only supplied same-origin inventory and directed links. Completeness and capture authenticity are unverified. Depth is the shortest supplied link path; disconnected cycles are not zero-inlink orphans. Equal supplied hashes suggest byte-identical content only, not semantic duplicates or SEO harm. No network, indexing, rendered links or PageRank measured.';
  $items=[];$add=static function(string $id,string $status,array $evidence)use(&$items,$basis,$limit):void{$items[$id]=['factor_id'=>$id,'status'=>$status,'source'=>'USER_IMPORTED_DATA','evidence'=>$basis+$evidence,'limitation'=>$limit];};
  foreach(['A18','E07'] as $id)$add($id,!$nodes?'NOT_MEASURED':'OBSERVED',['shortest_depth_by_url'=>$depth,'unreachable_urls'=>$unreachable]);
  foreach(['A19','E06'] as $id)$add($id,!$closed?'NOT_MEASURED':($orphans?'NEEDS_REVIEW':'OBSERVED'),['zero_inlink_nonroot_urls'=>$closed?$orphans:null,'unreachable_urls'=>$unreachable]);
  $add('E10',!$nodes?'NOT_MEASURED':'OBSERVED',['link_distribution'=>$distribution]);
  $hashMeasured=count($nodes)>0&&$missingHashes===0;
  $overlap=TextOverlap::compare($texts);
  $hashEvidence=['hash_coverage_pages'=>count($nodes)-$missingHashes,'equal_hash_groups'=>$hashMeasured?$groups:null];
  $status=!$hashMeasured?'NOT_MEASURED':($groups?'NEEDS_REVIEW':'OBSERVED');
  $textStatus=($overlap['similar_pairs']??0)>0?'NEEDS_REVIEW':(($overlap['pairs_compared']??0)>0?'OBSERVED':'NOT_MEASURED');
  $combined=$status==='NEEDS_REVIEW'||$textStatus==='NEEDS_REVIEW'?'NEEDS_REVIEW':($status==='OBSERVED'?$status:$textStatus);
  $add('A30',$combined,$overlap+$hashEvidence);
  $add('B20',$status,$hashEvidence);
  $catalog=CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json');
  $report=CanonicalFactorCatalog::report($catalog,['factors'=>$items]);
  return ['observed_at'=>$time,'method'=>self::VERSION,'scope'=>'SUPPLIED_SITE_GRAPH','metrics'=>['provided_pages'=>count($nodes),'unique_edges'=>count($seen),'reachable_pages'=>count($depth),'unreachable_pages'=>count($unreachable),'zero_inlink_pages'=>$closed?count($orphans):null,'equal_hash_groups'=>$hashMeasured?count($groups):null],'site_graph_factor_observations'=>array_intersect_key($report['factors'],array_flip(self::FACTORS)),'inventory'=>$basis];
 }
}
