<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Text.php';
require_once __DIR__.'/DeclineMethods.php';
require_once __DIR__.'/DeclineContentContext.php';
require_once __DIR__.'/DeclineRecommendations.php';
require_once __DIR__.'/PdfText.php';
require_once __DIR__.'/RecommendationValueText.php';
/** Presentation only: shared contract once, complete chronological finding/advice pairs. */
final class DeclinePdfSections {
 public static function supports(array $r):bool {
  if(($r['service']??null)!=='decline_detection'||!DeclineMethods::supportsPresentation($r['version']??null)||!in_array($r['source']??null,['USER_SUPPLIED_DATA','USER_IMPORTED'],true))return false;
  $alerts=$r['detail']['alerts']??null;$checks=$r['checks']??null;$recs=$r['recommendations']??null;
  if(!is_array($alerts)||!array_is_list($alerts)||!is_array($checks)||!array_is_list($checks)||!is_array($recs)||!array_is_list($recs))return false;
  // Suppressed findings remain in detail, while checks/recommendations may be empty.
  if(!$recs)return $checks===[];
  if(count($checks)!==count($alerts)||count($recs)!==count($alerts))return false;
  $dates=[];foreach($alerts as $i=>$alert){$date=$alert['date']??null;if(!is_string($date)||isset($dates[$date])||($checks[$i]['code']??null)!=='SERVICE_OPPORTUNITY'||($checks[$i]['evidence']['date']??null)!==$date)return false;$dates[$date]=true;}
  // Recommendations are priority-sorted by the producer, not necessarily chronological.
  foreach($recs as $rec){$date=$rec['evidence']['observations']['date']??null;if(!is_string($date)||!isset($dates[$date]))return false;unset($dates[$date]);}if($dates)return false;
  return true;
 }
 public static function headings(string $lang):array {return match($lang){
  'ru'=>['Общие условия рекомендаций','Наблюдения и рекомендации по датам','Общие условия ниже применяются ко всем рекомендациям этого отчёта. Индивидуальные значения указаны у соответствующей даты.'],
  'uk','ua'=>['Спільні умови рекомендацій','Спостереження та рекомендації за датами','Спільні умови нижче застосовуються до всіх рекомендацій цього звіту. Індивідуальні значення наведено біля відповідної дати.'],
  default=>['Shared recommendation terms','Observations and recommendations by date','The shared terms below apply to every recommendation in this report. Individual values appear with their date.']};}
 public static function observationsHeading(string $lang):string {return match($lang){
  'ru'=>'Наблюдения по датам',
  'uk','ua'=>'Спостереження за датами',
  default=>'Observations by date',
 };}
 private static function contract(array $rec,string $lang):array {
  $labels=Text::recommendationLabels($lang);$out=[];
  foreach(['business_impact'=>'impact','estimated_effort'=>'effort','confidence'=>'confidence','verification_method'=>'verification','current_status'=>'status','created_at'=>'created','updated_at'=>'updated','analysis_version'=>'version','data_source'=>'source'] as $field=>$label)if(isset($rec[$field]))$out[$field]=[$labels[$label].': '.RecommendationValueText::value($rec,$label,$rec[$field],$lang)];
  if(isset($rec['priority_inputs']['dependencies']))$out['dependencies']=[$labels['dependencies'].': '.RecommendationValueText::value($rec,'dependencies',$rec['priority_inputs']['dependencies'],$lang)];
  $cost=$rec['priority_inputs']['estimated_cost']??$rec['cost_basis']??null;if($cost!==null)$out['cost']=[$labels['cost'].': '.RecommendationValueText::value($rec,'cost',$cost,$lang)];
  foreach($rec['implementation_steps']??[] as $step=>$text)$out['implementation_step_'.$step]=[($step+1).'. '.$text];
  return $out;
 }
 private static function observations(array $e,string $lang):array {
  $labels=match($lang){'ru'=>['previous_date'=>'Предыдущая дата','comparison_days'=>'Интервал в календарных днях','date'=>'Текущая дата','previous'=>'Предыдущее значение','current'=>'Текущее значение','change_percent'=>'Изменение','severity'=>'Важность'],'uk','ua'=>['previous_date'=>'Попередня дата','comparison_days'=>'Інтервал у календарних днях','date'=>'Поточна дата','previous'=>'Попереднє значення','current'=>'Поточне значення','change_percent'=>'Зміна','severity'=>'Важливість'],default=>['previous_date'=>'Previous date','comparison_days'=>'Calendar-day interval','date'=>'Current date','previous'=>'Previous value','current'=>'Current value','change_percent'=>'Change','severity'=>'Severity']};
  $out=[];foreach($e as $key=>$value){if(!isset($labels[$key])||is_array($value)){array_push($out,...PdfText::evidence([$key=>$value],$lang));continue;}$text=$key==='severity'?PdfText::state((string)$value,$lang):(is_int($value)||is_float($value)?DeclineRecommendations::number($value):(string)$value);if($key==='change_percent')$text.='%';$out[]=$labels[$key].': '.$text;}return $out;
 }
 private static function genericEvidence(array $e,string $lang):array {
  foreach(['previous','current','change_percent','comparison_days'] as $key)if(is_int($e[$key]??null)||is_float($e[$key]??null))$e[$key]=DeclineRecommendations::number($e[$key]);
  return PdfText::evidence($e,$lang);
 }
 // Translate only exact generated text. Keep edits, unknown versions and stored evidence intact.
 private static function translated(array $rec,string $lang):array {
  $e=$rec['evidence']['observations'];
  try{
   $target=DeclineRecommendations::apply([],$e,$lang);
   foreach(['en','ru','uk'] as $source){
    $original=DeclineRecommendations::apply([],$e,$source);
    foreach($original as $field=>$value){
     if(($rec[$field]??null)===$value)$rec[$field]=$target[$field];
    }
   }
  }catch(\InvalidArgumentException $ignored){return $rec;}
  return $rec;
 }
 private static function limitation(string $text,string $lang):string {
  $locale=$lang==='ua'?'uk':$lang;
  foreach([
   ['ru'=>'Сигналы описывают падение не менее 20% между соседними переданными наблюдениями. Отсутствие сигналов не исключает общего снижения или других проблем. Сигнал не устанавливает причину, статистически значимый тренд, качество контента или успешное исправление. Подлинность и актуальность источника не подтверждены.',
    'uk'=>'Сигнали описують падіння щонайменше на 20% між сусідніми переданими спостереженнями. Відсутність сигналів не виключає загального зниження чи інших проблем. Сигнал не встановлює причину, статистично значущий тренд, якість контенту або успішне виправлення. Справжність і актуальність джерела не підтверджені.',
    'en'=>'Alerts describe a drop of at least 20% between adjacent supplied observations. No alerts does not rule out an overall decline or other problems. A signal does not establish its cause, a statistically significant trend, content quality or a successful fix. Source authenticity and freshness are unverified.'],
   ['ru'=>'Данные отмечены как неполные или выборочные. Рекомендации по снижению отключены; наблюдения описывают только предоставленные данные. Отсутствие рекомендаций не означает отсутствие снижения. Полнота источника независимо не проверена.',
    'uk'=>'Дані позначено як неповні або вибіркові. Рекомендації щодо зниження вимкнено; спостереження описують лише надані дані. Відсутність рекомендацій не означає відсутність зниження. Повноту джерела незалежно не перевірено.',
    'en'=>'Data is declared incomplete or sampled. Decline recommendations are disabled; observations describe only the supplied data. No recommendations does not mean no decline. Source completeness has not been independently verified.']
  ] as $versions){
   if(in_array($text,$versions,true))return $versions[$locale]??$versions['en'];
  }
  return $text;
 }
 /** Keep the on-screen report and export in the same language. */
 public static function localized(array $r,string $lang):array {
  if(!self::supports($r))return $r;
  foreach($r['limits']??[] as $i=>$limit)if(is_string($limit))$r['limits'][$i]=self::limitation($limit,$lang);
  foreach($r['recommendations'] as $i=>$item)$r['recommendations'][$i]=self::translated($item,$lang);
  return $r;
 }
 public static function lines(array $r,string $lang):array {
  $r=self::localized($r,$lang);
  $contentMode=DeclineMethods::isContent($r['version']??null);
  if(DeclineMethods::isContent($r['version']??null)&&isset($r['detail']['content_context'])){
   $context=DeclineContentContext::validate($r['detail']['content_context']);$prefix=implode(' · ',DeclineContentContext::lines($context,$lang)).' — ';
   foreach($r['detail']['alerts'] as &$alert)if(($alert['content_context']??null)==$context)unset($alert['content_context']);unset($alert);
   foreach($r['checks'] as &$check)if(($check['evidence']['content_context']??null)==$context)unset($check['evidence']['content_context']);unset($check);
   foreach($r['recommendations'] as &$rec)if(str_starts_with($rec['problem'],$prefix))$rec['problem']=substr($rec['problem'],strlen($prefix));unset($rec);
  }
  $head=self::headings($lang);$byDate=[];foreach($r['recommendations'] as $rec)$byDate[$rec['evidence']['observations']['date']]=$rec;$recs=[];foreach($r['detail']['alerts'] as $i=>$alert)if(isset($byDate[$alert['date']]))$recs[$i]=$byDate[$alert['date']];$contracts=[];foreach($recs as $rec)$contracts[]=self::contract($rec,$lang);
  $common=$contracts[0]??[];foreach($contracts as $contract)foreach($common as $field=>$lines)if(($contract[$field]??null)!==$lines)unset($common[$field]);
  $out=[];
  if($common){$out[]='';$out[]=$head[0];$out[]=$head[2];foreach($common as $lines)array_push($out,...$lines);}
  if($r['detail']['alerts']){$out[]='';$out[]=$recs?$head[1]:self::observationsHeading($lang);}$t=Text::get($lang);
  foreach($r['detail']['alerts'] as $i=>$alert){
   $out[]='';$out[]=($i+1).'. '.($alert['previous_date']??'—').' → '.$alert['date'];
   if(isset($r['checks'][$i])){$check=$r['checks'][$i];$out[]=($contentMode&&($check['code']??'')==='SERVICE_OPPORTUNITY'?match($lang){'ru'=>'Снижение показателя','uk','ua'=>'Зниження показника',default=>'Metric decline'}:($check['code']??'')).' — '.$t['status_label'].': '.($contentMode&&($check['status']??'')==='ISSUE'?match($lang){'ru'=>'Требует проверки','uk','ua'=>'Потребує перевірки',default=>'Needs review'}:PdfText::state($check['status']??'NOT_MEASURED',$lang)).' — '.$t['severity'].': '.PdfText::state($check['severity']??'—',$lang);if(isset($check['source'])||isset($check['observed_at']))$out[]=$t['source'].': '.PdfText::source($check['source']??$r['source'],$lang).' · '.($check['observed_at']??$r['observed_at']??'—');foreach(($contentMode?self::observations($check['evidence']??[],$lang):self::genericEvidence($check['evidence']??[],$lang)) as $line)$out[]=$line;foreach(['recommended_fix','recommendation','limitation'] as $key)if(isset($check[$key]))$out[]=$t[$key==='limitation'?'limitation':'recommendation_label'].': '.$check[$key];}
   else foreach(($contentMode?self::observations($alert,$lang):self::genericEvidence($alert,$lang)) as $line)$out[]=$line;
   if(!isset($recs[$i]))continue;
   $rec=$recs[$i];$out[]=$rec['priority'].' - '.$rec['problem'];$out[]='ID: '.$rec['recommendation_id'];$out[]=$rec['recommended_fix'];
   foreach($contracts[$i] as $key=>$lines)if(!isset($common[$key]))array_push($out,...$lines);
   if($rec['suggested_code_or_content']!==null)$out[]=$rec['suggested_code_or_content'];
  }
  if(!$recs)$out[]=match($lang){'ru'=>'По измеренным данным рекомендации не сформированы.','uk','ua'=>'За виміряними даними рекомендації не сформовані.',default=>'No recommendation was generated from the measured evidence.'};
  foreach($r['limits'] as $limit)$out[]=$limit;
  return $out;
 }
}
