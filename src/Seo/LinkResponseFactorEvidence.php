<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../ServiceWorkbench/LinkResponses.php';
require_once __DIR__.'/CanonicalFactorCatalog.php';
use AIVisiory\ServiceWorkbench\LinkResponses;

/** Matched supplied HTTP captures, never a live or site-wide link-health verdict. */
final class LinkResponseFactorEvidence {
 public const VERSION='link-response-factors-20261109';
 public static function build(string $html,string $url,mixed $responses):array {
  $analysis=LinkResponses::analyze($html,$url,$responses);$factors=[];
  foreach(['A21'=>false,'E08'=>true] as $id=>$internalOnly){
   $rows=array_values(array_filter($analysis['observations'],static fn($row)=>!$internalOnly||$row['internal']));
   $missing=count(array_filter($rows,static fn($row)=>$row['classification']==='NOT_FOUND'));
   $available=count(array_filter($rows,static fn($row)=>$row['classification']==='AVAILABLE'));
   $status=$missing>0?'NEEDS_REVIEW':($available>0?'OBSERVED':'NOT_MEASURED');
   $times=array_column($rows,"observed_at");sort($times,SORT_STRING);
   $period=$times?["kind"=>"SUPPLIED_OBSERVATION_RANGE","start"=>$times[0],"end"=>$times[array_key_last($times)]]:null;
   $digest=hash("sha256",json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
   $evidence=['measurement_version'=>self::VERSION,'scope'=>$internalOnly?'SUPPLIED_SAME_ORIGIN_TARGETS':'SUPPLIED_ALL_LINKED_TARGETS','html_sha256'=>$analysis['html_sha256'],'page_url'=>$analysis['page_url'],'capture_period'=>$period,'observations_sha256'=>$digest,'linked_targets'=>$internalOnly?$analysis['internal_linked_targets']:$analysis['linked_targets'],'provided_responses'=>count($rows),'not_found_observations'=>$missing,'available_observations'=>$available,'unresolved_observations'=>count($rows)-$missing-$available,'targets_without_response'=>$internalOnly?$analysis['internal_unmeasured_links']:$analysis['unmeasured_links'],'observations'=>$rows,'independently_verified'=>false,'sitewide_conclusion'=>false];
   $factors[$id]=['factor_id'=>$id,'status'=>$status,'source'=>'USER_IMPORTED_DATA','evidence'=>$evidence,'limitation'=>'Only HTTP observations supplied for linked targets in this HTML snapshot.404/410 mean absent in that capture,2xx means supplied available response only. Restrictions,redirects,server errors andmissing captures remain unknown. E08 includes same-origin targets only. No live,soft404,content,authenticity,freshness orsite-wide verification.'];
  }
  static $registry=null;$registry??=CanonicalFactorCatalog::load(dirname(__DIR__,2).'/config/factors.json');
  $report=CanonicalFactorCatalog::report($registry,['factors'=>$factors]);
  return ['analysis'=>$analysis,'factors'=>array_intersect_key($report['factors'],array_flip(['A21','E08'])),'measurement_version'=>self::VERSION];
 }
}
