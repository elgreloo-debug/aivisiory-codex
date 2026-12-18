<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DeclineMethods.php';
require_once __DIR__.'/DeclineContentContext.php';

/** Conservative comparison for immutable workbench reports. */
final class ReportComparison {
 public static function reasonText(string $reason,string $lang='en'):string {$en=['INVALID_SOURCE_CONTEXT'=>'Source resource, time zone or filter metadata is missing or invalid.','MISSING_PROJECT_SCOPE'=>'The project is missing from one report.','IDENTITY_MISMATCH'=>'Reports differ in project, page, service, source, scope or method version.','MISSING_METRIC_PROVENANCE'=>'Metric provenance is missing from one report.','NO_COMPARABLE_METRICS'=>'There are no comparable measured metrics.','MISSING_IN_ONE_REPORT'=>'The metric is missing from one report.','INVALID_METRIC_PROVENANCE'=>'Metric provenance is invalid.','CURRENCY_MISMATCH_OR_UNKNOWN'=>'Currency differs or is unknown.','SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED'=>'Source context is incomplete or sampled.','SAMPLE_SCOPE_MISMATCH'=>'Dataset scope or filters differ.','MISSING_SOURCE_CONTEXT'=>'Required source context is missing.','PERIOD_SCOPE_MISMATCH'=>'Periods differ or are not comparable.','SOURCE_UNIT_OR_MEASUREMENT_MISMATCH'=>'Source, unit, or measurement status differs.','NOT_MEASURED'=>'The metric was not measured in one report.'];$ru=['INVALID_SOURCE_CONTEXT'=>'Ресурс, часовой пояс или метаданные фильтров источника отсутствуют либо некорректны.','MISSING_PROJECT_SCOPE'=>'В одном из отчётов не указан проект.','IDENTITY_MISMATCH'=>'Различаются проект, страница, сервис, источник, охват или версия методики.','MISSING_METRIC_PROVENANCE'=>'В одном из отчётов нет данных о происхождении метрик.','NO_COMPARABLE_METRICS'=>'Нет измеренных метрик, пригодных для сравнения.','MISSING_IN_ONE_REPORT'=>'Метрика отсутствует в одном из отчётов.','INVALID_METRIC_PROVENANCE'=>'Метаданные происхождения метрики некорректны.','CURRENCY_MISMATCH_OR_UNKNOWN'=>'Валюта различается или неизвестна.','SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED'=>'Контекст источника неполон либо содержит выборку.','SAMPLE_SCOPE_MISMATCH'=>'Набор данных или фильтры различаются.','MISSING_SOURCE_CONTEXT'=>'Для источника нет обязательного контекста.','PERIOD_SCOPE_MISMATCH'=>'Периоды различаются или несопоставимы.','SOURCE_UNIT_OR_MEASUREMENT_MISMATCH'=>'Источник, единицы или статус измерения различаются.','NOT_MEASURED'=>'Метрика не измерена в одном из отчётов.'];$uk=['INVALID_SOURCE_CONTEXT'=>'Ресурс, часовий пояс або метадані фільтрів джерела відсутні чи некоректні.','MISSING_PROJECT_SCOPE'=>'В одному зі звітів не вказано проєкт.','IDENTITY_MISMATCH'=>'Відрізняються проєкт, сторінка, сервіс, джерело, охоплення або версія методики.','MISSING_METRIC_PROVENANCE'=>'В одному зі звітів немає даних про походження метрик.','NO_COMPARABLE_METRICS'=>'Немає виміряних метрик, придатних для порівняння.','MISSING_IN_ONE_REPORT'=>'Метрика відсутня в одному зі звітів.','INVALID_METRIC_PROVENANCE'=>'Метадані походження метрики некоректні.','CURRENCY_MISMATCH_OR_UNKNOWN'=>'Валюта відрізняється або невідома.','SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED'=>'Контекст джерела неповний або містить вибірку.','SAMPLE_SCOPE_MISMATCH'=>'Набір даних або фільтри відрізняються.','MISSING_SOURCE_CONTEXT'=>'Для джерела немає обов’язкового контексту.','PERIOD_SCOPE_MISMATCH'=>'Періоди відрізняються або непорівнювані.','SOURCE_UNIT_OR_MEASUREMENT_MISMATCH'=>'Джерело, одиниці або статус вимірювання відрізняються.','NOT_MEASURED'=>'Метрику не виміряно в одному зі звітів.'];return ($lang==='ru'?$ru:(in_array($lang,['uk','ua'],true)?$uk:$en))[$reason]??$reason;}
 public const VERSION='report-comparison-20261122-utc-date-ranges';
 public static function compare(array $baseline,array $current):array {return ['comparison_version'=>self::VERSION]+self::compareValidated($baseline,$current);}
 private static function compareValidated(array $baseline,array $current):array {
  $a=self::identity($baseline);$b=self::identity($current);$mismatches=[];
  foreach(['service','url','scope','source','version','project_id'] as $field)if($a[$field]!==$b[$field])$mismatches[]=$field;
  if(!is_int($a['project_id'])||$a['project_id']<1||!is_int($b['project_id'])||$b['project_id']<1)return ['status'=>'INCOMPARABLE','reason'=>'MISSING_PROJECT_SCOPE','mismatched_fields'=>['project_id'],'changes'=>[],'not_measured'=>[]];
  if($a['service']==='backlinks'&&$b['service']==='backlinks'){
   foreach([$baseline,$current] as $report){
    $scope=$report['detail']['backlink_scope']??null;
    if(!is_array($scope)||!is_string($scope['target_url']??null)||$scope['target_url']===''
       ||$scope['target_url']!==($report['detail']['target_url']??null))
     return ['status'=>'INCOMPARABLE','reason'=>'MISSING_SOURCE_CONTEXT','mismatched_fields'=>['target_url'],'changes'=>[],'not_measured'=>[]];
    if(($scope['complete']??true)!==true||($scope['sampled']??false)!==false)
     return ['status'=>'INCOMPARABLE','reason'=>'SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED','mismatched_fields'=>['backlink_scope'],'changes'=>[],'not_measured'=>[]];
   }
   if(!self::sameStructure($baseline['detail']['backlink_scope'],$current['detail']['backlink_scope']))$mismatches[]='backlink_scope';
  }
  if($a['service']==='decline_detection'&&$b['service']==='decline_detection'){
   if($a['project_id']===$b['project_id']){
    foreach([$baseline,$current] as $report){
     if(($report['status']??null)==='NEEDS_DATA'&&($report['metrics']??null)===[]){
      return ['status'=>'INCOMPARABLE','reason'=>'NO_COMPARABLE_METRICS','mismatched_fields'=>[],'changes'=>[],'not_measured'=>[]];
     }
    }
   }
   $contexts=[];foreach([$baseline,$current] as $report){$context=$report['detail']['content_context']??null;try{$validated=$context===null?null:DeclineContentContext::validate($context);if($validated!==null)DeclineContentContext::validatePeriod($report['detail']['period']??null,$validated['timezone']);$contexts[]=$validated;}catch(\InvalidArgumentException $e){return ['status'=>'INCOMPARABLE','reason'=>'INVALID_SOURCE_CONTEXT','mismatched_fields'=>['content_context'],'changes'=>[],'not_measured'=>[]];}}
   if((DeclineMethods::isContent($a['version'])&&$contexts[0]===null)||(DeclineMethods::isContent($b['version'])&&$contexts[1]===null))return ['status'=>'INCOMPARABLE','reason'=>'INVALID_SOURCE_CONTEXT','mismatched_fields'=>['content_context'],'changes'=>[],'not_measured'=>[]];
   if($contexts[0]!=$contexts[1])$mismatches[]='content_context';
  }
  if($mismatches!==[])return ['status'=>'INCOMPARABLE','reason'=>'IDENTITY_MISMATCH','mismatched_fields'=>$mismatches,'changes'=>[],'not_measured'=>[]];
  foreach([$baseline,$current] as $report)if(!is_array($report['metrics']??null)||!is_array($report['metric_provenance']??null))return ['status'=>'INCOMPARABLE','reason'=>'MISSING_METRIC_PROVENANCE','mismatched_fields'=>[],'changes'=>[],'not_measured'=>[]];
  try{$old=self::scalarMetrics($baseline['metrics']);$new=self::scalarMetrics($current['metrics']);}catch(\InvalidArgumentException $e){return ['status'=>'INCOMPARABLE','reason'=>'INVALID_METRIC_PROVENANCE','mismatched_fields'=>['metrics'],'changes'=>[],'not_measured'=>[]];}
  $oldProv=$baseline['metric_provenance'];$newProv=$current['metric_provenance'];$changes=[];$notMeasured=[];$keys=array_unique(array_merge(array_keys($old),array_keys($new),array_keys($oldProv),array_keys($newProv)));sort($keys,SORT_STRING);
  foreach($keys as $key){
   if(!array_key_exists($key,$old)||!array_key_exists($key,$new)||!isset($oldProv[$key],$newProv[$key])){$notMeasured[]=['metric'=>$key,'reason'=>'MISSING_IN_ONE_REPORT'];continue;}
   $left=$oldProv[$key];$right=$newProv[$key];
   if(!is_array($left)||!is_array($right)){$notMeasured[]=['metric'=>$key,'reason'=>'INVALID_METRIC_PROVENANCE'];continue;}
   if(!self::validProvenance($left,$old[$key])||!self::validProvenance($right,$new[$key])){$notMeasured[]=['metric'=>$key,'reason'=>'INVALID_METRIC_PROVENANCE'];continue;}
   if(($left['currency']??null)!==($right['currency']??null)||(($left['unit']??null)==='minor_currency_units'&&(!is_string($left['currency']??null)||!preg_match('/^[A-Z]{3}$/D',$left['currency'])))){$notMeasured[]=['metric'=>$key,'reason'=>'CURRENCY_MISMATCH_OR_UNKNOWN'];continue;}
   $required=in_array($a['service'],['gsc','gsc_queries','ga4','cannibalization'],true)||($a['service']==='decline_detection'&&isset($baseline['detail']['content_context'],$current['detail']['content_context']));$contextIssue=null;
   foreach([$left,$right] as $provenance){$native=$provenance['sample_scope']['source_context']??null;
    if($native===null){if($required)$contextIssue='MISSING_SOURCE_CONTEXT';}
    elseif(!self::validSourceContext($native))$contextIssue='INVALID_SOURCE_CONTEXT';
    elseif(($native['sampled']??null)!==false||($native['complete']??null)!==true)$contextIssue='SOURCE_CONTEXT_INCOMPLETE_OR_SAMPLED';
    if($contextIssue!==null)break;
   }
   if($contextIssue!==null){$notMeasured[]=['metric'=>$key,'reason'=>$contextIssue];continue;}
   if(!self::sameStructure($left['sample_scope']??null,$right['sample_scope']??null)){$notMeasured[]=['metric'=>$key,'reason'=>'SAMPLE_SCOPE_MISMATCH'];continue;}
   if(!self::periodsComparable($left['period']??null,$right['period']??null)){$notMeasured[]=['metric'=>$key,'reason'=>'PERIOD_SCOPE_MISMATCH'];continue;}

   if(($left['unit']??null)!==($right['unit']??null)||($left['source']??null)!==($right['source']??null)||($left['reliability']??null)==='NOT_MEASURED'||($right['reliability']??null)==='NOT_MEASURED'){$notMeasured[]=['metric'=>$key,'reason'=>'SOURCE_UNIT_OR_MEASUREMENT_MISMATCH'];continue;}
   $x=$old[$key];$y=$new[$key];if((!is_int($x)&&!is_float($x)&&!is_bool($x)&&$x!==null)||(!is_int($y)&&!is_float($y)&&!is_bool($y)&&$y!==null))throw new \InvalidArgumentException('INVALID_REPORT_METRIC');
   if((is_float($x)&&!is_finite($x))||(is_float($y)&&!is_finite($y)))throw new \InvalidArgumentException('INVALID_REPORT_METRIC');
   if($x===null||$y===null){$notMeasured[]=['metric'=>$key,'reason'=>'NOT_MEASURED'];continue;}
   $changes[]=['metric'=>$key,'before'=>$x,'after'=>$y,'unit'=>$right['unit'],'source'=>$right['source'],'currency'=>$right['currency']??null,'baseline_period'=>$left['period']??null,'current_period'=>$right['period']??null,'change'=>(is_bool($x)||is_bool($y)?$x===$y:$x==$y)?'UNCHANGED':'CHANGED'];
  }
  return ['status'=>$changes===[]?'INCOMPARABLE':($notMeasured===[]?'COMPARABLE':'PARTIAL_COMPARISON'),'reason'=>$changes===[]?'NO_COMPARABLE_METRICS':null,'mismatched_fields'=>[],'baseline_report_id'=>$baseline['id']??null,'current_report_id'=>$current['id']??null,'baseline_analyzed_at'=>$baseline['analyzed_at']??null,'current_analyzed_at'=>$current['analyzed_at']??null,'changes'=>$changes,'not_measured'=>$notMeasured,'limitations'=>['Comparison requires the same service, URL, scope, source and analyzer version.','Periods are disclosed from report provenance; calendar comparability is not inferred.','A missing metric is NOT_MEASURED, never evidence that an issue was fixed.']];
 }
 /** Match MetricContract's dotted scalar paths without rewriting stored reports. */
 private static function scalarMetrics(array $metrics):array {
  $out=[];$nodes=0;$walk=function(array $items,string $prefix='',int $depth=0)use(&$walk,&$out,&$nodes):void{
   if($depth>16)throw new \InvalidArgumentException('INVALID_REPORT_METRIC');
   foreach($items as $key=>$value){if(++$nodes>10000)throw new \InvalidArgumentException('INVALID_REPORT_METRIC');$name=$prefix===''?(string)$key:$prefix.'.'.$key;
    if(is_array($value)){$walk($value,$name,$depth+1);continue;}
    if(array_key_exists($name,$out))throw new \InvalidArgumentException('INVALID_REPORT_METRIC');$out[$name]=$value;
   }
  };$walk($metrics);return $out;
 }
 /** A matching malformed context is not evidence of comparable source scope. */
 private static function validSourceContext(mixed $context):bool {
  if(!is_array($context)||!is_string($context['property']??null)||trim($context['property'])===''||!preg_match('//u',$context['property'])||preg_match('/[\x00-\x1f\x7f]/',$context['property'])||!is_string($context['timezone']??null)||trim($context['timezone'])===''||!is_array($context['filters']??null))return false;
  try{new \DateTimeZone($context['timezone']);}catch(\Throwable $e){return false;}return true;
 }
 /** Object key order is irrelevant; list order and scalar types remain significant. */
 private static function sameStructure(mixed $left,mixed $right):bool {
  if(!is_array($left)||!is_array($right))return $left===$right;
  if(array_is_list($left)!==array_is_list($right)||count($left)!==count($right))return false;
  foreach($left as $key=>$value)if(!array_key_exists($key,$right)||!self::sameStructure($value,$right[$key]))return false;
  return true;
 }
 private static function validProvenance(array $p,mixed $value):bool {
  foreach(['unit','source','reliability'] as $key)if(!is_string($p[$key]??null)||trim($p[$key])==='')return false;
  if(!array_key_exists('value',$p))return false;
  $declared=$p['value'];
  if(is_int($value)||is_float($value))return (is_int($declared)||is_float($declared))&&is_finite((float)$value)&&is_finite((float)$declared)&&$value==$declared;
  return (is_bool($value)||$value===null)&&$value===$declared;
 }
 private static function periodsComparable(mixed $left,mixed $right):bool {
  if(!is_array($left)||!is_array($right)||!is_string($left['kind']??null)||($left['kind']??null)!==($right['kind']??null))return false;
  foreach([$left,$right] as $p)if(!is_string($p['start']??null)||!is_string($p['end']??null)||$p['start']>$p['end'])return false;
  if($left['kind']==='SUPPLIED_DATE_RANGE'){
   // Date-only ranges use the same Gregorian UTC calendar as Input::date; never the server timezone.
   $calendar=new \DateTimeZone('UTC');$duration=[];
   foreach([$left,$right] as $p){
    $a=\DateTimeImmutable::createFromFormat('!Y-m-d',$p['start'],$calendar);$b=\DateTimeImmutable::createFromFormat('!Y-m-d',$p['end'],$calendar);
    if(!$a||!$b||$a->format('Y-m-d')!==$p['start']||$b->format('Y-m-d')!==$p['end'])return false;
    $duration[]=$a->diff($b)->days;
   }
   return $duration[0]===$duration[1];
  }
  if($left['kind']==='COMPARISON_RANGE'){
   foreach([$left,$right] as $p){$before=$p['baseline']??null;$after=$p['current']??null;
    if(!is_array($before)||!is_array($after)||($before['kind']??null)!=='SUPPLIED_DATE_RANGE'||($after['kind']??null)!=='SUPPLIED_DATE_RANGE'||!self::periodsComparable($before,$before)||!self::periodsComparable($after,$after)||$p['start']!==$before['start']||$p['end']!==$after['end']||$before['end']>=$after['start'])return false;
   }
   return self::periodsComparable($left['baseline'],$right['baseline'])&&self::periodsComparable($left['current'],$right['current']);
  }
  if(in_array($left['kind'],['SUPPLIED_OBSERVATION_RANGE','SUPPLIED_OBSERVATION_SNAPSHOT','ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD'],true)){
   if($left['kind']!=='SUPPLIED_OBSERVATION_RANGE'&&($left['start']!==$left['end']||$right['start']!==$right['end']))return false;
   $durations=[];foreach([$left,$right] as $p){$times=[];foreach(['start','end'] as $key){$d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$p[$key],new \DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d\TH:i:s\Z')!==$p[$key])return false;$times[]=$d->getTimestamp();}$durations[]=$times[1]-$times[0];}
   return $durations[0]===$durations[1];
  }
  return false;
 }
 private static function identity(array $report):array {
  foreach(['service','scope','source','version'] as $key)if(!is_string($report[$key]??null)||$report[$key]==='')throw new \InvalidArgumentException('INVALID_REPORT_IDENTITY');
  $url=$report['url']??null;if($url!==null&&!is_string($url))throw new \InvalidArgumentException('INVALID_REPORT_IDENTITY');
  return ['service'=>$report['service'],'url'=>$url,'scope'=>$report['scope'],'source'=>$report['source'],'version'=>$report['version'],'project_id'=>$report['project_id']??null];
 }
}
