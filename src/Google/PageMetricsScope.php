<?php
declare(strict_types=1);
namespace AIVisiory\Google;
/** URL-specific provider request contracts. Never mix property totals with page outcomes. */
final class PageMetricsScope {
 public static function url(string $url):string {
  if(strlen($url)>2048 || preg_match('/[\x00-\x20\x7f]/',$url))throw new \InvalidArgumentException('INVALID_PAGE_URL');
  $p=parse_url($url);
  if(!is_array($p)||!in_array(strtolower((string)($p['scheme']??'')),['https','http'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['fragment']))throw new \InvalidArgumentException('INVALID_PAGE_URL');
  return $url;
 }
 public static function gsc(string $url,string $start,string $end):array {
  self::dates($start,$end);$payload=GoogleMetrics::gscPayload($start,$end);
  $payload['dimensionFilterGroups']=[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>self::url($url)]]]];
  return $payload;
 }
 public static function ga4(string $url,string $start,string $end,bool $organicOnly=false):array {
  self::dates($start,$end);$p=parse_url(self::url($url));
  $path=($p['path']??'')?:'/';if(isset($p['query']))$path.='?'.$p['query'];
  $payload=GoogleMetrics::ga4Payload($start,$end);
  $payload['dimensionFilter']=['filter'=>['fieldName'=>'hostName','stringFilter'=>['matchType'=>'EXACT','value'=>strtolower($p['host'])]]];
  // GA4 landingPagePlusQueryString is session-scoped. The report must be labelled
  // landing-page traffic, not all visits or exact-page views.
  $payload['dimensionFilter']=['andGroup'=>['expressions'=>[$payload['dimensionFilter'],['filter'=>['fieldName'=>'landingPagePlusQueryString','stringFilter'=>['matchType'=>'EXACT','value'=>$path]]]]]];
  if($organicOnly){$payload['dimensionFilter']['andGroup']['expressions'][]=['filter'=>['fieldName'=>'sessionDefaultChannelGroup','stringFilter'=>['matchType'=>'EXACT','value'=>'Organic Search']]];}
  return $payload;
 }
 private static function dates(string $start,string $end):void {
  foreach([$start,$end] as $date){$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date,new \DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d')!==$date)throw new \InvalidArgumentException('INVALID_DATE');}
  if($start>$end)throw new \InvalidArgumentException('INVALID_RANGE');
 }
}
