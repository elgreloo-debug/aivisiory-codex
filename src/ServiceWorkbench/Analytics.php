<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/AttributedCount.php';
require_once __DIR__.'/Input.php';
require_once __DIR__.'/SearchScope.php';
/** Deterministic calculations on explicitly imported data. No live observations or causal claims. */
final class Analytics {
 public const ATTRIBUTION_VERSION='revenue-attribution-20261109-signed';
 private static function sum(int $a,int $b):int {if($a<0||$b<0||$a>9007199254740991-$b)throw new \InvalidArgumentException('METRIC_TOTAL_TOO_LARGE');return $a+$b;}
 /** GA4 Pages and screens totals are not session or URL measurements. */
 public static function titleTotals(string $service,array $data,?string $selected):array {
  if($service!=='ga4'||$selected!==null||($data['ga4_export']??null)!=='title_totals'
    ||array_diff(array_keys($data),['ga4_export','start','end','views','event_count','key_events','title_count']))
   throw new \InvalidArgumentException('INVALID_EXPORT_SCOPE');
  $metrics=[
   'views'=>Input::integer($data['views']??null,0,1000000000000000),
   'event_count'=>Input::integer($data['event_count']??null,0,1000000000000000),
   'key_events'=>Input::number($data['key_events']??null,1000000000000000),
   'title_count'=>Input::integer($data['title_count']??null,1,10000)
  ];
  return ['period'=>Input::period($data),'metrics'=>$metrics,'method'=>'PROJECT_TITLE_TOTALS'];
 }
 /** Each anonymous group represents one label from one tab. Its totals describe only that tab. */
 private static function projectionTotals(mixed $input):array {
  if(!is_array($input)||!$input||array_diff(array_keys($input),['page','device','country']))
   throw new \InvalidArgumentException('INVALID_EXPORT_SCOPE');
  $totals=[];
  foreach($input as $dimension=>$groups){
   $clicks=$impressions=$withoutClicks=$peakImpressions=0;
   $weighted=0.0;
   foreach(Input::rows($groups,1000) as $row){
    if(array_diff(array_keys($row),['clicks','impressions','position']))
     throw new \InvalidArgumentException('INVALID_EXPORT_ROW');
    $c=Input::integer($row['clicks']??null);
    $i=Input::integer($row['impressions']??null,1);
    $p=Input::number($row['position']??null,1000);
    if($c>$i||$p<1)throw new \InvalidArgumentException('INCONSISTENT_GSC');
    if(!$c)$withoutClicks++;
    $peakImpressions=max($peakImpressions,$i);
    $clicks=self::sum($clicks,$c);
    $impressions=self::sum($impressions,$i);
    $weighted+=$p*$i;
    if(!is_finite($weighted)||$weighted>9007199254740991)throw new \InvalidArgumentException('METRIC_TOTAL_TOO_LARGE');
   }
   $totals[$dimension]=['rows'=>count($groups),'clicks'=>$clicks,'impressions'=>$impressions,
    'ctr'=>$clicks/$impressions,'position'=>$weighted/$impressions,
    'groups_without_clicks'=>$withoutClicks,'maximum_group_impressions'=>$peakImpressions];
  }
  return $totals;
 }
 /** Search Console spreadsheet tabs are independent projections. Never join queries to dates. */
 public static function searchExport(string $service,array $data,?string $selected):array {
  $dimension=match($service){
   'gsc'=>'date','gsc_queries'=>'query',default=>throw new \InvalidArgumentException('INVALID_EXPORT_SERVICE')
  };
  $project=($data['gsc_export']??null)==='project_'.$dimension;
  $extra=[];
  if($project){
   $allowed=['start','end','rows','gsc_export'];
   if($dimension==='date'&&array_key_exists('projections',$data)){
    $allowed[]='projections';
    $extra['projections']=self::projectionTotals($data['projections']);
   }
   if($selected!==null||array_diff(array_keys($data),$allowed))
    throw new \InvalidArgumentException('INVALID_EXPORT_SCOPE');
  }elseif(!$selected||($data['gsc_export']??null)!==$dimension||($data['factor_context']??null)!==[]||
    array_diff(array_keys($data),['start','end','rows','gsc_export','factor_context']))
   throw new \InvalidArgumentException('INVALID_EXPORT_SCOPE');
  $period=Input::period($data);
  $url=$project?null:Input::url($selected);
  $columns=[$dimension,'clicks','impressions','position'];
  if(!$project)$columns[]='url';
  $rows=[];$keys=[];$clicks=$impressions=0;$weighted=0.0;
  foreach(Input::rows($data['rows']??null,1000) as $row){
   if(!is_array($row)||array_diff(array_keys($row),$columns)||
      (!$project&&Input::url($row['url']??null)!==$url))throw new \InvalidArgumentException('INVALID_EXPORT_ROW');
   if($dimension==='date'){
    $value=Input::date($row['date']??null);
    if($value<$period['start']||$value>$period['end'])throw new \InvalidArgumentException('ROW_OUTSIDE_PERIOD');
   }else $value=Input::text($row['query']??null);
   $key=Input::key($value);
   if(isset($keys[$key]))throw new \InvalidArgumentException('DUPLICATE_GSC_ROW');
   $keys[$key]=true;
   $c=Input::integer($row['clicks']??null);
   $i=Input::integer($row['impressions']??null);
   $position=$row['position']??null;
   if($c>$i||($i?Input::number($position,1000)<1:$position!==null))
    throw new \InvalidArgumentException('INCONSISTENT_GSC');
   $clicks=self::sum($clicks,$c);$impressions=self::sum($impressions,$i);
   $weighted+=($position??0)*$i;
   if(!is_finite($weighted)||$weighted>9007199254740991)throw new \InvalidArgumentException('METRIC_TOTAL_TOO_LARGE');
   $rows[]=($project?[]:['url'=>$url])+[$dimension=>$value,'clicks'=>$c,'impressions'=>$i,'position'=>$position];
  }
  $metrics=['clicks'=>$clicks,'impressions'=>$impressions,'ctr'=>$impressions?$clicks/$impressions:null,
    'position'=>$impressions?$weighted/$impressions:null];
  return $extra+['period'=>$period,'rows'=>$rows,'metrics'=>$metrics,'dimension'=>$dimension,
   'method'=>$project?($dimension==='date'?'PROJECT_DAILY_TOTALS':'PROJECT_DISCLOSED_QUERIES'):
      ($dimension==='date'?'DAILY_PAGE_TOTALS_WEIGHTED_ROUNDED_POSITIONS':'DISCLOSED_QUERY_TOTALS_ONLY')];
 }
 /** GSC country and device labels are case-insensitive. URLs remain case-sensitive. */
 public static function searchDimension(mixed $value):string {
  return Input::key(Input::text($value??'all',20));
 }
 public static function gsc(array $d):array {
  $scope=new SearchScope();
  $period=Input::period($d);$rows=Input::rows($d['rows']??null,1000,true);$seen=[];$out=[];$clicks=0;$impressions=0;$weighted=0;
  foreach($rows as $r){$date=Input::date($r['date']??null);if($date<$period['start']||$date>$period['end'])throw new \InvalidArgumentException('ROW_OUTSIDE_PERIOD');$query=Input::text($r['query']??null);$url=Input::url($r['url']??null);$device=self::searchDimension($r['device']??null);$country=self::searchDimension($r['country']??null);$c=Input::integer($r['clicks']??null);$i=Input::integer($r['impressions']??null);if($c>$i)throw new \InvalidArgumentException('INCONSISTENT_GSC');$p=$r['position']??null;if($i>0){$p=Input::number($p,1000);if($p<1)throw new \InvalidArgumentException('INVALID_POSITION');}elseif($p!==null)throw new \InvalidArgumentException('POSITION_WITHOUT_IMPRESSIONS');
   $scope->add($date,$query,$url,$device,$country);
   $key=json_encode([$date,Input::key($query),$url,$device,$country]);if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_GSC_ROW');$seen[$key]=true;$out[]=['date'=>$date,'query'=>$query,'url'=>$url,'device'=>$device,'country'=>$country,'clicks'=>$c,'impressions'=>$i,'position'=>$p];$clicks=self::sum($clicks,$c);$impressions=self::sum($impressions,$i);$weighted+=($p??0)*$i;if(!is_finite($weighted)||$weighted>9007199254740991)throw new \InvalidArgumentException('METRIC_TOTAL_TOO_LARGE');
  }
  return ['period'=>$period,'rows'=>$out,'metrics'=>['clicks'=>$clicks,'impressions'=>$impressions,'ctr'=>$impressions?$clicks/$impressions:null,'position'=>$impressions?$weighted/$impressions:null],'method'=>'SUM_CLICKS_IMPRESSIONS_WEIGHT_POSITION; supplied query/page/date/device/country granularity only'];
 }
 /** Detect overlapping imported GSC query contexts without claiming SEO harm.
  * Aggregate by query across dates only as a second, explicitly descriptive view. */
 public static function cannibalization(array $d):array {
  $g=self::gsc($d);$contexts=[];$queryPages=[];
  foreach($g['rows'] as $r){
   if($r['impressions']===0)continue;
   $queryKey=Input::key($r['query']);
   $contextKey=json_encode([$queryKey,$r['date'],$r['device'],$r['country']]);
   $contexts[$contextKey][]=$r;
   $queryPages[$queryKey]['query']??=$r['query'];
   $url=$r['url'];
   $queryPages[$queryKey]['pages'][$url]??=['url'=>$url,'clicks'=>0,'impressions'=>0,'weighted_position_sum'=>0,'observed_days'=>[]];
   $p=&$queryPages[$queryKey]['pages'][$url];
   $p['clicks']+=$r['clicks'];$p['impressions']+=$r['impressions'];
   $p['weighted_position_sum']+=$r['position']*$r['impressions'];
   $p['observed_days'][$r['date']]=true;unset($p);
  }
  $overlaps=[];$overlapQueries=[];
  foreach($contexts as $rows){
   if(count(array_unique(array_column($rows,'url')))<2)continue;
   $overlaps[]=['query'=>$rows[0]['query'],'date'=>$rows[0]['date'],'device'=>$rows[0]['device'],'country'=>$rows[0]['country'],'pages'=>$rows];
   $overlapQueries[Input::key($rows[0]['query'])]=true;
  }
  $summaries=[];
  foreach($queryPages as $key=>$group){
   if(count($group['pages'])<2)continue;
   $pages=[];$total=0;
   foreach($group['pages'] as $page){
    $total+=$page['impressions'];
    $pages[]=['url'=>$page['url'],'clicks'=>$page['clicks'],'impressions'=>$page['impressions'],
     'weighted_average_position'=>$page['weighted_position_sum']/$page['impressions'],
     'observed_days'=>count($page['observed_days'])];
   }
   usort($pages,static fn(array $a,array $b):int=>($b['impressions']<=>$a['impressions'])?:strcmp($a['url'],$b['url']));
   foreach($pages as &$page)$page['impression_share_percent']=round($page['impressions']*100/$total,2);
   unset($page);
   $summaries[]=['query'=>$group['query'],'pages'=>$pages,'total_page_impressions'=>$total,
    'same_context_overlap'=>isset($overlapQueries[$key])];
  }
  usort($summaries,static fn(array $a,array $b):int=>($b['total_page_impressions']<=>$a['total_page_impressions'])?:strcmp($a['query'],$b['query']));
  if(!$contexts){
   return ['period'=>$g['period'],'status'=>'NEEDS_DATA','overlaps'=>[],'query_page_summaries'=>[],
    'metrics'=>['overlap_contexts'=>null,'queries_with_multiple_pages'=>null,'queries_with_same_context_overlap'=>null],
    'reason'=>'No query and page observations with positive impressions were provided.'];
  }
  return ['period'=>$g['period'],'overlaps'=>$overlaps,'query_page_summaries'=>$summaries,
   'metrics'=>['overlap_contexts'=>count($overlaps),'queries_with_multiple_pages'=>count($summaries),
    'queries_with_same_context_overlap'=>count($overlapQueries)],
   'method'=>'Same query/date/device/country overlap plus descriptive cross-date URL aggregates from imported GSC rows; page impressions may represent multiple URLs per search; no ranking harm or canonical target inferred'];
 }
 public static function ga4(array $d):array {$period=Input::period($d);$currency=Input::text($d['currency']??null,3);if(!preg_match('/^[A-Z]{3}$/D',$currency))throw new \InvalidArgumentException('INVALID_CURRENCY');$seen=[];$out=[];$sessions=0;$converted=0;$conversionCoverage=true;$conversions=0;$revenue=0;
  foreach(Input::rows($d['rows']??null,1000,true) as $r){$date=Input::date($r['date']??null);if($date<$period['start']||$date>$period['end'])throw new \InvalidArgumentException('ROW_OUTSIDE_PERIOD');$url=Input::url($r['url']??null);$channel=Input::text($r['channel']??null,80);$s=Input::integer($r['sessions']??null);$cs=array_key_exists('converted_sessions',$r)&&$r['converted_sessions']!==null?Input::integer($r['converted_sessions']):null;$cv=AttributedCount::normalize($r['conversions']??null);$rv=Input::integer($r['revenue_cents']??null,-1000000000000);if(($cs!==null&&$cs>$s)||(array_key_exists('currency',$r)&&$r['currency']!==$currency))throw new \InvalidArgumentException('INCONSISTENT_GA4');$key=json_encode([$date,$url,$channel]);if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_GA4_ROW');$seen[$key]=true;$out[]=['date'=>$date,'url'=>$url,'channel'=>$channel,'sessions'=>$s,'converted_sessions'=>$cs,'conversions'=>$cv,'revenue_cents'=>$rv];$sessions+=$s;if($cs===null)$conversionCoverage=false;else $converted+=$cs;$conversions=AttributedCount::add($conversions,$cv);$revenue+=$rv;}
  return ['period'=>$period,'currency'=>$currency,'rows'=>$out,'metrics'=>['sessions'=>$sessions,'converted_sessions'=>$conversionCoverage?$converted:null,'conversions'=>$conversions,'conversion_rate'=>$conversionCoverage&&$sessions?$converted/$sessions:null,'revenue_cents'=>$revenue],'method'=>'Session conversion uses explicitly supplied converted_sessions; when unavailable it remains null and is not inferred from event conversions. Single currency, no exchange or cross-source attribution. Supplied conversion events may have up to six decimals; signed revenue retains currency minor units'];
 }
 public static function attribution(array $d):array {$period=Input::period($d);$model=$d['model']??'last_touch';if(!in_array($model,['first_touch','last_touch','linear'],true))throw new \InvalidArgumentException('INVALID_ATTRIBUTION_MODEL');$currency=Input::text($d['currency']??null,3);if(!preg_match('/^[A-Z]{3}$/D',$currency))throw new \InvalidArgumentException('INVALID_CURRENCY');$orders=[];$alloc=[];$total=0;
  foreach(Input::rows($d['orders']??null,500,true) as $o){$id=Input::text($o['id']??null,100);if(isset($orders[$id]))throw new \InvalidArgumentException('DUPLICATE_ORDER');$orders[$id]=true;$when=Input::stamp($o['occurred_at']??null);if(substr($when,0,10)<$period['start']||substr($when,0,10)>$period['end'])throw new \InvalidArgumentException('ORDER_OUTSIDE_PERIOD');$cents=Input::integer($o['revenue_cents']??null,-1000000000000);if(array_key_exists('currency',$o)&&$o['currency']!==$currency)throw new \InvalidArgumentException('MIXED_CURRENCY');$touches=[];$seen=[];
   foreach(Input::rows($o['touchpoints']??null,50) as $t){$key=Input::text($t['id']??null,100);if(isset($seen[$key]))throw new \InvalidArgumentException('DUPLICATE_TOUCH');$seen[$key]=true;$at=Input::stamp($t['occurred_at']??null);if($at>$when)throw new \InvalidArgumentException('TOUCH_AFTER_ORDER');$touches[]=['id'=>$key,'occurred_at'=>$at,'url'=>Input::url($t['url']??null),'channel'=>Input::text($t['channel']??null,80)];}
   usort($touches,static fn($a,$b)=>strcmp($a['occurred_at'],$b['occurred_at'])?:strcmp($a['id'],$b['id']));$selected=$model==='first_touch'?[$touches[0]]:($model==='last_touch'?[$touches[array_key_last($touches)]]:$touches);$base=intdiv($cents,count($selected));$remainder=$cents%count($selected);foreach($selected as $i=>$t){$credit=$base+($i<abs($remainder)?($remainder<0?-1:1):0);$key=json_encode([$t['url'],$t['channel']]);$alloc[$key]??=['url'=>$t['url'],'channel'=>$t['channel'],'revenue_cents'=>0];$alloc[$key]['revenue_cents']+=$credit;}$total+=$cents;
  }
  if(array_sum(array_column($alloc,'revenue_cents'))!==$total)throw new \LogicException('ATTRIBUTION_CONSERVATION');return ['period'=>$period,'currency'=>$currency,'model'=>$model,'allocations'=>array_values($alloc),'metrics'=>['orders'=>count($orders),'revenue_cents'=>$total],'method'=>'Descriptive allocation of supplied touchpoints, not incremental/causal revenue; signed minor units, including supplied adjustments; linear remainder assigned symmetrically by timestamp/id order'];
 }
 public static function keywords(array $d):array {
  $period=Input::period($d);
  return ['period'=>$period]+self::clusterKeywords(Input::rows($d['rows']??null,300,true))+['method'=>'Deterministic lexical Jaccard>=0.5 connected components; transitive lexical candidates, not verified semantic intent; imported volume/difficulty/intent only'];
 }
 public static function clusterKeywords(array $rows):array {
  $map=[];$tokens=[];
  foreach($rows as $r){
   $q=Input::text($r['keyword']??null);$key=Input::key($q);
   if(isset($map[$key]))throw new \InvalidArgumentException('DUPLICATE_KEYWORD');
   $volume=array_key_exists('volume',$r)&&$r['volume']!==null?Input::integer($r['volume']):null;
   $difficulty=array_key_exists('difficulty',$r)&&$r['difficulty']!==null?Input::number($r['difficulty'],100):null;
   $intent=$r['intent']??'unknown';if(!in_array($intent,['unknown','informational','commercial','transactional','navigational','local'],true))throw new \InvalidArgumentException('INVALID_INTENT');
   $tokens[$key]=array_values(array_unique(preg_split('/[^\p{L}\p{N}]+/u',$key,-1,PREG_SPLIT_NO_EMPTY)));
   $map[$key]=['keyword'=>$q,'volume'=>$volume,'difficulty'=>$difficulty,'intent'=>$intent,'cluster'=>null,'target_url'=>isset($r['target_url'])?Input::url($r['target_url']):null];
  }
  // Stable connected components of lexical similarity. These are lexical candidates,
  // not proof of shared search intent or semantic equivalence.
  ksort($map,SORT_STRING);$keys=array_keys($map);$n=count($keys);$parent=range(0,max(0,$n-1));
  $root=static function(int $i)use(&$parent):int{while($parent[$i]!==$i){$parent[$i]=$parent[$parent[$i]];$i=$parent[$i];}return $i;};
  for($i=0;$i<$n;$i++)for($j=$i+1;$j<$n;$j++){
   $a=$tokens[$keys[$i]];$b=$tokens[$keys[$j]];$union=array_unique(array_merge($a,$b));
   if($union&&count(array_intersect($a,$b))/count($union)>=0.5){$ri=$root($i);$rj=$root($j);if($ri!==$rj)$parent[$rj]=$ri;}
  }
  $groups=[];$clusterIds=[];
  foreach($keys as $i=>$key){$r=$root($i);if(!isset($clusterIds[$r])){$clusterIds[$r]=count($groups);$groups[]=['id'=>$clusterIds[$r],'tokens'=>[],'keywords'=>[]];}
   $id=$clusterIds[$r];$map[$key]['cluster']=$id;$groups[$id]['keywords'][]=$map[$key]['keyword'];$groups[$id]['tokens']=array_values(array_unique(array_merge($groups[$id]['tokens'],$tokens[$key])));
  }
  return ['keywords'=>array_values($map),'clusters'=>$groups,'metrics'=>['keywords'=>count($map),'clusters'=>count($groups)]];
 }
}
