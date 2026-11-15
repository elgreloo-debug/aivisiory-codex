<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** User-declared identity, never provider verification. One complete daily count series. */
final class DeclineContentContext {
 public static function lines(array $c,string $lang):array {
  $c=self::validate($c);
  $labels=match($lang){'ru'=>['Контент','Метрика','Единица','Часовой пояс','Период','Источник заявлен пользователем; подлинность не проверена.'],'uk','ua'=>['Контент','Метрика','Одиниця','Часовий пояс','Період','Джерело заявлене користувачем; справжність не перевірено.'],default=>['Content','Metric','Unit','Timezone','Period','User-declared source; authenticity is unverified.']};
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
