<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/PageElements.php';

final class GapReview {
 public static function checks(string $service,array $detail,string $url,string $lang):array{
  $pages=$detail['pages'];
  $own=$pages[$url];
  unset($pages[$url]);
  $complete=$own&&!in_array([],$pages,true);
  $shared=$universal=0;
  $affected=[];
  foreach($detail['gap_evidence'] as $gap){
   if($gap['competitor_pages']>1)$shared++;
   if($gap['competitor_pages']===count($pages))$universal++;
   foreach($gap['evidence_urls'] as $u)$affected[$u]=true;
  }
  $count=count($detail['gaps']);
  $texts=PageElements::texts($lang);
  $common=['measurement_version'=>PageElements::VERSION,
   'comparison_sha256'=>hash('sha256',json_encode([$url,$detail['period'],$detail['pages']],JSON_THROW_ON_ERROR)),
   'own_phrases'=>count($own),'rival_pages'=>count($pages),'gap_phrases'=>$count];
  $facts=$service==='content_gaps'?[
   'B27'=>['matched_phrases'=>count(array_intersect($own,array_merge(...array_values($pages))))],
   'J07'=>['pages_with_gaps'=>count($affected),'shared_gaps'=>$shared],
  ]:['J08'=>['shared_gaps'=>$shared,'universal_gaps'=>$universal]];
  $checks=[];
  foreach($facts as $id=>$extra){
   $checks[]=['code'=>$id,'factors'=>[$id],'severity'=>'low','source'=>'USER_IMPORTED_DATA',
    'status'=>!$complete?'NOT_MEASURED':($count?'NEEDS_REVIEW':'OBSERVED'),
    'evidence'=>$common+$extra,'recommendation'=>$texts[$id],'verification_method'=>$texts[$id],
    'limitation'=>$texts['limit_'.$id]];
  }
  return $checks;
 }
}
