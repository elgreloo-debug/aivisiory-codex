<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/ReportComparison.php';
require_once __DIR__.'/Analytics.php';

/** Read-only comparison of complete, bounded saved datasets. Missing rows never mean zero. */
final class DatasetComparison {
 public const VERSION='dataset-comparison-20261110-context';
 public const PAGE_SIZE=25;
 public const DIMENSIONS=['gsc'=>['query','url','device','country'],'gsc_queries'=>['query','url','device','country'],'ga4'=>['url','channel']];
 public static function compare(array $before,array $after,array $dimensions,array $filters=[],int $page=1):array {
  $service=$after['service']??'';$allowed=self::DIMENSIONS[$service]??[];
  if(!$allowed)throw new \InvalidArgumentException('UNSUPPORTED_COMPARISON_SERVICE');
  if(!array_is_list($dimensions)||!$dimensions||count($dimensions)>4||count(array_unique($dimensions,SORT_REGULAR))!==count($dimensions))throw new \InvalidArgumentException('INVALID_COMPARISON_DIMENSIONS');
  foreach($dimensions as $key)if(!is_string($key)||!in_array($key,$allowed,true))throw new \InvalidArgumentException('INVALID_COMPARISON_DIMENSIONS');
  if($page<1||$page>100000||count($filters)>count($allowed))throw new \InvalidArgumentException('INVALID_COMPARISON_FILTERS');
  foreach($filters as $key=>$value)if(!in_array($key,$allowed,true)||!is_string($value)||$value===''||strlen($value)>2048||!mb_check_encoding($value,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$value))throw new \InvalidArgumentException('INVALID_COMPARISON_FILTERS');
  ksort($filters,SORT_STRING);
  $result=['version'=>self::VERSION,'status'=>'INCOMPARABLE','reason'=>null,'dimensions'=>$dimensions,'filters'=>$filters,'page'=>$page,'page_size'=>self::PAGE_SIZE,'total_groups'=>0,'total_pages'=>0,'groups'=>[],
   'baseline'=>self::metadata($before),'current'=>self::metadata($after),'aggregate_comparison'=>ReportComparison::compare($before,$after)];
  $aggregate=$result['aggregate_comparison'];
  $blocked=$aggregate['status']==='INCOMPARABLE';
  foreach($aggregate['not_measured'] as $missing){$key=$missing['metric'];$left=$before['metric_provenance'][$key]??[];$right=$after['metric_provenance'][$key]??[];
   $unknown=($before['metrics'][$key]??null)===null||($after['metrics'][$key]??null)===null;
   if(!($unknown&&in_array($missing['reason'],['NOT_MEASURED','SOURCE_UNIT_OR_MEASUREMENT_MISMATCH'],true)&&($left['unit']??null)===($right['unit']??null)&&($left['source']??null)===($right['source']??null)))$blocked=true;
  }
  if($blocked){$result['reason']='REPORT_CONTEXT_NOT_COMPARABLE';return $result;}
  if(($before['detail']['method']??null)!==($after['detail']['method']??null)||!is_string($before['detail']['method']??null)){$result['reason']='DATASET_METHOD_MISMATCH';return $result;}
  try{$left=self::validatedRows($before);$right=self::validatedRows($after);}catch(\InvalidArgumentException|\TypeError $e){$result['reason']='INCOMPLETE_OR_INVALID_SAVED_DATASET';return $result;}
  $a=self::group($service,$left,$before['detail'],$dimensions,$filters);$b=self::group($service,$right,$after['detail'],$dimensions,$filters);
  $keys=array_unique(array_merge(array_keys($a),array_keys($b)));sort($keys,SORT_STRING);
  $result['total_groups']=count($keys);$result['total_pages']=(int)ceil(count($keys)/self::PAGE_SIZE);
  $matched=0;$oneSided=0;$unknown=0;
  foreach($keys as $key){if(!isset($a[$key],$b[$key])){$oneSided++;continue;}$matched++;foreach($a[$key]['metrics'] as $metric=>$value)if($value===null||$b[$key]['metrics'][$metric]===null)$unknown++;}
  $result['matched_groups']=$matched;$result['one_sided_groups']=$oneSided;$result['unmeasured_metrics']=$unknown;
  $result['status']=$matched===0?'INCOMPARABLE':($oneSided||$unknown?'PARTIAL_COMPARISON':'COMPARABLE');
  $result['reason']=$keys===[]?'NO_MATCHING_BREAKDOWN':($matched===0?'NO_MATCHING_GROUPS':null);
  foreach(array_slice($keys,($page-1)*self::PAGE_SIZE,self::PAGE_SIZE) as $key){
   $x=$a[$key]??null;$y=$b[$key]??null;$changes=[];$missing=[];
   if($x!==null&&$y!==null)foreach($x['metrics'] as $metric=>$value){
    $next=$y['metrics'][$metric];
    if($value===null||$next===null){$missing[]=['metric'=>$metric,'reason'=>'NOT_MEASURED'];continue;}
    $prov=$after['metric_provenance'][$metric];
    $changes[]=['metric'=>$metric,'before'=>$value,'after'=>$next,'unit'=>$prov['unit'],'currency'=>$prov['currency']??null,'source'=>$prov['source'],'change'=>$value==$next?'UNCHANGED':'CHANGED'];
   }
   $result['groups'][]=['dimensions'=>($x??$y)['dimensions'],'status'=>$x===null?'CURRENT_ONLY':($y===null?'BASELINE_ONLY':($missing?'PARTIAL_COMPARISON':'COMPARABLE')),'baseline'=>$x['metrics']??null,'current'=>$y['metrics']??null,'changes'=>$changes,'not_measured'=>$missing,'reason'=>$x===null||$y===null?'MISSING_IN_ONE_REPORT':null];
  }
  return $result;
 }
 private static function validatedRows(array $r):array {
  $detail=$r['detail']??null;$rows=$detail['rows']??null;
  if(!is_array($detail)||!is_array($rows)||!array_is_list($rows)||!$rows||count($rows)>1000)throw new \InvalidArgumentException('SAVED_ROWS_REQUIRED');
  $context=null;
  $data=['start'=>$detail['period']['start']??null,'end'=>$detail['period']['end']??null,'rows'=>$rows,'currency'=>$detail['currency']??null];
  $normalized=$r['service']==='ga4'?Analytics::ga4($data):Analytics::gsc($data);
  $units=$r['service']==='ga4'?['sessions'=>'count','converted_sessions'=>'count','conversions'=>'count','conversion_rate'=>'ratio','revenue_cents'=>'minor_currency_units']:['clicks'=>'count','impressions'=>'count','ctr'=>'ratio','position'=>'average_position'];
  foreach($normalized['metrics'] as $key=>$value){
   $p=$r['metric_provenance'][$key]??null;
   if(!array_key_exists($key,$r['metrics'])||$r['metrics'][$key]!==$value&&(!is_numeric($r['metrics'][$key])||!is_numeric($value)||$r['metrics'][$key]!=$value)||!is_array($p)||!array_key_exists('value',$p)||$p['value']!==$r['metrics'][$key]||($p['unit']??null)!==$units[$key]||($p['source']??null)!==$r['source']||!self::sameObject($p['period']??null,$normalized['period']))throw new \InvalidArgumentException('SAVED_METRIC_MISMATCH');
   if($key==='revenue_cents'&&($p['currency']??null)!==$normalized['currency'])throw new \InvalidArgumentException('SAVED_CURRENCY_MISMATCH');
   $native=$p['sample_scope']['source_context']??null;
   if(!is_array($native)||!is_string($native['property']??null)||trim($native['property'])===''||!is_string($native['timezone']??null)||($native['sampled']??null)!==false||($native['complete']??null)!==true||!is_array($native['filters']??null))throw new \InvalidArgumentException('SOURCE_CONTEXT_REQUIRED');
   try{new \DateTimeZone($native['timezone']);}catch(\Exception $e){throw new \InvalidArgumentException('INVALID_SOURCE_TIMEZONE');}
   if($context!==null&&!self::sameObject($context,$native))throw new \InvalidArgumentException('INCONSISTENT_SOURCE_CONTEXT');$context=$native;
  }
  return $normalized['rows'];
 }
 private static function group(string $service,array $rows,array $detail,array $dimensions,array $filters):array {
  $groups=[];
  // Match normalized GSC rows without changing the user's displayed filter or URL case.
  foreach(['device','country'] as $field)if(isset($filters[$field]))$filters[$field]=Input::key($filters[$field]);
  foreach($rows as $row){foreach($filters as $key=>$value)if(($row[$key]??null)!==$value)continue 2;
   $labels=[];foreach($dimensions as $dimension)$labels[$dimension]=$row[$dimension];
   $key=json_encode($labels,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   $groups[$key]['dimensions']=$labels;$groups[$key]['rows'][]=$row;
  }
  foreach($groups as &$group){$data=['rows'=>$group['rows'],'start'=>$detail['period']['start'],'end'=>$detail['period']['end'],'currency'=>$detail['currency']??null];$group['metrics']=($service==='ga4'?Analytics::ga4($data):Analytics::gsc($data))['metrics'];unset($group['rows']);}unset($group);
  return $groups;
 }
 private static function sameObject(mixed $left,mixed $right):bool {
  if(!is_array($left)||!is_array($right))return $left===$right;
  if(array_is_list($left)!==array_is_list($right)||count($left)!==count($right))return false;
  foreach($left as $key=>$value)if(!array_key_exists($key,$right)||!self::sameObject($value,$right[$key]))return false;
  return true;
 }
 private static function metadata(array $r):array {
  $provenance=$r['metric_provenance']??[];$p=is_array($provenance)?reset($provenance):null;
  return ['id'=>$r['id']??null,'service'=>$r['service']??null,'method_version'=>$r['version']??null,'analyzed_at'=>$r['analyzed_at']??null,'period'=>$r['detail']['period']??null,'currency'=>$r['detail']['currency']??null,'source_context'=>is_array($p)?($p['sample_scope']['source_context']??null):null];
 }
}
