<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/AttributedCount.php';
require_once __DIR__.'/Input.php';
require_once __DIR__.'/NativeResponseGuard.php';
/** Normalize supplied Google API JSON only. No API calls or source verification. */
final class NativeImport {
 public const EVENT_METRIC_CONTRACT='native-ga4-events-20261110';
 public static function context(array $context):array {
  if(count($context)>20)throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');Input::clean($context);
  foreach(['property','timezone','search_type','provider'] as $key)if(isset($context[$key]))$context[$key]=Input::text($context[$key],500);
  if(isset($context['timezone']))try{new \DateTimeZone($context['timezone']);}catch(\Throwable $e){throw new \InvalidArgumentException('INVALID_SOURCE_TIMEZONE');}
  foreach(['sampled','complete'] as $key)if(isset($context[$key])&&!is_bool($context[$key]))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
  if(isset($context['dimensions'])){if(!is_array($context['dimensions'])||!array_is_list($context['dimensions'])||count(array_filter($context['dimensions'],'is_string'))!==count($context['dimensions'])||count(array_unique($context['dimensions'],SORT_REGULAR))!==count($context['dimensions']))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');sort($context['dimensions'],SORT_STRING);}
  if(isset($context['filters'])&&!is_array($context['filters']))throw new \InvalidArgumentException('INVALID_SOURCE_FILTERS');
  $sort=function(array $a)use(&$sort):array{foreach($a as &$v)if(is_array($v))$v=$sort($v);unset($v);if(!array_is_list($a))ksort($a,SORT_STRING);return $a;};
  if(strlen(json_encode($context,JSON_THROW_ON_ERROR))>16384)throw new \InvalidArgumentException('SOURCE_CONTEXT_TOO_LARGE');return $sort($context);
 }
 /** A capped or offset page is not evidence that the complete source was supplied. */
 public static function paginationIncomplete(string $provider,array $request,int $rows,?int $total):bool {
  $offset=$provider==='google_gsc'?'startRow':'offset';$limit=$provider==='google_gsc'?'rowLimit':'limit';$paging=[];
  foreach([$offset,$limit] as $field)if(array_key_exists($field,$request)){$n=$request[$field];if(is_string($n)&&preg_match('/^(0|[1-9][0-9]{0,11})$/D',$n))$n=(int)$n;$paging[$field]=Input::integer($n,$field===$limit?1:0);}
  return ($paging[$offset]??0)>0||(isset($paging[$limit])&&$rows>=$paging[$limit]&&$total!==$rows);
 }
 public static function normalize(string $service,array $data):array {
  if(isset($data['_csv'])){if(!is_string($data['_csv'])||!is_array($data['_csv_context']??[]))throw new \InvalidArgumentException('INVALID_CSV_DATASET');require_once __DIR__.'/CsvDataset.php';$data=CsvDataset::parse($service,$data['_csv'],$data['_csv_context']??[]);}
  if(isset($data['_source_context'])){if(!is_array($data['_source_context']))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');$data['_source_context']=self::context($data['_source_context']);}
  if(!in_array($data['provider']??null,['google_gsc','google_ga4'],true))return $data;
  $provider=$data['provider'];$period=Input::period($data['period']??[]);$response=$data['response']??null;$request=$data['request_context']??[];
  if(!is_array($response)||!is_array($request))throw new \InvalidArgumentException('NATIVE_CONTEXT_REQUIRED');
  NativeResponseGuard::check($response);
  if(isset($response['metadata'])&&!is_array($response['metadata']))throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');
  foreach(['subjectToThresholding','dataLossFromOtherRow'] as $flag)if(array_key_exists($flag,$response['metadata']??[])&&!is_bool($response['metadata'][$flag]))throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');
  if(array_key_exists('samplingMetadatas',$response['metadata']??[])&&(!is_array($response['metadata']['samplingMetadatas'])||!array_is_list($response['metadata']['samplingMetadatas'])))throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');
  if(array_key_exists('rowCount',$response)){$count=$response['rowCount'];if(is_string($count)&&preg_match('/^(0|[1-9][0-9]{0,11})$/D',$count))$count=(int)$count;$response['rowCount']=Input::integer($count);}

  $zone=$response['metadata']['timeZone']??null;if($zone!==null){if(!is_string($zone))throw new \InvalidArgumentException('INVALID_SOURCE_TIMEZONE');if(isset($request['timezone'])&&$request['timezone']!==$zone)throw new \InvalidArgumentException('NATIVE_TIMEZONE_MISMATCH');$request['timezone']=$zone;}
  $context=self::context(['provider'=>$provider,'property'=>$request['property']??null,'timezone'=>$request['timezone']??null,'filters'=>$request['filters']??[],'search_type'=>$request['search_type']??null,'sampled'=>$request['sampled']??null,'complete'=>$request['complete']??null]);
  $rows=[];
  if($provider==='google_gsc'){
   if(!in_array($service,['gsc','gsc_queries','cannibalization'],true))throw new \InvalidArgumentException('NATIVE_SERVICE_MISMATCH');
   $dimensions=$request['dimensions']??null;if(!is_array($dimensions)||!array_is_list($dimensions)||count(array_filter($dimensions,'is_string'))!==count($dimensions)||count(array_unique($dimensions))!==count($dimensions)||array_diff($dimensions,['date','query','page','device','country'])||array_diff(['date','query','page'],$dimensions))throw new \InvalidArgumentException('NATIVE_DIMENSIONS_REQUIRED');
   $context['dimensions']=$dimensions;
   foreach(Input::rows($response['rows']??[],1000,true) as $row){if(!is_array($row['keys']??null)||!array_is_list($row['keys'])||count(array_filter($row['keys'],'is_string'))!==count($row['keys'])||count($row['keys'])!==count($dimensions))throw new \InvalidArgumentException('NATIVE_KEYS_MISMATCH');$keys=array_combine($dimensions,$row['keys']);$rows[]=['date'=>Input::date($keys['date']),'query'=>Input::text($keys['query']),'url'=>Input::url($keys['page']),'device'=>$keys['device']??'all','country'=>$keys['country']??'all','clicks'=>self::count($row['clicks']??null),'impressions'=>self::count($row['impressions']??null),'position'=>($row['impressions']??0)>0?($row['position']??null):null];}
   if(isset($context['property']))foreach($rows as $row){$property=$context['property'];if(str_starts_with($property,'sc-domain:')){$domain=strtolower(substr($property,10));$host=strtolower((string)parse_url($row['url'],PHP_URL_HOST));if($domain===''||($host!==$domain&&!str_ends_with($host,'.'.$domain)))throw new \InvalidArgumentException('NATIVE_PROPERTY_URL_MISMATCH');}elseif(preg_match('~^https?://~i',$property)){if(parse_url($property,PHP_URL_QUERY)!==null||parse_url($property,PHP_URL_FRAGMENT)!==null)throw new \InvalidArgumentException('NATIVE_PROPERTY_URL_MISMATCH');$prefix=Input::url($property);if(!str_starts_with($row['url'],$prefix))throw new \InvalidArgumentException('NATIVE_PROPERTY_URL_MISMATCH');}}
   $out=['start'=>$period['start'],'end'=>$period['end'],'rows'=>$rows];
  }else{
   if($service!=='ga4')throw new \InvalidArgumentException('NATIVE_SERVICE_MISMATCH');
   $dims=array_map(static fn($r)=>Input::text($r['name']??null,80),Input::rows($response['dimensionHeaders']??null,10));$metrics=array_map(static fn($r)=>Input::text($r['name']??null,80),Input::rows($response['metricHeaders']??null,10));
   if(array_diff(['date','pageLocation','sessionDefaultChannelGroup'],$dims)||array_diff($dims,['date','pageLocation','sessionDefaultChannelGroup'])||count(array_unique($dims))!==count($dims)||array_diff(['sessions','totalRevenue'],$metrics)||!array_intersect(['conversions','keyEvents'],$metrics)||array_diff($metrics,['sessions','totalRevenue','conversions','keyEvents','sessionsWithKeyEvents'])||count(array_unique($metrics))!==count($metrics))throw new \InvalidArgumentException('NATIVE_HEADERS_REQUIRED');
   $currency=$response['metadata']['currencyCode']??null;$digits=match($currency){'USD','EUR','UAH','GBP','CAD','AUD','CHF','CNY'=>2,'JPY','KRW'=>0,'KWD','BHD'=>3,default=>throw new \InvalidArgumentException('UNSUPPORTED_CURRENCY_MINOR_UNIT')};
   foreach(Input::rows($response['rows']??[],1000,true) as $row){$dv=Input::rows($row['dimensionValues']??null,10);$mv=Input::rows($row['metricValues']??null,10);if(count($dv)!==count($dims)||count($mv)!==count($metrics))throw new \InvalidArgumentException('NATIVE_KEYS_MISMATCH');$d=array_combine($dims,array_map(static fn($r)=>Input::text($r['value']??null,2048),$dv));$m=array_combine($metrics,array_map(static fn($r)=>Input::text($r['value']??null,100),$mv));$date=$d['date'];if(preg_match('/^\d{8}$/D',$date))$date=substr($date,0,4).'-'.substr($date,4,2).'-'.substr($date,6,2);
    $events=AttributedCount::normalize($m['keyEvents']??$m['conversions']);if(isset($m['keyEvents'],$m['conversions'])&&AttributedCount::normalize($m['conversions'])!==$events)throw new \InvalidArgumentException('NATIVE_EVENT_METRIC_CONFLICT');
    $item=['date'=>$date,'url'=>$d['pageLocation'],'channel'=>$d['sessionDefaultChannelGroup'],'sessions'=>self::integer($m['sessions']),'conversions'=>$events,'revenue_cents'=>self::minor($m['totalRevenue'],$digits)];if(isset($m['sessionsWithKeyEvents']))$item['converted_sessions']=self::integer($m['sessionsWithKeyEvents']);$rows[]=$item;
   }
   $context['dimensions']=$dims;$context['metrics']=$metrics;if(in_array('keyEvents',$metrics,true)&&in_array('conversions',$metrics,true))$context['event_metric_contract']=self::EVENT_METRIC_CONTRACT;$context['currency_minor_digits']=$digits;
   $out=['start'=>$period['start'],'end'=>$period['end'],'currency'=>$currency,'rows'=>$rows];
  }
  if(isset($response['rowCount'])&&$response['rowCount']<count($rows))throw new \InvalidArgumentException('NATIVE_ROW_COUNT_MISMATCH');
  if(self::paginationIncomplete($provider,$request,count($rows),$response['rowCount']??null))$context['complete']=false;
  // A Google freshness boundary overrides a caller's optimistic completeness flag.
  if($provider==='google_gsc'){
   foreach(['first_incomplete_date','firstIncompleteDate','first_incomplete_hour','firstIncompleteHour'] as $field){
    if(!array_key_exists($field,$response['metadata']??[]))continue;
    $boundary=$response['metadata'][$field];
    if(!is_string($boundary)||trim($boundary)==='')throw new \InvalidArgumentException('INVALID_NATIVE_METADATA');
    $context['complete']=false;
   }
  }
  if(!empty($response['metadata']['samplingMetadatas']))$context['sampled']=true;
  if(($response['metadata']['subjectToThresholding']??false)===true||($response['metadata']['dataLossFromOtherRow']??false)===true||(isset($response['rowCount'])&&$response['rowCount']>count($rows)))$context['complete']=false;
  $out['_source_context']=self::context($context);$out['_input_origin']='USER_IMPORTED';return $out;
 }
 private static function count(mixed $v):int{if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||floor($v)!=(float)$v||$v>1000000000000||$v<0)throw new \InvalidArgumentException('INVALID_NATIVE_INTEGER');return Input::integer((int)$v);}
 private static function integer(mixed $v):int{if(!is_string($v)||!preg_match('/^(0|[1-9][0-9]{0,11})$/D',$v))throw new \InvalidArgumentException('INVALID_NATIVE_INTEGER');return Input::integer((int)$v);}
 private static function minor(mixed $v,int $digits):int{
  if(!is_string($v)||!preg_match('/^(-?)(0|[1-9][0-9]{0,11})(?:\.([0-9]+))?$/D',$v,$m))throw new \InvalidArgumentException('INVALID_NATIVE_MONEY');$fraction=$m[3]??'';
  if(strlen($fraction)>$digits&&trim(substr($fraction,$digits),'0')!=='')throw new \InvalidArgumentException('MONEY_PRECISION_LOSS');
  $n=(int)$m[2]*(10**$digits)+(int)str_pad(substr($fraction,0,$digits),$digits,'0');return Input::integer($m[1]==='-'?-$n:$n,-1000000000000);
 }
}
