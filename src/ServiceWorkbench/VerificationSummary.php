<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
use AIVisiory\Audit\RuleBook;
require_once __DIR__.'/Catalog.php';
require_once __DIR__.'/../Audit/RuleBook.php';

/** Read-only presentation of the saved diagnostic comparison, independent of metric deltas. */
final class VerificationSummary {
 public static function build(array $r,string $lang):?array {
  if(($r['service']??null)!=='fix_verification')return null;
  $delta=$r['detail']['comparison']??null;
  if(!is_array($delta))return null;
  [$title,$new,$remaining,$resolved,$first,$hint,$unavailable]=match($lang){
   'ru'=>['Повторная проверка HTML','Новых','Осталось','Исправлено','Первый замер','Для этих ошибок нет прошлого замера.','Отчёты нельзя сравнить. Запустите анализ страницы заново, чтобы сохранить исходные данные.'],
   'uk','ua'=>['Повторна перевірка HTML','Нових','Залишилося','Виправлено','Перший вимір','Для цих помилок немає попереднього виміру.','Звіти неможливо порівняти. Запустіть аналіз сторінки знову, щоб зберегти початкові дані.'],
   default=>['Repeat HTML check','New','Still present','Resolved','First measurement','No previous measurement for these issues.','These reports cannot be compared. Run a new page analysis to set a baseline.']
  };
  $header=['title'=>$title];
  $producer=$r['detail']['metric_comparison_provenance']['baseline_service']??null;
  if(is_string($producer)&&!empty($r['detail']['metric_comparison']['changes'])){
   $service=Catalog::title($producer,$lang);
   $header['scope']=match($lang){
    'ru'=>"Список ошибок относится к повторной проверке HTML. Для сравнения показателей повторно запущен сервис «{$service}». Число проверок может отличаться.",
    'uk','ua'=>"Список помилок стосується повторної перевірки HTML. Для порівняння показників повторно запущено сервіс «{$service}». Кількість перевірок може відрізнятися.",
    default=>"The issue list covers the HTML recheck. The metric comparison uses a new run of $service, which may include a different number of checks."
   };
  }
  $baseline=$r['detail']['baseline_report_id']??null;
  if(is_int($baseline)&&$baseline>0){
   $header['baseline']=$baseline;
   $header['source']=match($lang){'ru'=>'Исходный отчёт','uk','ua'=>'Початковий звіт',default=>'Original report'}.' #'.$baseline;
  }
  $unmatched=$header+['notice'=>$unavailable,'groups'=>[]];
  if(($delta['status']??null)!=='COMPARABLE')return $unmatched;
  $current=[];
  foreach($r['detail']['diagnostics']['checks']??[] as $check)
   if(($check['status']??null)==='ISSUE')$current[$check['code']]=true;
  $targets=[];
  foreach($r['recommendations']??[] as $i=>$rec){
   $code=$rec['evidence']['rule']??null;
   if(is_string($code)&&is_int($i))$targets[$code]??=$i;
  }
  $known=array_fill_keys(RuleBook::codes(),true);
  $groups=[];
  foreach(['new_issues'=>$new,'persistent_issues'=>$remaining,'resolved_issues'=>$resolved,'newly_measured'=>$first] as $key=>$label){
   $initial=$key==='newly_measured';
   $codes=$delta[$key]??($initial?[]:null);
   if(!is_array($codes)||!array_is_list($codes))return $unmatched;
   $items=[];
   foreach($codes as $code){
    if(!is_string($code)||!preg_match('/^[A-Z][A-Z0-9_]{0,80}$/D',$code))return $unmatched;
    if($initial&&!isset($current[$code]))continue;
    $items[]=['code'=>$code,'name'=>isset($known[$code])?RuleBook::rule($code,$lang)['title']:$code,
     'target'=>$key==='resolved_issues'?null:($targets[$code]??null)];
   }
   if($initial&&!$items)continue;
   $groups[]=['key'=>$initial?'first_issues':$key,'label'=>$label,'hint'=>$initial?$hint:'','items'=>$items];
  }
  usort($groups,static fn($a,$b)=>count($b['items'])<=>count($a['items']));
  return $header+['notice'=>'','groups'=>$groups];
 }
 public static function sections(array $summary):array {
  $lines=[];
  if(isset($summary['source']))$lines[]=$summary['source'];
  if(isset($summary['scope']))$lines[]=$summary['scope'];
  if($summary['notice']!=='')$lines[]=$summary['notice'];
  foreach($summary['groups'] as $group){
   $lines[]=$group['label'].' · '.count($group['items']);
   if($group['hint']!=='')$lines[]=$group['hint'];
   foreach($group['items'] as $item)$lines[]='- '.$item['name'];
  }
  return [['title'=>$summary['title'],'lines'=>$lines]];
 }
}
