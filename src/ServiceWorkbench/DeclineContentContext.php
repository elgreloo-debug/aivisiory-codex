<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** User-declared identity, never provider verification. One complete daily count series. */
final class DeclineContentContext {
 /** A Gregorian label may name a day skipped by this timezone's calendar. */
 public static function validateCalendar(array $history,string $timezone):void {
  $zone=new \DateTimeZone($timezone);
  foreach($history as $point){
   $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$point['date'],$zone);
   if($date===false||$date->format('Y-m-d')!==$point['date'])throw new \InvalidArgumentException('INVALID_HISTORY');
  }
 }
 /** Revalidate a saved complete daily range without modifying the historical report. */
 public static function validatePeriod(mixed $period,string $timezone):void {
  if(!is_array($period)||($period['kind']??null)!=='SUPPLIED_DATE_RANGE')throw new \InvalidArgumentException('INVALID_HISTORY');
  $dates=[];
  foreach(['start','end'] as $key){
   $value=$period[$key]??null;
   if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))throw new \InvalidArgumentException('INVALID_HISTORY');
   $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC'));
   if($date===false||$date->format('Y-m-d')!==$value)throw new \InvalidArgumentException('INVALID_HISTORY');
   $dates[]=$date;
  }
  $days=(int)$dates[0]->diff($dates[1])->format('%r%a');
  if($days<1||$days>364)throw new \InvalidArgumentException('INVALID_HISTORY');
  $history=[];for($i=0;$i<=$days;$i++)$history[]=['date'=>$dates[0]->modify('+'.$i.' days')->format('Y-m-d')];
  self::validateCalendar($history,$timezone);
 }
 public static function labels(string $lang):array {
  return match($lang){'ru'=>['Контент','Метрика','Единица','Часовой пояс','Период','Источник заявлен пользователем; подлинность не проверена.'],'uk','ua'=>['Контент','Метрика','Одиниця','Часовий пояс','Період','Джерело заявлене користувачем; справжність не перевірено.'],default=>['Content','Metric','Unit','Timezone','Period','User-declared source; authenticity is unverified.']};
 }
 public static function lines(array $c,string $lang):array {
  $c=self::validate($c);
  $labels=self::labels($lang);
  $metric=match($lang){'ru'=>['clicks'=>'Клики','impressions'=>'Показы','sessions'=>'Сеансы','page_views'=>'Просмотры страниц'],'uk','ua'=>['clicks'=>'Кліки','impressions'=>'Покази','sessions'=>'Сеанси','page_views'=>'Перегляди сторінок'],default=>['clicks'=>'Clicks','impressions'=>'Impressions','sessions'=>'Sessions','page_views'=>'Page views']};
  $unit=match($lang){'ru'=>'количество','uk','ua'=>'кількість',default=>'count'};$day=match($lang){'ru'=>'полный день','uk','ua'=>'повний день',default=>'complete day'};
  return [$labels[0].': '.$c['page_url'],$labels[1].': '.$metric[$c['metric']],$labels[2].': '.$unit,$labels[3].': '.$c['timezone'],$labels[4].': '.$day,$labels[5]];
 }
 public static function reconcile(array $content,mixed $source):void {
  if(!is_array($source)||($source!==[]&&array_is_list($source)))throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
  if(array_key_exists('complete',$source)&&$source['complete']!==true)throw new \InvalidArgumentException('INVALID_SOURCE_CONTEXT');
  if(array_key_exists('timezone',$source)&&$source['timezone']!==$content['timezone'])throw new \InvalidArgumentException('INVALID_SOURCE_TIMEZONE');
 }
 public static function validate(mixed $value):array {
  $keys=['page_url','metric','unit','timezone','period','complete','source'];
  if(!is_array($value)||count($value)!==count($keys)||array_diff($keys,array_keys($value)))throw new \InvalidArgumentException('INVALID_CONTENT_CONTEXT');
  $url=$value['page_url'];
  if(!is_string($url)||strlen($url)>2048)throw new \InvalidArgumentException('INVALID_CONTENT_CONTEXT');
  // FILTER_VALIDATE_URL accepts malformed escapes and raw URI delimiters.
  // Preserve exact identity: reject invalid syntax instead of silently rewriting it.
  if(preg_match('/[\x00-\x20\x7f\\\\<>"{}|^`]/',$url)||preg_match('/%(?![a-fA-F0-9]{2})/',$url))throw new \InvalidArgumentException('INVALID_CONTENT_CONTEXT');
  if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null||parse_url($url,PHP_URL_FRAGMENT)!==null)throw new \InvalidArgumentException('INVALID_CONTENT_CONTEXT');
  if(!in_array($value['metric'],['clicks','impressions','sessions','page_views'],true)||$value['unit']!=='count'||$value['period']!=='day'||$value['complete']!==true||$value['source']!=='USER_DECLARED')throw new \InvalidArgumentException('INVALID_CONTENT_CONTEXT');
  if(!is_string($value['timezone'])||!in_array($value['timezone'],\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),true))throw new \InvalidArgumentException('INVALID_SOURCE_TIMEZONE');
  return array_replace(array_fill_keys($keys,null),$value);
 }
}
