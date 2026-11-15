<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** User-declared identity, never provider verification. One complete daily count series. */
final class DeclineContentContext {
 public static function validate(mixed $value):array {
  $keys=['page_url','metric','unit','timezone','period','complete','source'];
  if(!is_array($value)||count($value)!==count($keys)||array_diff($keys,array_keys($value)))throw new \InvalidArgumentException('INVALID_HISTORY');
  $url=$value['page_url'];
  if(!is_string($url)||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null||parse_url($url,PHP_URL_FRAGMENT)!==null)throw new \InvalidArgumentException('INVALID_HISTORY');
  if(!in_array($value['metric'],['clicks','impressions','sessions','page_views'],true)||$value['unit']!=='count'||$value['period']!=='day'||$value['complete']!==true||$value['source']!=='USER_DECLARED'||!is_string($value['timezone'])||!in_array($value['timezone'],\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),true))throw new \InvalidArgumentException('INVALID_HISTORY');
  return array_replace(array_fill_keys($keys,null),$value);
 }
}
