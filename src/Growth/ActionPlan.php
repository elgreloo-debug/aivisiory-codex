<?php
declare(strict_types=1);
namespace AIVisiory\Growth;
/** A deterministic, non-billable plan derived only from observed GSC evidence. */
final class ActionPlan {
 public static function build(array $opportunities,int $limit=20):array {
  if($limit<1||$limit>100)throw new \InvalidArgumentException('INVALID_LIMIT');
  $out=[];$seen=[];
  foreach($opportunities as $item){
   if(!is_array($item)||!in_array($item['type']??null,['CTR_REVIEW','NEAR_PAGE_ONE'],true))continue;
   $url=$item['url']??null;$e=$item['evidence']??null;
   if(!is_string($url)||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)||!is_array($e)||($e['source']??null)!=='GSC')continue;
   if(!isset($e['impressions'],$e['clicks'],$e['average_position'])||!is_numeric($e['impressions'])||!is_numeric($e['clicks'])||!is_numeric($e['average_position']))continue;
   $key=hash('sha256',$item['type'].'|'.$url);if(isset($seen[$key]))continue;$seen[$key]=true;
   $ctr=$item['type']==='CTR_REVIEW';
   $out[]=['id'=>substr($key,0,20),'url'=>$url,'kind'=>$item['type'],'priority'=>max(0,(int)($item['priority']??0)),
    'title'=>$ctr?'Review organic search snippet':'Improve relevance for near-page-one queries',
    'steps'=>$ctr?['Review the queries and search intent in GSC','Inspect the page title and meta description against the actual content','Make justified edits and record the date','Compare GSC clicks, CTR and position after sufficient data accrues']:['Inspect actual queries and competing search results','Identify missing useful content and relevant internal links','Implement justified on-page improvements and record the date','Compare GSC impressions, clicks and position after sufficient data accrues'],
    'verification'=>['source'=>'GSC','baseline'=>$e,'status'=>'NOT_VERIFIED','after'=>null],
    'status'=>'SUGGESTED','effort'=>'UNKNOWN','estimated_traffic_gain'=>null,'estimated_revenue_gain'=>null];
   if(count($out)>=$limit)break;
  }
  return $out;
 }
}
