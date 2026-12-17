<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;

/** Descriptive evidence only. The daily alert threshold and recommendations are independent. */
final class DailyDecrease {
 /** Input has already passed content, calendar, continuity and safe count validation. */
 public static function summarize(array $history,array $quality):?array {
  if(count($history)<3||($quality['recommendations_suppressed']??null)!==false||
     ($quality['declared_contexts']['dataset']['sampled']??null)!==false)return null;
  foreach($history as $i=>$point){
   if($i>0&&$point['value']>=$history[$i-1]['value'])return null;
  }
  return ['first'=>(int)$history[0]['value'],'last'=>(int)$history[count($history)-1]['value']];
 }

 public static function section(array $detail,string $lang):?array {
  $series=$detail['daily_decrease']??null;
  $first=$series['first']??null;$last=$series['last']??null;
  $count=$detail['points_checked']??null;
  $quality=$detail['data_quality']??[];
  $context=$detail['content_context']??[];
  if(!is_int($count)||$count<3||$count>365||!is_int($first)||!is_int($last)||
     $last<0||$first>9007199254740991||$first-$last<$count-1||
     ($context['complete']??null)!==true||($context['period']??null)!=='day'||
     ($quality['recommendations_suppressed']??null)!==false||
     ($quality['declared_contexts']['dataset']['sampled']??null)!==false)return null;
  $period=$detail['period']??[];
  $dates=[];
  foreach(['start','end'] as $key){
   $date=$period[$key]??null;
   if(!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return null;
   $day=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('UTC'));
   if(!$day||$day->format('Y-m-d')!==$date)return null;
   $dates[]=$day;
  }
  if((int)$dates[0]->diff($dates[1])->format('%r%a')!==$count-1)return null;
  [$title,$scope]=self::labels($lang);
  return ['title'=>$title,'lines'=>[$period['start'].' → '.$period['end'].' · '.$first.' → '.$last,$scope]];
 }

 public static function labels(string $lang):array {
  return match($lang){
   'ru'=>['Снижение день за днём','В переданном ряду значение снижалось каждый день. Порог дневного предупреждения составляет 20%.'],
   'ua','uk'=>['Зниження день за днем','У наданому ряді значення зменшувалося щодня. Поріг денного попередження становить 20%.'],
   default=>['Consecutive daily decreases','The value fell every day in the supplied series. The daily alert threshold is 20%.']
  };
 }
}
