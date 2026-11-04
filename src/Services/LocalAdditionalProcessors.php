<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/../ServiceWorkbench/Input.php';
require_once __DIR__.'/../ServiceWorkbench/DeclaredQuality.php';
require_once __DIR__.'/../ServiceWorkbench/AttributedCount.php';
/** Pure transformations of user-supplied observations. No external access or billing. */
final class LocalAdditionalProcessors {
 public const SUPPORTED=['conversion_opportunities','keyword_recommendations'];
 private static function number(mixed $v):float {
  if((!is_int($v)&&!is_float($v))||!is_finite((float)$v)||$v<0)throw new \InvalidArgumentException('INVALID_METRIC');
  return (float)$v;
 }
 private static function count(mixed $value):float {
  $n=self::number($value);
  if(floor($n)!==$n||$n>1000000000000)throw new \InvalidArgumentException('INVALID_COUNT_METRIC');
  return $n;
 }
 private static function periods(array $input,array $gsc,array $ga4):array {
  $periods=[];
  if(array_key_exists('start',$input)||array_key_exists('end',$input))$periods['supplied']=\AIVisiory\ServiceWorkbench\Input::period($input);
  foreach(['gsc'=>$gsc,'ga4'=>$ga4] as $source=>$data){
   if(!array_key_exists('period',$data))continue;
   if(!is_array($data['period']))throw new \InvalidArgumentException('INVALID_PERIOD');
   $periods[$source]=\AIVisiory\ServiceWorkbench\Input::period($data['period']);
  }
  if(count(array_unique(array_map(static fn($p)=>$p['start'].'/'.$p['end'],$periods)))>1)throw new \InvalidArgumentException('SOURCE_PERIOD_MISMATCH');
  $result=['source_periods'=>$periods];
  if(isset($periods['supplied'])||(isset($periods['gsc'])&&isset($periods['ga4'])))$result['period']=reset($periods);
  return $result;
 }
 public static function run(string $service,array $input):array {
  if(!in_array($service,self::SUPPORTED,true))throw new \InvalidArgumentException('LOCAL_PROCESSOR_UNAVAILABLE');
  $base=['service'=>$service,'source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_ANALYSIS_NOT_LIVE','observed_at'=>null,'execution_kind'=>'LOCAL_DATA_PROCESSOR','limits'=>['No external verification, no forecasting, no billing.']];
  if($service==='conversion_opportunities'){
   $gsc=$input['gsc']??null;$ga4=$input['ga4']??null;
   if(!is_array($gsc)||!is_array($ga4))throw new \InvalidArgumentException('INVALID_METRICS');
   $periods=self::periods($input,$gsc,$ga4);
   $quality=\AIVisiory\ServiceWorkbench\DeclaredQuality::assess(['dataset'=>$input,'gsc'=>$gsc,'ga4'=>$ga4]);
   $clicks=self::count($gsc['clicks']??null);$impressions=self::count($gsc['impressions']??null);
   $sessions=self::count($ga4['sessions']??null);$conversions=(float)\AIVisiory\ServiceWorkbench\AttributedCount::normalize($ga4['conversions']??null);
   if($clicks>$impressions)throw new \InvalidArgumentException('INCONSISTENT_METRICS');
   $rate=$sessions>0?$conversions/$sessions:null;
   // Wilson intervals are meaningful only for one binary conversion outcome per session.
   // GA4 "conversions" may count multiple events, so never imply binomial certainty.
   $unique=$ga4['converted_sessions']??null;
   $uniqueRate=null;$interval=null;
   if($unique!==null){
    $unique=self::number($unique);
    if($unique>$sessions||floor($unique)!==$unique||floor($sessions)!==$sessions)throw new \InvalidArgumentException('INVALID_CONVERTED_SESSIONS');
    $uniqueRate=$sessions>0?$unique/$sessions:null;
    if($sessions>0){$z=1.96;$z2=$z*$z;$den=1+$z2/$sessions;$center=($uniqueRate+$z2/(2*$sessions))/$den;
     $half=$z*sqrt(($uniqueRate*(1-$uniqueRate)+$z2/(4*$sessions))/$sessions)/$den;
     $interval=['lower_percent'=>round(max(0,$center-$half)*100,2),'upper_percent'=>round(min(1,$center+$half)*100,2),'method'=>'Wilson 95% descriptive interval; not causal or population-representative'];
    }
   }
   $flags=[];
   if($sessions>=100&&$conversions===0.0)$flags[]=['code'=>'NO_RECORDED_CONVERSIONS','priority'=>'high','evidence'=>['sessions'=>$sessions,'conversions'=>$conversions]];
   if($sessions>=100&&$conversions>0&&$rate!==null&&$rate<0.01)$flags[]=['code'=>'LOW_RECORDED_CONVERSION_RATE','priority'=>'medium','evidence'=>['conversion_rate_percent'=>round($rate*100,2)]];
   $suppressed=$quality['recommendations_suppressed']?$flags:[];
   if($quality['recommendations_suppressed'])$flags=[];
   return $base+['result'=>$periods+['metrics'=>['gsc_clicks'=>$clicks,'gsc_impressions'=>$impressions,'ga4_sessions'=>$sessions,'ga4_conversions'=>$conversions,'conversion_rate_percent'=>$rate===null?null:round($rate*100,2),'converted_sessions'=>$unique,'converted_session_rate_percent'=>$uniqueRate===null?null:round($uniqueRate*100,2),'converted_session_rate_interval'=>$interval],'flags'=>$flags,'suppressed_candidates'=>$suppressed,'data_quality'=>$quality,'method'=>'DESCRIPTIVE_HEURISTIC','caveat'=>'GSC clicks and GA4 sessions have different measurement scopes; no cross-source attribution. Event conversion rate is not a probability; Wilson interval is provided only for optional unique converted sessions.']];
  }
  $url=$input['url']??null;$topic=$input['topic']??null;
  if(!is_string($url)||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null||preg_match('/[\x00-\x1F\x7F]/',$url))throw new \InvalidArgumentException('INVALID_URL');
  if(!is_string($topic)||trim($topic)===''||strlen($topic)>300||preg_match('/[\x00-\x1F\x7F]/',$topic))throw new \InvalidArgumentException('INVALID_TOPIC');
  $normalized=preg_replace('/\s+/u',' ',trim($topic));
  if($normalized===null)throw new \InvalidArgumentException('INVALID_TOPIC');
  return $base+['result'=>['topic'=>$normalized,'checks'=>[['code'=>'VERIFY_SEARCH_INTENT','priority'=>'high'],['code'=>'REVIEW_TITLE_AND_H1_RELEVANCE','priority'=>'medium'],['code'=>'REVIEW_CONTENT_COVERAGE','priority'=>'medium']],'method'=>'TOPIC_WORKFLOW_ONLY','caveat'=>'Not keyword research; no search volumes, SERP evidence or generated keyword demand.']];
 }
}
