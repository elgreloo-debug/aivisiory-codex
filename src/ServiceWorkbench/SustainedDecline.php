<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/DeclineContentContext.php';

/** P05 observation on the latest five validated content days. Independent of daily alerts. */
final class SustainedDecline {
 private const METHOD='p05-five-days-v1';

 private static function eligible(array $quality):bool {
  return ($quality['recommendations_suppressed']??null)===false
   && ($quality['declared_contexts']['dataset']['sampled']??null)===false;
 }

 private static function matches(array $values):bool {
  if(count($values)!==5||!array_is_list($values))return false;
  foreach($values as $value)if(!is_int($value)||$value<0||$value>9007199254740991)return false;
  // Exact integer comparison, even near the largest safe input.
  if($values[0]===0||5*$values[4]>4*$values[0])return false;
  $drops=0;
  for($i=1;$i<5;$i++)if($values[$i]<$values[$i-1])$drops++;
  return $drops>=3;
 }

 /** Caller has checked daily continuity, count units, URL, completeness and timezone. */
 public static function observe(array $history,array $quality):?array {
  if(count($history)<5||!self::eligible($quality))return null;
  $days=array_slice($history,-5);
  $values=array_map('intval',array_column($days,'value'));
  if(!self::matches($values))return null;
  return ['method'=>self::METHOD,'start'=>$days[0]['date'],'end'=>$days[4]['date'],'values'=>$values];
 }

 public static function section(array $detail,string $lang):?array {
  $s=$detail['sustained_decline']??null;
  $period=$detail['period']??null;
  $count=$detail['points_checked']??null;
  if(($s['method']??null)!==self::METHOD||!is_array($s['values']??null)||!self::matches($s['values'])
   ||!is_array($detail['data_quality']??null)||!self::eligible($detail['data_quality'])
   ||!is_int($count)||$count<5||$count>365||($s['end']??null)!==($period['end']??null))return null;
  try{
   $context=DeclineContentContext::validate($detail['content_context']??null);
   DeclineContentContext::validatePeriod($period,$context['timezone']);
  }catch(\InvalidArgumentException){return null;}
  $end=new \DateTimeImmutable($period['end'],new \DateTimeZone('UTC'));
  if($end->modify('-4 days')->format('Y-m-d')!==($s['start']??null)
   ||$end->modify('-'.($count-1).' days')->format('Y-m-d')!==$period['start'])return null;
  [$title,$rule,$next]=self::labels($lang);
  return ['title'=>$title,'lines'=>[$s['start'].' → '.$s['end'],implode(' → ',$s['values']),$rule,$next]];
 }

 public static function labels(string $lang):array {
  return match($lang){
   'ru'=>['Длительный спад за 5 дней','За последние 5 дней ряда показатель упал минимум на 20%. Снижение отмечено как минимум в 3 из 4 переходов.',
    'Сверьте даты и значения с источником. Сравните те же дни недели для этой страницы и повторите анализ с обновлёнными данными.'],
   'ua','uk'=>['Тривалий спад за 5 днів','За останні 5 днів ряду показник упав щонайменше на 20%. Зниження зафіксовано принаймні в 3 із 4 переходів.',
    'Звірте дати та значення з джерелом. Порівняйте ті самі дні тижня для цієї сторінки й повторіть аналіз з оновленими даними.'],
   default=>['Sustained decline over 5 days','The last 5 supplied days show a drop of at least 20% with declines in at least 3 of 4 transitions.',
    'Verify dates and values against the source. Compare the same weekdays for this page and rerun with updated data.']
  };
 }
}
