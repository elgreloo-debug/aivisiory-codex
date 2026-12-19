<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/GoogleMetrics.php';

/** Strict, non-live fixture normalization for GSC and GA4 report shapes. */
final class OfflineGoogleMetricsAdapter {
 public static function prepareQueryRequest(string $url,string $start,string $end,int $rowLimit=1000):array {
  if(strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('INVALID_URL');
  self::date($start);self::date($end);if($start>$end||$rowLimit<1||$rowLimit>25000)throw new \InvalidArgumentException('INVALID_GSC_QUERY_RANGE');
  return ['method'=>'POST','url'=>'https://searchconsole.googleapis.com/webmasters/v3/sites/{siteUrl}/searchAnalytics/query','body'=>['startDate'=>$start,'endDate'=>$end,'dimensions'=>['query','page'],'dimensionFilterGroups'=>[['groupType'=>'and','filters'=>[['dimension'=>'page','operator'=>'equals','expression'=>$url]]]],'rowLimit'=>$rowLimit,'dataState'=>'final'],'send_allowed'=>false,'network_called'=>false,'credentials_included'=>false,'billing_eligible'=>false];
 }
 public static function normalizeQueries(array $response,string $requestedUrl):array {
  $fixture=$response['_fixture']??null;
  if(!is_array($fixture)||($fixture['status']??null)!=='DEMO'||($fixture['provider']??null)!=='google_gsc'||($fixture['live']??null)!==false)throw new \DomainException('GOOGLE_FIXTURE_REQUIRED');
  if(array_key_exists('error',$response))return ['ok'=>false,'status'=>'DEMO_ERROR','error'=>['code'=>$response['error']['code']??null,'message'=>'Synthetic provider error'],'billing_eligible'=>false];
  $start=$fixture['start_date']??null;$end=$fixture['end_date']??null;
  if(!is_string($start)||!is_string($end))throw new \UnexpectedValueException('GSC_FIXTURE_PERIOD_REQUIRED');
  self::date($start);self::date($end);if($start>$end)throw new \UnexpectedValueException('INVALID_GSC_FIXTURE_PERIOD');
  self::prepareQueryRequest($requestedUrl,$start,$end);
  $seen=[];
  $rows=array_key_exists('rows',$response)?$response['rows']:[];if(!is_array($rows)||!array_is_list($rows)||count($rows)>25000)throw new \UnexpectedValueException('INVALID_GSC_QUERY_ROWS');
  $items=[];$clicks=0.0;$impressions=0.0;$weightedPosition=0.0;
  foreach($rows as $row){
   if(!is_array($row)||!is_array($row['keys']??null)||!is_string($row['keys'][0]??null)||!is_string($row['keys'][1]??null))throw new \UnexpectedValueException('INVALID_GSC_QUERY_ROW');
   if(!hash_equals($requestedUrl,$row['keys'][1]))throw new \DomainException('GSC_FIXTURE_PAGE_MISMATCH');
   $query=$row['keys'][0];
   if(!array_is_list($row['keys'])||count($row['keys'])!==2||!preg_match('/\S/u',$query)||isset($seen[$query]))
    throw new \UnexpectedValueException('INVALID_GSC_QUERY_ROW');
   $seen[$query]=true;
   foreach(['clicks','impressions','ctr','position'] as $key)
    if(!is_int($row[$key]??null)&&!is_float($row[$key]??null))throw new \UnexpectedValueException('INVALID_GSC_QUERY_METRIC');
   $values=GoogleMetrics::gscValues($row);
   $c=$values['clicks'];$im=$values['impressions'];$pos=$values['position'];
   $items[]=['query'=>mb_strcut($query,0,500,'UTF-8'),'clicks'=>(float)$c,'impressions'=>(float)$im,
    'ctr_percent'=>$values['ctr'],'position'=>$pos===null?null:round($pos,2),'source'=>'Google Search Console'];
   $clicks+=(float)$c;$impressions+=(float)$im;$weightedPosition+=(float)$pos*(float)$im;
  }
  return ['ok'=>true,'status'=>'DEMO','source'=>'GSC_QUERY_FIXTURE','url'=>$requestedUrl,'period'=>['start'=>$start,'end'=>$end],'clicks'=>$clicks,'impressions'=>$impressions,'ctr_percent'=>$impressions>0?round(100*$clicks/$impressions,2):null,'position'=>$impressions>0?round($weightedPosition/$impressions,2):null,'queries'=>$items,'query_count'=>count($items),'empty'=>$items===[],'fixture_only'=>true,'provider_called'=>false,'billing_eligible'=>false,'limits'=>['Search Analytics returns top query rows and does not guarantee a complete query inventory; zero rows are not proof of zero demand.']];
 }
 public static function normalize(string $type,array $response):array {
  if(!in_array($type,['GSC','GA4'],true))throw new \InvalidArgumentException('INVALID_GOOGLE_SOURCE');
  $fixture=$response['_fixture']??null;
  $expectedProvider=$type==='GSC'?'google_gsc':'google_ga4';
  if(!is_array($fixture)||($fixture['status']??null)!=='DEMO'||($fixture['provider']??null)!==$expectedProvider||($fixture['live']??null)!==false)throw new \DomainException('GOOGLE_FIXTURE_REQUIRED');
  if(array_key_exists('error',$response))return ['ok'=>false,'status'=>'DEMO_ERROR','provider'=>$type,'error'=>['code'=>$response['error']['code']??null,'message'=>'Synthetic provider error'],'billing_eligible'=>false];
  $rows=$response['rows']??[];
  if(!is_array($rows)||!array_is_list($rows))throw new \UnexpectedValueException('INVALID_GOOGLE_ROWS');
  if($type==='GSC')self::validateGsc($rows);
  else{
   GoogleMetrics::checkCoverage($response);
   if($rows||array_key_exists('dimensionHeaders',$response)||array_key_exists('metricHeaders',$response))
    self::validateGa4($response,$rows);
  }
  $normalized=$type==='GSC'?GoogleMetrics::normalizeGsc($response):GoogleMetrics::normalizeGa4($response);
  if(count($normalized)!==count($rows))throw new \UnexpectedValueException('INVALID_METRIC_DATE');
  return [
   'ok'=>true,'status'=>'DEMO','source'=>$type,'rows'=>$normalized,
   'summary'=>GoogleMetrics::summarize($type,$normalized),
   'row_count'=>count($normalized),'empty'=>$normalized===[],
   'fixture_only'=>true,'provider_called'=>false,'billing_eligible'=>false,
   'limits'=>$type==='GSC'
    ? ['Search Analytics can omit rows and may return a top subset; empty response is not a verified zero for all queries.']
    : ['GA4 metrics follow requested header order; active_users_daily_sum is not a unique period-wide user count.'],
  ];
 }
 private static function validateGsc(array $rows):void {
  foreach($rows as $row){
   if(!is_array($row)||!is_array($row['keys']??null)||!is_string($row['keys'][0]??null)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$row['keys'][0]))throw new \UnexpectedValueException('INVALID_GSC_FIXTURE_DATE');
   foreach(['clicks','impressions','ctr','position'] as $key)if(!isset($row[$key])||(!is_int($row[$key])&&!is_float($row[$key]))||!is_finite((float)$row[$key])||$row[$key]<0)throw new \UnexpectedValueException('INCOMPLETE_GSC_FIXTURE_ROW');
   if($row['ctr']>1||$row['clicks']>$row['impressions'])throw new \UnexpectedValueException('INCONSISTENT_GSC_FIXTURE_ROW');
  }
 }
 private static function validateGa4(array $response,array $rows):void {
  foreach(['dimensionHeaders','metricHeaders'] as $field){
   if(!is_array($response[$field]??null)||!array_is_list($response[$field]))throw new \UnexpectedValueException('GA4_HEADER_ORDER_MISMATCH');
   foreach($response[$field] as $header)if(!is_string($header['name']??null))throw new \UnexpectedValueException('GA4_HEADER_ORDER_MISMATCH');
  }
  $dimensions=array_column($response['dimensionHeaders']??[],'name');
  $metrics=array_column($response['metricHeaders']??[],'name');
  if($dimensions!==['date']||$metrics!==['sessions','activeUsers','keyEvents'])throw new \UnexpectedValueException('GA4_HEADER_ORDER_MISMATCH');
  foreach($rows as $row){
   if(!is_array($row)||!is_array($row['dimensionValues']??null)||!preg_match('/^\d{8}$/D',(string)($row['dimensionValues'][0]['value']??''))||!is_array($row['metricValues']??null)||count($row['metricValues'])!==3)throw new \UnexpectedValueException('INCOMPLETE_GA4_FIXTURE_ROW');
   foreach($row['metricValues'] as $metric)if(!is_array($metric)||!is_string($metric['value']??null)||!is_numeric($metric['value'])||!is_finite((float)$metric['value'])||(float)$metric['value']<0)throw new \UnexpectedValueException('INVALID_GA4_FIXTURE_METRIC');
  }
 }
 private static function date(string $value):void {
  $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC'));
  if(!$d||$d->format('Y-m-d')!==$value)throw new \InvalidArgumentException('INVALID_DATE');
 }
}
