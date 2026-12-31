<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/../ServiceWorkbench/Input.php';
require_once __DIR__.'/../ServiceWorkbench/DeclineMethods.php';
require_once __DIR__.'/../ServiceWorkbench/AttributedCount.php';
require_once __DIR__.'/../ServiceWorkbench/DeclaredQuality.php';
require_once __DIR__.'/../ServiceWorkbench/DeclineContentContext.php';
require_once __DIR__.'/../ServiceWorkbench/DailyDecrease.php';
require_once __DIR__.'/../ServiceWorkbench/SustainedDecline.php';
/** Deterministic transformations of explicitly supplied data. No provider calls or billing. */
final class LocalDataProcessors {
 public const DECLINE_VERSION=\AIVisiory\ServiceWorkbench\DeclineMethods::GENERIC;
 public const VERSION='local-data-series-20261104';
 public const SUPPORTED=['action_plan','decline_detection','post_fix_impact','ctr_opportunities','ranking_opportunities','growth_opportunities'];
 private static function numeric($value):float {
  if(!is_int($value)&&!is_float($value))throw new \InvalidArgumentException('INVALID_NUMERIC_METRIC');
  if(!is_finite((float)$value)||$value<0)throw new \InvalidArgumentException('INVALID_NUMERIC_METRIC');
  return (float)$value;
 }
 private static function countMetric($value):float {
  $n=self::numeric($value);
  if(floor($n)!==$n||$n>9007199254740991)throw new \InvalidArgumentException('INVALID_COUNT_METRIC');
  return $n;
 }
 private static function series($history,bool $strictDecline=false):array {
  if(!is_array($history)||!array_is_list($history)||count($history)<2||count($history)>365)throw new \InvalidArgumentException('INVALID_HISTORY');
  $last='';$result=[];
  foreach($history as $point){
   if(!is_array($point)||($strictDecline&&array_diff(array_keys($point),['date','value']))||!is_string($point['date']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$point['date']))throw new \InvalidArgumentException('INVALID_HISTORY');
   $date=$point['date'];$dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,$strictDecline?new \DateTimeZone('UTC'):null);
   if(!$dt||$dt->format('Y-m-d')!==$date||$date<=$last)throw new \InvalidArgumentException('INVALID_HISTORY');
   // Do not silently round a supplied integer before testing the exact threshold.
   if($strictDecline&&is_int($point['value']??null)&&$point['value']>9007199254740991)throw new \InvalidArgumentException('INVALID_NUMERIC_METRIC');
   $result[]=['date'=>$date,'value'=>self::numeric($point['value']??null)];$last=$date;
  }
  return $result;
 }
 /** Exact 5*current <= 4*previous for canonical JSON decimals; no epsilon band. */
 private static function declineThreshold(float $previous,float $current):bool {
  $precision=ini_get('serialize_precision');
  try {ini_set('serialize_precision','-1');$left=self::decimalProduct($current,5);$right=self::decimalProduct($previous,4);}
  finally {if($precision!==false)ini_set('serialize_precision',$precision);}
  return self::decimalLessOrEqual($left,$right);
 }
 /** Nearest hundredth of the exact canonical-decimal percentage, ties away from zero.
  * For magnitude n/100, rounding up requires 20000*current <= (20001-2*n)*previous.
  * Binary search is bounded to 14 comparisons, without big-number extensions or float division.
  */
 private static function declinePercent(float $previous,float $current):float {
  $precision=ini_get('serialize_precision');
  try {
   ini_set('serialize_precision','-1');$left=self::decimalProduct($current,20000);$low=0;$high=10001;
   while($high-$low>1){$middle=intdiv($low+$high,2);
    if(self::decimalLessOrEqual($left,self::decimalProduct($previous,20001-2*$middle)))$low=$middle;else $high=$middle;
   }
   return -$low/100.0;
  }finally{if($precision!==false)ini_set('serialize_precision',$precision);}
 }
 private static function decimalLessOrEqual(array $left,array $right):bool {
  $power=min($left[1],$right[1]);$a=$left[0].str_repeat('0',$left[1]-$power);$b=$right[0].str_repeat('0',$right[1]-$power);$a=ltrim($a,'0')?:'0';$b=ltrim($b,'0')?:'0';
  return strlen($a)<strlen($b)||(strlen($a)===strlen($b)&&strcmp($a,$b)<=0);
 }
 /** Bounded finite doubles have at most 17 significant digits and exponent -324..308. */
 private static function decimalProduct(float $value,int $factor):array {
  if($value==0.0)return ['0',0];
  $text=json_encode($value,JSON_THROW_ON_ERROR);preg_match('/^([0-9]+)(?:\.([0-9]+))?(?:[eE]([+-]?[0-9]+))?$/D',$text,$m);
  if(!$m)throw new \InvalidArgumentException('INVALID_NUMERIC_METRIC');
  $digits=ltrim($m[1].($m[2]??''),'0');$power=(int)($m[3]??0)-strlen($m[2]??'');$carry=0;$out='';
  for($i=strlen($digits)-1;$i>=0;$i--){$v=((int)$digits[$i])*$factor+$carry;$out=($v%10).$out;$carry=intdiv($v,10);}
  if($carry)$out=$carry.$out;
  return [$out===''?'0':$out,$power];
 }
 public static function run(string $service,array $input):array {
  if(!in_array($service,self::SUPPORTED,true))throw new \InvalidArgumentException('LOCAL_PROCESSOR_UNAVAILABLE');
  $result=['service'=>$service,'source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_ANALYSIS_NOT_LIVE','observed_at'=>null,'execution_kind'=>'LOCAL_DATA_PROCESSOR','limits'=>['No external data verification, no provider calls, no live results and no billing.']];
  if($service==='ctr_opportunities'||$service==='ranking_opportunities'){
   $period=(array_key_exists('start',$input)||array_key_exists('end',$input))?\AIVisiory\ServiceWorkbench\Input::period($input):null;
   $quality=\AIVisiory\ServiceWorkbench\DeclaredQuality::assess(['dataset'=>$input]);
   $rows=$input['gsc_metrics']??null;
   if(!is_array($rows)||!array_is_list($rows)||count($rows)>1000||$rows===[])throw new \InvalidArgumentException('INVALID_GSC_METRICS');
   $opportunities=[];$seen=[];
   foreach($rows as $i=>$row){
    if(!is_array($row)||!is_string($row['query']??null)||trim($row['query'])===''||strlen($row['query'])>500)throw new \InvalidArgumentException('INVALID_GSC_METRICS');
    if(array_key_exists('date',$row)){$date=\AIVisiory\ServiceWorkbench\Input::date($row['date']);if($period!==null&&($date<$period['start']||$date>$period['end']))throw new \InvalidArgumentException('ROW_OUTSIDE_PERIOD');}
    foreach(['clicks','impressions','position'] as $key){if(!array_key_exists($key,$row))throw new \InvalidArgumentException('INVALID_GSC_METRICS');}
    $clicks=self::countMetric($row['clicks']);$impressions=self::countMetric($row['impressions']);$position=self::numeric($row['position']);
    if($clicks>$impressions||$position<1||$position>1000||($impressions===0.0&&$clicks!==0.0))throw new \InvalidArgumentException('INVALID_GSC_METRICS');
    // Preserve the dimensions that distinguish two rows for the same query.
    $segment=[];
    foreach(['date','url','device','country'] as $key){
     if(!isset($row[$key]))continue;
     $segment[$key]=match($key){
      'date'=>$date,
      'url'=>\AIVisiory\ServiceWorkbench\Input::url($row[$key]),
      default=>\AIVisiory\ServiceWorkbench\Input::text($row[$key],64)
     };
    }
    $fingerprint=json_encode([mb_strtolower(trim($row['query']),'UTF-8'),$clicks,$impressions,$position,$row['url']??null,$row['device']??null,$row['country']??null,$row['date']??null],JSON_THROW_ON_ERROR);
    if(isset($seen[$fingerprint]))throw new \InvalidArgumentException('DUPLICATE_GSC_METRIC');$seen[$fingerprint]=true;
    $ctr=$impressions>0?$clicks/$impressions:0;
   // Wilson score interval: descriptive uncertainty for supplied aggregate counts,
   // not a Google ranking signal or a forecast of future clicks.
   $ctrInterval=null;
   if($impressions>0){
    $z=1.959963984540054;$z2=$z*$z;$den=1+$z2/$impressions;
    $center=($ctr+$z2/(2*$impressions))/$den;
    $half=$z*sqrt(($ctr*(1-$ctr)+$z2/(4*$impressions))/$impressions)/$den;
    $ctrInterval=['lower_percent'=>round(max(0,$center-$half)*100,3),'upper_percent'=>round(min(1,$center+$half)*100,3),'method'=>'WILSON_95_DESCRIPTIVE'];
   }
    $match=$service==='ctr_opportunities'?($impressions>=100&&$position<=10&&$ctr<0.03):($impressions>=50&&$position>=4&&$position<=20);
    if($match)$opportunities[]=$segment+['query'=>$row['query'],'clicks'=>$clicks,'impressions'=>$impressions,'position'=>$position,'ctr_percent'=>round($ctr*100,2),'ctr_interval'=>$ctrInterval,'source_index'=>$i,'priority_score'=>round($impressions*($service==='ctr_opportunities'?(0.03-$ctr):1/$position),3)];
   }
   usort($opportunities,static fn($a,$b)=>($b['priority_score']<=>$a['priority_score'])?:($a['source_index']<=>$b['source_index']));
   $suppressed=$quality['recommendations_suppressed']?$opportunities:[];
   if($quality['recommendations_suppressed'])$opportunities=[];
   $result['result']=['data_quality'=>$quality,'suppressed_candidates'=>$suppressed,'opportunities'=>$opportunities,'rows_checked'=>count($rows),'metrics'=>['rows_checked'=>count($rows),'opportunities'=>count($opportunities)],'method'=>'HEURISTIC_NOT_FORECAST'];
   if($period!==null)$result['result']['period']=$period;
  } elseif($service==='growth_opportunities'){
   $history=self::series($input['history']??null);
   $keywords=$input['keywords']??null;
   if(!is_array($keywords)||!array_is_list($keywords)||count($keywords)>500)throw new \InvalidArgumentException('INVALID_KEYWORDS');
   $unique=[];foreach($keywords as $word){try{$key=\AIVisiory\ServiceWorkbench\Input::key(\AIVisiory\ServiceWorkbench\Input::text($word));}catch(\InvalidArgumentException $e){throw new \InvalidArgumentException('INVALID_KEYWORDS');}$unique[$key]=true;}
   $first=$history[0]['value'];$last=$history[count($history)-1]['value'];
   $change=$first>0?($last-$first)/$first*100:null;if($change!==null&&!is_finite($change))throw new \InvalidArgumentException('INVALID_CALCULATED_METRIC');
   $result['result']=['period'=>['start'=>$history[0]['date'],'end'=>$history[count($history)-1]['date'],'kind'=>'SUPPLIED_DATE_RANGE'],'metrics'=>['points_checked'=>count($history),'keyword_count'=>count($unique)],'trend'=>['first'=>$first,'last'=>$last,'absolute_change'=>$last-$first,'percent_change'=>$change===null?null:round($change,2)],'keyword_count'=>count($unique),'opportunity'=>$last>$first?'REVIEW_OBSERVED_GROWTH':'REVIEW_DECLINE_OR_STAGNATION','method'=>'DESCRIPTIVE_ONLY'];
  } elseif($service==='action_plan'){
   $findings=$input['findings']??null;
   if(!is_array($findings)||!array_is_list($findings)||count($findings)>500||$findings===[])throw new \InvalidArgumentException('INVALID_FINDINGS');
   $priority=['critical'=>0,'high'=>1,'medium'=>2,'low'=>3];$actions=[];
   foreach($findings as $index=>$f){
    if(!is_array($f)||!is_string($f['code']??null)||!preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D',$f['code'])||!isset($priority[$f['severity']??'']))throw new \InvalidArgumentException('INVALID_FINDINGS');
    $actions[]=['finding_code'=>$f['code'],'priority'=>match($f['severity']){'critical'=>'P0','high'=>'P1','medium'=>'P2','low'=>'P3'},'severity'=>$f['severity'],'source_index'=>$index,'action_code'=>'REVIEW_'. $f['code']];
   }
   usort($actions,static fn($a,$b)=>($priority[$a['severity']]<=>$priority[$b['severity']])?:($a['source_index']<=>$b['source_index']));
   $result['result']=['actions'=>$actions,'count'=>count($actions),'metrics'=>['findings_count'=>count($findings),'actions_count'=>count($actions)]];
  } elseif($service==='decline_detection'){
   if(array_diff(array_keys($input),['history','_source_context','_input_origin','content_context'])||(array_key_exists('_input_origin',$input)&&$input['_input_origin']!=='USER_IMPORTED'))throw new \InvalidArgumentException('INVALID_HISTORY');
   $content=null;if(array_key_exists('content_context',$input))$content=\AIVisiory\ServiceWorkbench\DeclineContentContext::validate($input['content_context']);
   if($content!==null&&array_key_exists('_source_context',$input))\AIVisiory\ServiceWorkbench\DeclineContentContext::reconcile($content,$input['_source_context']);
   $history=self::series($input['history']??null,true);if($content!==null){\AIVisiory\ServiceWorkbench\DeclineContentContext::validateCalendar($history,$content['timezone']);foreach($history as $i=>$point){if($point['value']>9007199254740991)throw new \InvalidArgumentException('INVALID_NUMERIC_METRIC');if(!is_int($point['value'])&&floor($point['value'])!==$point['value'])throw new \InvalidArgumentException('INVALID_HISTORY');if($i>0&&(new \DateTimeImmutable($history[$i-1]['date'],new \DateTimeZone('UTC')))->diff(new \DateTimeImmutable($point['date'],new \DateTimeZone('UTC')))->days!==1)throw new \InvalidArgumentException('INVALID_HISTORY');}}$quality=\AIVisiory\ServiceWorkbench\DeclaredQuality::assess(['dataset'=>$input]);$alerts=[];
   for($i=1;$i<count($history);$i++){
    $previous=$history[$i-1]['value'];$current=$history[$i]['value'];
    if($previous>0&&$current<$previous&&self::declineThreshold($previous,$current)){
     $from=new \DateTimeImmutable($history[$i-1]['date'],new \DateTimeZone('UTC'));$to=new \DateTimeImmutable($history[$i]['date'],new \DateTimeZone('UTC'));
     $alerts[]=['previous_date'=>$history[$i-1]['date'],'comparison_days'=>(int)$from->diff($to)->days,'date'=>$history[$i]['date'],'previous'=>$previous,'current'=>$current,'change_percent'=>self::declinePercent($previous,$current),'severity'=>'high'];
    }
   }
   $result['result']=['period'=>['start'=>$history[0]['date'],'end'=>$history[count($history)-1]['date'],'kind'=>'SUPPLIED_DATE_RANGE'],'data_quality'=>$quality,'alerts'=>$alerts,'points_checked'=>count($history),'threshold_percent'=>-20,'metrics'=>['points_checked'=>count($history),'alerts'=>count($alerts)]];
   if($content!==null){
    $decrease=\AIVisiory\ServiceWorkbench\DailyDecrease::summarize($history,$quality);
    if($decrease!==null)$result['result']['daily_decrease']=$decrease;
    $trend=\AIVisiory\ServiceWorkbench\SustainedDecline::observe($history,$quality);
    if($trend!==null)$result['result']['sustained_decline']=$trend;
    $result['result']['content_context']=$content;foreach($result['result']['alerts'] as &$alert)$alert['content_context']=$content;unset($alert);}
  } else {
   $baseline=$input['baseline']??null;$gsc=$input['gsc']??null;$ga4=$input['ga4']??null;
   if(!is_array($baseline)||!is_array($gsc)||!is_array($ga4)||!is_array($baseline['gsc']??null)||!is_array($baseline['ga4']??null))throw new \InvalidArgumentException('INVALID_IMPACT_DATA');
   if(array_key_exists('change_date',$input)||array_key_exists('baseline_period',$input)||array_key_exists('current_period',$input)){
    if(!is_array($input['baseline_period']??null)||!is_array($input['current_period']??null))throw new \InvalidArgumentException('COMPARISON_PERIODS_REQUIRED');
    $beforePeriod=\AIVisiory\ServiceWorkbench\Input::period($input['baseline_period']);$afterPeriod=\AIVisiory\ServiceWorkbench\Input::period($input['current_period']);
    if($beforePeriod['end']>=$afterPeriod['start'])throw new \InvalidArgumentException('OVERLAPPING_COMPARISON_PERIODS');
   }
   $delta=[];
   foreach(['gsc'=>['clicks','impressions'],'ga4'=>['sessions','conversions']] as $source=>$fields){
    foreach($fields as $field){
     if(!array_key_exists($field,$baseline[$source]??[])||!array_key_exists($field,${$source}))throw new \InvalidArgumentException('INVALID_IMPACT_DATA');
     $before=$field==='conversions'?(float)\AIVisiory\ServiceWorkbench\AttributedCount::normalize($baseline[$source][$field]):self::countMetric($baseline[$source][$field]);$after=$field==='conversions'?(float)\AIVisiory\ServiceWorkbench\AttributedCount::normalize(${$source}[$field]):self::countMetric(${$source}[$field]);
     $delta[$source][$field]=['before'=>$before,'after'=>$after,'absolute_change'=>$field==='conversions'?round($after-$before,6):$after-$before,'percent_change'=>$before>0?round(($after-$before)/$before*100,2):null];
    }
   }
   foreach(['before','after'] as $side)if($delta['gsc']['clicks'][$side]>$delta['gsc']['impressions'][$side])throw new \InvalidArgumentException('INCONSISTENT_METRICS');
   $result['result']=['metrics'=>$delta,'attribution'=>'NOT_ESTABLISHED'];
   if(isset($beforePeriod)){
    $result['result']+=['baseline_period'=>$beforePeriod,'current_period'=>$afterPeriod];
    if(array_key_exists('change_date',$input)){
     $date=\AIVisiory\ServiceWorkbench\Input::date($input['change_date']);
     $day=static fn(string $iso):int=>(int)(strtotime($iso.' UTC')/86400);
     $width=$day($date)-$day($beforePeriod['start']);
     if($day($beforePeriod['end'])!==$day($date)-1||$day($afterPeriod['start'])!==$day($date)+1||
        $day($afterPeriod['end'])-$day($date)!==$width)throw new \InvalidArgumentException('INVALID_CHANGE_WINDOWS');
     $result['result']+=['change_date'=>$date,'days_per_period'=>$width];
    }
   }
  }
  $result['method_version']=self::VERSION;$result['result']['method_version']=self::VERSION;
  return $result;
 }
}
